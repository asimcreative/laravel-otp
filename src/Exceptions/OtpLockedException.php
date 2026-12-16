<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Exceptions;

use RuntimeException;

/**
 * Thrown by generate() while an identifier is locked out after too many
 * wrong codes.
 */
final class OtpLockedException extends RuntimeException implements OtpException
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly int $retryAfterSeconds,
    ) {
        parent::__construct(sprintf(
            'Too many wrong codes. Try again in %d seconds.',
            $retryAfterSeconds,
        ));
    }
}
