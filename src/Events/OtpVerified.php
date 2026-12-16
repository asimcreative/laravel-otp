<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Events;

/**
 * A code was verified and consumed.
 */
final class OtpVerified
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
    ) {
    }
}
