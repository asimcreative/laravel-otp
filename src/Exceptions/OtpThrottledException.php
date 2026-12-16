<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Exceptions;

use RuntimeException;

/**
 * Thrown by generate() when an identifier asked for too many codes for one
 * purpose within the rate limit window.
 */
final class OtpThrottledException extends RuntimeException implements OtpException
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly int $retryAfterSeconds,
    ) {
        parent::__construct(sprintf(
            'Too many codes requested. Try again in %d seconds.',
            $retryAfterSeconds,
        ));
    }
}
