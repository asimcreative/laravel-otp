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
        $this->assertSame('123456', CodeType::Numeric->normalize(' 123 456 '));
        $this->assertSame('ABCD23', CodeType::Alphanumeric->normalize('abcd-23'));
    }
}
