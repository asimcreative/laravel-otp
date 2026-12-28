<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

use AsimCreative\Otp\Events\OtpFailed;
use AsimCreative\Otp\Events\OtpGenerated;
use AsimCreative\Otp\Events\OtpVerified;
use AsimCreative\Otp\Exceptions\OtpLockedException;
use AsimCreative\Otp\Exceptions\OtpThrottledException;
use AsimCreative\Otp\Models\OtpCode;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

final class OtpService
{
    public const DEFAULT_PURPOSE = 'default';

    public function __construct(
        private readonly OtpHasher $hasher,
        private readonly CodeGenerator $generator,
        private readonly int $length = 6,
        private readonly CodeType $type = CodeType::Numeric,
        private readonly int $expiryMinutes = 10,
        private readonly bool $normalizeIdentifiers = true,
        private readonly int $maxAttempts = 5,
        private readonly int $lockoutMinutes = 15,
        private readonly ?RateLimiter $limiter = null,
        private readonly int $maxCodesPerWindow = 3,
        private readonly int $windowMinutes = 10,
        private readonly ?Dispatcher $events = null,
        private readonly int $maxCodesPerDay = 10,
    ) {
        if ($expiryMinutes < 1) {
            throw new InvalidArgumentException('OTP expiry must be at least one minute.');
        }

        if ($maxAttempts < 1) {
            throw new InvalidArgumentException('OTP max attempts must be at least 1.');
        }
    }

    /**
     * Create a new code for the identifier and purpose. Any earlier code for
     * the same identifier and purpose stops working.
     *
     * @throws OtpLockedException while the identifier is locked out for this purpose.
     * @throws OtpThrottledException when too many codes were requested in the rate limit window.
     */
    public function generate(
        string $identifier,
        string $purpose = self::DEFAULT_PURPOSE,
        ?int $length = null,
        ?CodeType $type = null,
        ?int $expiryMinutes = null,
    ): GeneratedOtp {
        $identifier = $this->normalizeIdentifier($identifier);
        $purpose = $this->normalizePurpose($purpose);

        $expiryMinutes ??= $this->expiryMinutes;

        if ($expiryMinutes < 1) {
            throw new InvalidArgumentException('OTP expiry must be at least one minute.');
        }

        // Generate before the rate limit hit, so a call with an invalid
        // length fails without using up one of the allowed codes.
        $code = $this->generator->generate($length ?? $this->length, $type ?? $this->type);

        $lockedFor = $this->lockedForSeconds($identifier, $purpose);

        if ($lockedFor !== null) {
            throw new OtpLockedException($identifier, $purpose, $lockedFor);
        }

        $this->throttle($identifier, $purpose);

        $expiresAt = CarbonImmutable::now()->addMinutes($expiryMinutes);

        OtpCode::query()->getConnection()->transaction(function () use ($identifier, $purpose, $code, $expiresAt): void {
            OtpCode::query()->for($identifier, $purpose)->delete();

            OtpCode::query()->create([
                'identifier' => $identifier,
                'purpose' => $purpose,
                'code_hash' => $this->hasher->hash($identifier, $purpose, $code),
                'attempts' => 0,
                'expires_at' => $expiresAt,
            ]);
        });

        $this->events?->dispatch(new OtpGenerated($identifier, $purpose, $expiresAt));

        return new GeneratedOtp($code, $identifier, $purpose, $expiresAt);
    }

