<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Facades\Otp;
use AsimCreative\Otp\Models\OtpCode;
use AsimCreative\Otp\Tests\TestCase;
use Illuminate\Support\Carbon;

final class FacadeAndPruneTest extends TestCase
{
    /**
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['Otp' => Otp::class];
    }

    public function test_facade_round_trip(): void
    {
        $otp = Otp::generate('03001234567', 'phone-verify');

        $this->assertTrue(Otp::verify('03001234567', $otp->code, 'phone-verify'));
        $this->assertFalse(Otp::isLocked('03001234567', 'phone-verify'));
    }

    public function test_prune_removes_old_expired_and_used_codes_only(): void
    {
        Carbon::setTestNow('2026-12-14 09:00:00');
        Otp::generate('old-expired@example.com', 'login');
        $used = Otp::generate('old-used@example.com', 'login');
        Otp::verify('old-used@example.com', $used->code, 'login');

        Carbon::setTestNow('2026-12-16 10:00:00');
        Otp::generate('fresh@example.com', 'login');

        $this->artisan('otp:prune')
            ->expectsOutput('Deleted 2 one-time passcode records.')
            ->assertSuccessful();

        $this->assertSame(['fresh@example.com'], OtpCode::query()->pluck('identifier')->all());
    }

    public function test_prune_keeps_active_lockouts(): void
    {
        $this->app['config']->set('otp.max_attempts', 1);
        $this->app['config']->set('otp.lockout_minutes', 60 * 48);
        $this->app->forgetInstance(\AsimCreative\Otp\OtpService::class);
        Otp::clearResolvedInstances();

        Carbon::setTestNow('2026-12-14 09:00:00');
        $otp = Otp::generate('locked@example.com', 'login');
        Otp::verify('locked@example.com', $otp->code === '000000' ? '000001' : '000000', 'login');

        Carbon::setTestNow('2026-12-16 08:00:00');
        $this->artisan('otp:prune', ['--hours' => 1])->assertSuccessful();

        $this->assertTrue(Otp::isLocked('locked@example.com', 'login'));
    }

    public function test_negative_hours_are_rejected(): void
    {
        $this->artisan('otp:prune', ['--hours' => -1])->assertExitCode(2);
    }
}
