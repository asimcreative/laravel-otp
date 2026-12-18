<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\CodeType;
use AsimCreative\Otp\Models\OtpCode;
use AsimCreative\Otp\OtpHasher;
use AsimCreative\Otp\Tests\TestCase;
use AsimCreative\Otp\VerificationStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class GenerateAndVerifyTest extends TestCase
{
    public function test_new_code_follows_configured_length_and_type(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp->code);
        $this->assertSame('user@example.com', $otp->identifier);
        $this->assertSame('login', $otp->purpose);
    }

    public function test_length_type_and_expiry_can_be_overridden_per_call(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $otp = $this->otp()->generate('user@example.com', 'login', length: 8, type: CodeType::Alphanumeric, expiryMinutes: 3);

        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{8}$/', $otp->code);
        $this->assertSame('2026-12-16 10:03:00', $otp->expiresAt->format('Y-m-d H:i:s'));
        $this->assertSame(3, $otp->expiresInMinutes());
    }

    public function test_expiry_override_below_one_minute_is_rejected(): void
    {
        foreach ([0, -5] as $minutes) {
            try {
                $this->otp()->generate('user@example.com', 'login', expiryMinutes: $minutes);
                $this->fail("An expiry of {$minutes} minutes must be refused.");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('OTP expiry must be at least one minute.', $e->getMessage());
            }
        }

        $this->assertSame(0, OtpCode::query()->count(), 'No already-expired code may be stored.');
    }

    public function test_code_is_stored_hashed_never_in_plain_text(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $row = (array) DB::table('otp_codes')->first();

        $this->assertNotContains($otp->code, $row, 'The plain code must never be stored.');
        $this->assertSame(
            $this->app->make(OtpHasher::class)->hash('user@example.com', 'login', $otp->code),
            $row['code_hash'],
        );
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $row['code_hash']);
        $this->assertArrayNotHasKey('code_hash', OtpCode::query()->first()->toArray());
    }

    public function test_code_is_hidden_from_debug_output(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertStringNotContainsString($otp->code, print_r($otp, true));
        $this->assertSame($otp->code, (string) $otp);
    }

    public function test_correct_code_verifies(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }

    public function test_wrong_code_is_rejected(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');
        $wrong = $otp->code === '000000' ? '000001' : '000000';

        $result = $this->otp()->check('user@example.com', $wrong, 'login');

        $this->assertFalse($result->successful());
        $this->assertSame(VerificationStatus::Invalid, $result->status);
    }

    public function test_code_is_single_use(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));

        $second = $this->otp()->check('user@example.com', $otp->code, 'login');
        $this->assertSame(VerificationStatus::NotFound, $second->status);
        $this->assertNotNull(OtpCode::query()->first()->consumed_at);
    }

    public function test_code_expires(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:09:59');
        $this->assertSame(VerificationStatus::Invalid, $this->otp()->check('user@example.com', 'XXXXXX', 'login')->status);

        Carbon::setTestNow('2026-12-16 10:10:00');
        $result = $this->otp()->check('user@example.com', $otp->code, 'login');

        $this->assertSame(VerificationStatus::Expired, $result->status);
    }

    public function test_code_just_before_expiry_still_works(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:09:59');

        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }

    public function test_new_code_replaces_the_previous_one(): void
    {
        $first = $this->otp()->generate('user@example.com', 'login');
        $second = $this->otp()->generate('user@example.com', 'login');

        if ($first->code !== $second->code) {
            $this->assertFalse($this->otp()->verify('user@example.com', $first->code, 'login'));
        }

        $this->assertTrue($this->otp()->verify('user@example.com', $second->code, 'login'));
        $this->assertSame(1, OtpCode::query()->count());
    }

    public function test_input_is_normalized_before_comparing(): void
    {
        $otp = $this->otp()->generate(' User@Example.COM ', 'login', type: CodeType::Alphanumeric);

        $spaced = strtolower(substr($otp->code, 0, 3).' '.substr($otp->code, 3));

        $this->assertTrue($this->otp()->verify('user@example.com', $spaced, 'login'));
    }

    public function test_invalidate_removes_outstanding_codes(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->assertSame(1, $this->otp()->invalidate('user@example.com', 'login'));
        $this->assertFalse($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }
}
