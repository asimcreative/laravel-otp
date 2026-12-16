<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Events;

use Carbon\CarbonImmutable;

/**
 * A new code was created. The plain code is deliberately not part of the
 * event: queued listeners serialize events into the jobs table and logs.
 * Send the code from the GeneratedOtp returned by generate() instead.
 */
final class OtpGenerated
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly CarbonImmutable $expiresAt,
    ) {
    }
}