    public function verify(string $identifier, #[\SensitiveParameter] string $code, string $purpose = self::DEFAULT_PURPOSE): bool
    {
        return $this->check($identifier, $code, $purpose)->successful();
    }

    /**
     * Verify a code and return the detailed outcome. A correct code is
     * consumed and can never be used again.
     */
    public function check(string $identifier, #[\SensitiveParameter] string $code, string $purpose = self::DEFAULT_PURPOSE): VerificationResult
    {
        $identifier = $this->normalizeIdentifier($identifier);
        $purpose = $this->normalizePurpose($purpose);
        $code = CodeGenerator::normalize($code);

        $result = OtpCode::query()->getConnection()->transaction(function () use ($identifier, $purpose, $code): VerificationResult {
            // Lock the active code first, then read the lockout state, so the
            // lockout check and the attempt counter are decided under the
            // same row lock (MySQL, MariaDB, PostgreSQL, SQL Server).
            $record = OtpCode::query()
                ->for($identifier, $purpose)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            $lockedFor = $this->lockedForSeconds($identifier, $purpose, lock: true);

            if ($lockedFor !== null) {
                return new VerificationResult(VerificationStatus::Locked, $identifier, $purpose, 0, $lockedFor);
            }

            if ($record === null) {
                return new VerificationResult(VerificationStatus::NotFound, $identifier, $purpose);
            }

            if ($record->isExpired()) {
                return new VerificationResult(VerificationStatus::Expired, $identifier, $purpose);
            }

            if (! $this->hasher->check($record->code_hash, $identifier, $purpose, $code)) {
                return $this->recordFailedAttempt($record);
            }

            // Conditional update: only one concurrent request can consume the code.
            $consumed = OtpCode::query()
                ->whereKey($record->getKey())
                ->whereNull('consumed_at')
                ->update(['consumed_at' => Carbon::now()]);

            return $consumed === 1
                ? new VerificationResult(VerificationStatus::Verified, $identifier, $purpose)
                : new VerificationResult(VerificationStatus::NotFound, $identifier, $purpose);
        });

        // Dispatched after commit so listeners never see a rolled back state.
        $this->events?->dispatch($result->successful()
            ? new OtpVerified($identifier, $purpose)
            : new OtpFailed($identifier, $purpose, $result->status, $result->attemptsRemaining));

        return $result;
    }

    /**
     * Remove any outstanding code for the identifier and purpose.
     */
    public function invalidate(string $identifier, string $purpose = self::DEFAULT_PURPOSE): int
    {
        return OtpCode::query()
            ->for($this->normalizeIdentifier($identifier), $this->normalizePurpose($purpose))
            ->whereNull('consumed_at')
            ->delete();
    }

    /**
     * Delete records that expired or were consumed more than $olderThanHours
     * ago. Active lockouts are always kept.
     */
    public function prune(int $olderThanHours = 24): int
    {
        $now = Carbon::now();
        $cutoff = $now->copy()->subHours($olderThanHours);

        return OtpCode::query()
            ->where(function ($query) use ($cutoff): void {
                $query->where('expires_at', '<', $cutoff)
                    ->orWhere('consumed_at', '<', $cutoff);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('locked_until')
                    ->orWhere('locked_until', '<=', $now);
            })
            ->delete();
    }

    /**
     * Whether too many wrong codes locked the identifier out for this purpose.
     */
    public function isLocked(string $identifier, string $purpose = self::DEFAULT_PURPOSE): bool
    {
        return $this->lockedForSeconds($this->normalizeIdentifier($identifier), $this->normalizePurpose($purpose)) !== null;
    }

    /**
     * Forget the generation rate limit, e.g. after a support agent verified the user.
     */
    public function clearRateLimit(string $identifier, string $purpose = self::DEFAULT_PURPOSE): void
    {
        $key = $this->rateLimitKey($this->normalizeIdentifier($identifier), $this->normalizePurpose($purpose));

        $this->limiter?->clear($key);
        $this->limiter?->clear($key.':day');
    }

    private function throttle(string $identifier, string $purpose): void
    {
        if ($this->limiter === null) {
            return;
        }

        $key = $this->rateLimitKey($identifier, $purpose);

        // [cache key, allowed codes, window in seconds]. The daily cap stops a
        // patient attacker from adding up guesses window after window.
        $limits = array_filter([
            [$key, $this->maxCodesPerWindow, $this->windowMinutes * 60],
            [$key.':day', $this->maxCodesPerDay, 86400],
        ], static fn (array $limit): bool => $limit[1] >= 1);

        foreach ($limits as [$limitKey, $max]) {
            if ($this->limiter->tooManyAttempts($limitKey, $max)) {
                throw new OtpThrottledException($identifier, $purpose, max(1, $this->limiter->availableIn($limitKey)));
            }
        }

        foreach ($limits as [$limitKey, , $seconds]) {
            $this->limiter->hit($limitKey, $seconds);
        }
    }

    private function rateLimitKey(string $identifier, string $purpose): string
    {
        // Hash so raw e-mail addresses and phone numbers do not end up as cache keys.
        return 'otp:generate:'.hash('sha256', $purpose.'|'.$identifier);
    }

    private function recordFailedAttempt(OtpCode $record): VerificationResult
    {
        // Atomic increment, then read back the stored value: the count never
        // loses a concurrent wrong attempt, even where the database ignores
        // the row lock (SQLite).
        $incremented = OtpCode::query()
            ->whereKey($record->getKey())
            ->whereNull('consumed_at')
            ->increment('attempts');

        if ($incremented !== 1) {
            // Another request consumed or burned the code meanwhile.
            return new VerificationResult(VerificationStatus::NotFound, $record->identifier, $record->purpose);
        }

        $attempts = (int) OtpCode::query()->whereKey($record->getKey())->value('attempts');
        $now = Carbon::now();

        if ($attempts >= $this->maxAttempts) {
            // Burn the code and lock the identifier for this purpose.
            OtpCode::query()->whereKey($record->getKey())->update([
                'consumed_at' => $now,
                'locked_until' => $now->copy()->addMinutes($this->lockoutMinutes),
            ]);

            return new VerificationResult(
                VerificationStatus::Locked,
                $record->identifier,
                $record->purpose,
                0,
                $this->lockoutMinutes * 60,
            );
        }

        return new VerificationResult(
            VerificationStatus::Invalid,
            $record->identifier,
            $record->purpose,
            $this->maxAttempts - $attempts,
        );
    }

    private function lockedForSeconds(string $identifier, string $purpose, bool $lock = false): ?int
    {
        // Ordered single-row read instead of MAX(): PostgreSQL does not allow
        // FOR UPDATE together with an aggregate.
        $query = OtpCode::query()
            ->for($identifier, $purpose)
            ->where('locked_until', '>', Carbon::now())
            ->orderByDesc('locked_until');

        if ($lock) {
            $query->lockForUpdate();
        }

        $lockedUntil = $query->value('locked_until');

        if ($lockedUntil === null) {
            return null;
        }

        return max(1, (int) ceil(Carbon::now()->diffInSeconds(Carbon::parse($lockedUntil), false)));
    }

    private function normalizeIdentifier(string $identifier): string
    {
        $identifier = $this->normalizeIdentifiers ? mb_strtolower(trim($identifier)) : $identifier;

        if (trim($identifier) === '') {
            throw new InvalidArgumentException('An OTP identifier cannot be empty.');
        }

        return $identifier;
    }

    private function normalizePurpose(string $purpose): string
    {
        $purpose = trim($purpose);

        if ($purpose === '' || strlen($purpose) > 64) {
            throw new InvalidArgumentException('An OTP purpose must be between 1 and 64 characters.');
        }

        return $purpose;
    }
}
