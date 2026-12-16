<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

enum CodeType: string
{
    case Numeric = 'numeric';
    case Alphanumeric = 'alphanumeric';

    /**
     * Characters a code is drawn from. The alphanumeric set leaves out
     * characters that are easy to confuse when read aloud or typed from a
     * phone screen: 0/O, 1/I/L.
     */
    public function alphabet(): string
    {
        return match ($this) {
            self::Numeric => '0123456789',
            self::Alphanumeric => '23456789ABCDEFGHJKMNPQRSTUVWXYZ',
        };
    }

    /**
     * Clean up user input before comparing: strip spaces and dashes and,
     * for alphanumeric codes, ignore case.
     */
    public function normalize(string $input): string
    {
        $input = str_replace([' ', '-', "\t"], '', trim($input));

        return $this === self::Alphanumeric ? strtoupper($input) : $input;
    }
}
