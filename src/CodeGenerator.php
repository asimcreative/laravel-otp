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

    /** Arabic-Indic (U+0660) and Extended Arabic-Indic (U+06F0) digits. */
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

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
     * Clean up user input before comparing: strip spaces, dashes and
     * invisible characters (codes pasted from an email or a chat often
     * contain a no-break or zero-width space), turn Arabic and Urdu digits
     * into 0-9 and upper-case the rest. Issued codes contain only digits
     * and upper-case letters, so this works for both code types and lets
     * users type "abcd-23" for "ABCD23".
     */
    public static function normalize(#[\SensitiveParameter] string $input): string
    {
        // preg_replace() returns null when the input is not valid UTF-8.
        $clean = preg_replace('/[\p{Z}\p{Pd}\p{Cc}\p{Cf}]+/u', '', $input) ?? str_replace([' ', '-', "\t"], '', trim($input));

        return strtoupper(strtr($clean, self::DIGITS));
    }
}
