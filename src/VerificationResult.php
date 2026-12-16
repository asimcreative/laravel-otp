<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

final class VerificationResult
{
    public function __construct(
        public readonly VerificationStatus $status,
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly ?int $attemptsRemaining = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
    }

    public function successful(): bool
    {
        return $this->status === VerificationStatus::Verified;
    }
}
