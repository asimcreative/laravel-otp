<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Models\OtpCode;
use AsimCreative\Otp\OtpService;
use AsimCreative\Otp\Tests\TestCase;
use AsimCreative\Otp\VerificationStatus;
use InvalidArgumentException;

final class PurposeScopingTest extends TestCase
{
    public function test_code_for_one_purpose_does_not_verify_another(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $result = $this->otp()->check('user@example.com', $otp->code, 'phone-verify');

        $this->assertSame(VerificationStatus::NotFound, $result->status);
        // The login code is untouched and still usable.
        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }

    public function test_codes_for_different_purposes_live_side_by_side(): void
    {
        $login = $this->otp()->generate('user@example.com', 'login');
        $phone = $this->otp()->generate('user@example.com', 'phone-verify');

        $this->assertSame(2, OtpCode::query()->count());
        $this->assertTrue($this->otp()->verify('user@example.com', $phone->code, 'phone-verify'));
        $this->assertTrue($this->otp()->verify('user@example.com', $login->code, 'login'));
    }

    public function test_code_for_one_identifier_does_not_verify_another(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertFalse($this->otp()->verify('attacker@example.com', $otp->code, 'login'));
    }

    public function test_wrong_purpose_attempts_do_not_count_against_the_real_code(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->otp()->check('user@example.com', '000000', 'phone-verify');

        $this->assertSame(0, OtpCode::query()->first()->attempts);
    }

    public function test_hash_cannot_be_moved_to_another_purpose(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'password-reset');

        // Copy the login hash onto the password-reset row.
        $loginHash = OtpCode::query()->where('purpose', 'login')->value('code_hash');
        OtpCode::query()->where('purpose', 'password-reset')->update(['code_hash' => $loginHash]);

        $this->assertFalse($this->otp()->verify('user@example.com', $otp->code, 'password-reset'));
    }

    public function test_default_purpose_is_used_when_none_given(): void
    {
        $otp = $this->otp()->generate('user@example.com');

        $this->assertSame(OtpService::DEFAULT_PURPOSE, OtpCode::query()->value('purpose'));
        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code));
    }

    public function test_identifiers_are_kept_exactly_when_normalization_is_disabled(): void
    {
        $this->app['config']->set('otp.normalize_identifiers', false);
        $this->app->forgetInstance(OtpService::class);

        $otp = $this->otp()->generate('User@Example.com', 'login');

        $this->assertFalse($this->otp()->verify('user@example.com', $otp->code, 'login'));
        $this->assertTrue($this->otp()->verify('User@Example.com', $otp->code, 'login'));
    }

    public function test_empty_identifier_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->otp()->generate('   ', 'login');
    }

    public function test_blank_identifier_is_rejected_even_without_normalization(): void
    {
        $this->app['config']->set('otp.normalize_identifiers', false);
        $this->app->forgetInstance(OtpService::class);

        $this->expectException(InvalidArgumentException::class);

        $this->otp()->generate("  \t", 'login');
    }

    public function test_overlong_purpose_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->otp()->generate('user@example.com', str_repeat('p', 65));
    }
}
