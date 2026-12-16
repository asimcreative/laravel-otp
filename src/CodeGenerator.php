<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

use InvalidArgumentException;

/**
 * Generates codes with random_int(), a cryptographically secure source.
 */
final class CodeGenerator
{
    public const MIN_LENGTH = 4;

    public const MAX_LENGTH = 32;

    public function generate(int $length, CodeType $type = CodeType::Numeric): string
    {
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'OTP length must be between %d and %d, %d given.',
                self::MIN_LENGTH,
                self::MAX_LENGTH,
                $length,
            ));
        }

        $alphabet = $type->alphabet();
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }

    /**
     * Clean up user input before comparing: strip spaces and dashes and
     * upper-case it. Generated codes contain only digits and upper-case
     * letters, so this works for both code types and lets users type
     * "abcd-23" for "ABCD23".
     */
    public static function normalize(#[\SensitiveParameter] string $input): string
    {
        return strtoupper(str_replace([' ', '-', "\t"], '', trim($input)));
    }
}
