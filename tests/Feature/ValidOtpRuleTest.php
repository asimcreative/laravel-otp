<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Rules\ValidOtp;
use AsimCreative\Otp\Tests\TestCase;
use AsimCreative\Otp\VerificationStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

final class ValidOtpRuleTest extends TestCase
{
    private function validate(?string $identifier, mixed $code, string $purpose = 'login', ?ValidOtp $rule = null): \Illuminate\Validation\Validator
    {
        return Validator::make(['code' => $code], ['code' => ['required', $rule ?? new ValidOtp($identifier, $purpose)]]);
    }

    public function test_correct_code_passes_and_is_consumed(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertTrue($this->validate('user@example.com', $otp->code)->passes());
        $this->assertTrue($this->validate('user@example.com', $otp->code)->fails(), 'A code can only be used once.');
    }

    public function test_wrong_code_fails_with_a_message(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');
        $validator = $this->validate('user@example.com', $otp->code === '000000' ? '000001' : '000000');

        $this->assertTrue($validator->fails());
        $this->assertSame('The code is invalid.', $validator->errors()->first('code'));
    }

    public function test_expired_code_message(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:30:00');
        $validator = $this->validate('user@example.com', $otp->code);

        $this->assertSame('The code has expired. Please request a new one.', $validator->errors()->first('code'));
    }

    public function test_locked_out_message(): void
    {
        $this->app['config']->set('otp.max_attempts', 1);
        $this->app['config']->set('otp.lockout_minutes', 15);
        $this->app->forgetInstance(\AsimCreative\Otp\OtpService::class);

        $otp = $this->otp()->generate('user@example.com', 'login');
        $rule = new ValidOtp('user@example.com', 'login');
        $validator = $this->validate(null, $otp->code === '000000' ? '000001' : '000000', rule: $rule);

        $this->assertSame('Too many wrong codes. Please try again in 15 minute(s).', $validator->errors()->first('code'));
        $this->assertSame(VerificationStatus::Locked, $rule->result()?->status);
    }

    public function test_purpose_mismatch_fails(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertTrue($this->validate('user@example.com', $otp->code, 'phone-verify')->fails());
    }

    public function test_missing_identifier_or_non_string_code_fails_without_touching_storage(): void
    {
        $this->assertTrue($this->validate(null, '123456')->fails());
        $this->assertTrue($this->validate('user@example.com', ['123456'])->fails());
    }

    public function test_identifier_from_unchecked_input_never_throws(): void
    {
        $this->otp()->generate('user@example.com', 'login');

        // ?email[]=user@example.com makes $request->input('email') an array.
        $rule = new ValidOtp(['user@example.com'], 'login');
        $validator = $this->validate(null, '123456', rule: $rule);

        $this->assertSame('The code is invalid.', $validator->errors()->first('code'));
        $this->assertNull($rule->result(), 'Storage must not be touched.');
    }

    public function test_numeric_identifier_from_json_input_is_accepted(): void
    {
        $otp = $this->otp()->generate('923000000000', 'login');

        $this->assertTrue($this->validate(null, $otp->code, rule: new ValidOtp(923000000000, 'login'))->passes());
    }

    public function test_messages_can_be_translated(): void
    {
        $this->app['translator']->addLines(['validation.invalid' => 'Code galat hai.'], 'ur', 'otp');
        $this->app->setLocale('ur');

        $this->otp()->generate('user@example.com', 'login');

        $this->assertSame('Code galat hai.', $this->validate('user@example.com', 'ZZZZZZ')->errors()->first('code'));
    }
}
