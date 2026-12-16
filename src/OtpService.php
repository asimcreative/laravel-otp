<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

use AsimCreative\Otp\Models\OtpCode;
use Carbon\CarbonImmutable;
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
    ) {
        if ($expiryMinutes < 1) {
            throw new InvalidArgumentException('OTP expiry must be at least one minute.');
        }
    }

    /**
     * Create a new code for the identifier and purpose. Any earlier code for
     * the same identifier and purpose stops working.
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

        $code = $this->generator->generate($length ?? $this->length, $type ?? $this->type);
        $expiresAt = CarbonImmutable::now()->addMinutes($expiryMinutes ?? $this->expiryMinutes);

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

        return OtpCode::query()->getConnection()->transaction(function () use ($identifier, $purpose, $code): VerificationResult {
            $record = OtpCode::query()
                ->for($identifier, $purpose)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                return new VerificationResult(VerificationStatus::NotFound, $identifier, $purpose);
            }

            if ($record->isExpired()) {
                return new VerificationResult(VerificationStatus::Expired, $identifier, $purpose);
            }

            if (! $this->hasher->check($record->code_hash, $identifier, $purpose, $code)) {
                return new VerificationResult(VerificationStatus::Invalid, $identifier, $purpose);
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

    private function normalizeIdentifier(string $identifier): string
    {
        $identifier = $this->normalizeIdentifiers ? mb_strtolower(trim($identifier)) : $identifier;

        if ($identifier === '') {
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
