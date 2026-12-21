<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Unit;

use AsimCreative\Otp\CodeGenerator;
use AsimCreative\Otp\CodeType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CodeGeneratorTest extends TestCase
{
    public function test_numeric_codes_have_the_requested_length_and_only_digits(): void
    {
        $generator = new CodeGenerator();

        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', $generator->generate(6));
        }
    }

    public function test_numeric_codes_keep_leading_zeros(): void
    {
        $generator = new CodeGenerator();
        $sawLeadingZero = false;

        for ($i = 0; $i < 2000 && ! $sawLeadingZero; $i++) {
            $sawLeadingZero = str_starts_with($generator->generate(4), '0');
        }

        $this->assertTrue($sawLeadingZero, 'Leading zeros must be possible, codes are strings.');
    }

    public function test_alphanumeric_codes_avoid_ambiguous_characters(): void
    {
        $generator = new CodeGenerator();

        for ($i = 0; $i < 200; $i++) {
            $code = $generator->generate(8, CodeType::Alphanumeric);

            $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{8}$/', $code);
        }
    }

    public function test_codes_are_not_repeated_in_a_small_sample(): void
    {
        $generator = new CodeGenerator();
        $codes = [];

        for ($i = 0; $i < 50; $i++) {
            $codes[] = $generator->generate(10, CodeType::Alphanumeric);
        }

        $this->assertCount(50, array_unique($codes));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidLengths(): iterable
    {
        yield 'too short' => [3];
        yield 'too long' => [33];
    }

    #[DataProvider('invalidLengths')]
    public function test_length_limits(int $length): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new CodeGenerator())->generate($length);
    }

    public function test_input_normalization(): void
    {
        $this->assertSame('123456', CodeGenerator::normalize(' 123 456 '));
        $this->assertSame('ABCD23', CodeGenerator::normalize('abcd-23'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pastedCodes(): iterable
    {
        yield 'no-break space' => ["482\u{00A0}913", '482913'];
        yield 'narrow no-break space' => ["482\u{202F}913", '482913'];
        yield 'zero-width space and byte order mark' => ["\u{FEFF}482\u{200B}913", '482913'];
        yield 'line break' => ["482913\r\n", '482913'];
        yield 'en dash' => ["ABCD\u{2013}23EF", 'ABCD23EF'];
        yield 'Urdu digits' => ['۴۸۲۹۱۳', '482913'];
        yield 'Arabic digits' => ['٤٨٢٩١٣', '482913'];
        yield 'invalid UTF-8 is left alone' => ["48\xFF2913", "48\xFF2913"];
    }

    #[DataProvider('pastedCodes')]
    public function test_pasted_codes_are_normalized(string $input, string $expected): void
    {
        $this->assertSame($expected, CodeGenerator::normalize($input));
    }
}
