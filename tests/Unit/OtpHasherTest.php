<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Unit;

use AsimCreative\Otp\OtpHasher;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OtpHasherTest extends TestCase
{
    private OtpHasher $hasher;

    protected function setUp(): void
    {
        $this->hasher = new OtpHasher('base64:test-key-for-hashing');
    }

    public function test_hash_is_hex_sha256_and_never_contains_the_code(): void
    {
        $hash = $this->hasher->hash('user@example.com', 'login', '123456');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        $this->assertStringNotContainsString('123456', $hash);
        $this->assertNotSame(hash('sha256', '123456'), $hash);
    }

    public function test_correct_code_matches(): void
    {
        $hash = $this->hasher->hash('user@example.com', 'login', '123456');

        $this->assertTrue($this->hasher->check($hash, 'user@example.com', 'login', '123456'));
    }

    public function test_wrong_code_identifier_or_purpose_does_not_match(): void
    {
        $hash = $this->hasher->hash('user@example.com', 'login', '123456');

        $this->assertFalse($this->hasher->check($hash, 'user@example.com', 'login', '123457'));
        $this->assertFalse($this->hasher->check($hash, 'other@example.com', 'login', '123456'));
        $this->assertFalse($this->hasher->check($hash, 'user@example.com', 'phone-verify', '123456'));
    }

    public function test_different_keys_give_different_hashes(): void
    {
        $other = new OtpHasher('another-key');

        $this->assertNotSame(
            $this->hasher->hash('a', 'login', '123456'),
            $other->hash('a', 'login', '123456'),
        );
    }

    public function test_parts_cannot_be_shifted_to_forge_a_match(): void
    {
        $this->assertNotSame(
            $this->hasher->hash('ab', 'login', 'c1234'),
            $this->hasher->hash('a', 'login', 'bc1234'),
        );
    }

    public function test_empty_key_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new OtpHasher('');
    }
}
