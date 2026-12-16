<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Exceptions\OtpLockedException;
use AsimCreative\Otp\GeneratedOtp;
use AsimCreative\Otp\Models\OtpCode;
use AsimCreative\Otp\Tests\TestCase;
use AsimCreative\Otp\VerificationStatus;
use Illuminate\Support\Carbon;

final class AttemptsAndLockoutTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('otp.max_attempts', 3);
        $app['config']->set('otp.lockout_minutes', 15);
    }

    private static function wrongCodeFor(GeneratedOtp $otp): string
    {
        return $otp->code === '999999' ? '111111' : '999999';
    }

    public function test_remaining_attempts_count_down(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $first = $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');
        $second = $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');

        $this->assertSame(VerificationStatus::Invalid, $first->status);
        $this->assertSame(2, $first->attemptsRemaining);
        $this->assertSame(1, $second->attemptsRemaining);
        $this->assertSame(2, OtpCode::query()->first()->attempts);
    }

    public function test_correct_code_still_works_before_the_limit(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');
        $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');

        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }

    public function test_reaching_the_limit_locks_out_and_burns_the_code(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');
        $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');
        $third = $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');

        $this->assertSame(VerificationStatus::Locked, $third->status);
        $this->assertSame(0, $third->attemptsRemaining);
        $this->assertSame(900, $third->retryAfterSeconds);

        // Even the correct code is refused now.
        $afterLock = $this->otp()->check('user@example.com', $otp->code, 'login');
        $this->assertSame(VerificationStatus::Locked, $afterLock->status);
        $this->assertTrue($this->otp()->isLocked('user@example.com', 'login'));
    }

    public function test_generating_a_new_code_is_refused_during_lockout(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->lockOut('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:05:00');

        try {
            $this->otp()->generate('user@example.com', 'login');
            $this->fail('Expected the identifier to be locked.');
        } catch (OtpLockedException $e) {
            $this->assertSame(600, $e->retryAfterSeconds);
            $this->assertSame('login', $e->purpose);
        }
    }

    public function test_lockout_expires(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->lockOut('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:15:01');

        $this->assertFalse($this->otp()->isLocked('user@example.com', 'login'));

        $otp = $this->otp()->generate('user@example.com', 'login');
        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }

    public function test_lockout_is_scoped_to_identifier_and_purpose(): void
    {
        $this->lockOut('user@example.com', 'login');

        $this->assertFalse($this->otp()->isLocked('other@example.com', 'login'));
        $this->assertFalse($this->otp()->isLocked('user@example.com', 'phone-verify'));

        $otp = $this->otp()->generate('user@example.com', 'phone-verify');
        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'phone-verify'));
    }

    public function test_expired_codes_do_not_count_attempts(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:30:00');
        $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');

        $this->assertSame(0, OtpCode::query()->first()->attempts);
    }

    private function lockOut(string $identifier, string $purpose): void
    {
        $otp = $this->otp()->generate($identifier, $purpose);

        for ($i = 0; $i < 3; $i++) {
            $this->otp()->check($identifier, self::wrongCodeFor($otp), $purpose);
        }

        $this->assertTrue($this->otp()->isLocked($identifier, $purpose));
    }
}
