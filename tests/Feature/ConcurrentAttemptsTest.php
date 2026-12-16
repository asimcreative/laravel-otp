<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\GeneratedOtp;
use AsimCreative\Otp\Models\OtpCode;
use AsimCreative\Otp\Tests\TestCase;
use AsimCreative\Otp\VerificationStatus;
use Illuminate\Support\Carbon;

/**
 * Simulates another request writing to the same code between the moment
 * check() reads the row and the moment it decides. The decision must be
 * taken on the state under the row lock, not on a stale read.
 */
final class ConcurrentAttemptsTest extends TestCase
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

    public function test_failed_attempts_are_counted_atomically(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');
        $id = OtpCode::query()->value('id');

        // Two other wrong attempts land right after this request read the row.
        $this->onceAfterRetrieve(static function () use ($id): void {
            OtpCode::query()->whereKey($id)->update(['attempts' => 2]);
        });

        $result = $this->otp()->check('user@example.com', self::wrongCodeFor($otp), 'login');

        $this->assertSame(VerificationStatus::Locked, $result->status);
        $this->assertSame(3, OtpCode::query()->find($id)->attempts);
        $this->assertTrue($this->otp()->isLocked('user@example.com', 'login'));
    }

    public function test_a_lockout_set_by_a_concurrent_request_is_seen_under_the_lock(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        // Another request for the same identifier and purpose locked it out
        // (on an older code row) after this request started.
        $this->onceAfterRetrieve(static function (): void {
            OtpCode::query()->create([
                'identifier' => 'user@example.com',
                'purpose' => 'login',
                'code_hash' => 'x',
                'attempts' => 3,
                'expires_at' => Carbon::now()->addMinutes(10),
                'consumed_at' => Carbon::now(),
                'locked_until' => Carbon::now()->addMinutes(15),
            ]);
        });

        $result = $this->otp()->check('user@example.com', $otp->code, 'login');

        $this->assertSame(VerificationStatus::Locked, $result->status);
    }

    /**
     * Run $callback once, the first time check() loads an OTP row.
     */
    private function onceAfterRetrieve(\Closure $callback): void
    {
        $fired = false;

        OtpCode::retrieved(static function () use (&$fired, $callback): void {
            if ($fired) {
                return;
            }

            $fired = true;
            $callback();
        });
    }
}
