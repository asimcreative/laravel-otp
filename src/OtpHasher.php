<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

use InvalidArgumentException;

/**
 * Hashes codes with HMAC-SHA256 and a secret key (the app key by default).
 *
 * Why HMAC and not a plain hash: a 6 digit code has only a million values,
 * so sha256(code) found in a leaked database is reversed in milliseconds.
 * With a secret key that is not stored in the database, the hashes are
 * useless on their own.
 *
 * Why HMAC and not bcrypt: the key already prevents offline guessing, codes
 * expire within minutes, and online guessing is stopped by the attempt limit.
 * HMAC keeps verification fast and predictable.
 *
 * The identifier and purpose are part of the signed message, so a code
 * issued for "login" never matches a "phone-verify" record, even if someone
 * copied hashes between rows.
 */
final class OtpHasher
{
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $key,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException(
                'No key is available for hashing one-time passcodes. Set APP_KEY or otp.hash_key.',
            );
        }
    }

    public function hash(string $identifier, string $purpose, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $this->message($identifier, $purpose, $code), $this->key);
    }

    /**
     * Constant-time comparison of a stored hash with the hash of the given code.
     */
    public function check(string $hash, string $identifier, string $purpose, #[\SensitiveParameter] string $code): bool
    {
        return hash_equals($hash, $this->hash($identifier, $purpose, $code));
    }

    private function message(string $identifier, string $purpose, string $code): string
    {
        // Length-prefix each part so "ab"+"c" and "a"+"bc" can never collide.
        return implode('|', array_map(
            static fn (string $part): string => strlen($part).':'.$part,
            [$purpose, $identifier, $code],
        ));
    }
}
