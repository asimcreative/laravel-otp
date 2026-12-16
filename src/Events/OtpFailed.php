<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Events;

use AsimCreative\Otp\VerificationStatus;

/**
 * Verification failed: wrong, expired or missing code, or locked out.
 * Listen to this to log suspicious activity or alert on lockouts.
 */
final class OtpFailed
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly VerificationStatus $reason,
        public readonly ?int $attemptsRemaining = null,
    ) {
    }

    public function causedLockout(): bool
    {
        return $this->reason === VerificationStatus::Locked;
    }
}
