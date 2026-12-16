<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

use Carbon\CarbonImmutable;
use Stringable;

/**
 * The plain code, returned exactly once by OtpService::generate() so you can
 * send it. It is not stored anywhere in plain text.
 */
final class GeneratedOtp implements Stringable
{
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $code,
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly CarbonImmutable $expiresAt,
    ) {
    }

    public function expiresInMinutes(): int
    {
        return (int) max(0, ceil(CarbonImmutable::now()->diffInSeconds($this->expiresAt, false) / 60));
    }

    public function __toString(): string
    {
        return $this->code;
    }

    /**
     * Keep the code out of dd(), dump() and var_dump() output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'code' => str_repeat('*', strlen($this->code)),
            'identifier' => $this->identifier,
            'purpose' => $this->purpose,
            'expiresAt' => $this->expiresAt->toIso8601String(),
        ];
    }
}
