<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Exceptions\OtpThrottledException;
use AsimCreative\Otp\Tests\TestCase;
use Illuminate\Support\Carbon;

final class RateLimitTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('otp.rate_limit.max_codes', 2);
        $app['config']->set('otp.rate_limit.per_minutes', 10);
    }

    public function test_generation_is_throttled_per_identifier_and_purpose(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'login');

        try {
            $this->otp()->generate('user@example.com', 'login');
            $this->fail('The third code within the window must be refused.');
        } catch (OtpThrottledException $e) {
            $this->assertSame(600, $e->retryAfterSeconds);
            $this->assertSame('user@example.com', $e->identifier);
        }
    }

    public function test_invalid_calls_do_not_use_up_the_rate_limit(): void
    {
        foreach ([['length' => 2], ['length' => 99], ['expiryMinutes' => 0]] as $arguments) {
            try {
                $this->otp()->generate('user@example.com', 'login', ...$arguments);
                $this->fail('The invalid call must be refused.');
            } catch (\InvalidArgumentException) {
            }
        }

        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'login');

        $this->expectException(OtpThrottledException::class);

        $this->otp()->generate('user@example.com', 'login');
    }

    public function test_other_identifiers_and_purposes_are_not_affected(): void
    {
        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'login');

        $this->otp()->generate('other@example.com', 'login');
        $this->otp()->generate('user@example.com', 'phone-verify');

        $this->addToAssertionCount(1);
    }

    public function test_identifier_case_and_spaces_share_one_limit(): void
    {
        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate(' USER@example.com', 'login');

        $this->expectException(OtpThrottledException::class);

        $this->otp()->generate('User@Example.com ', 'login');
    }

    public function test_limit_resets_after_the_window(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:10:01');

        $otp = $this->otp()->generate('user@example.com', 'login');
        $this->assertTrue($this->otp()->verify('user@example.com', $otp->code, 'login'));
    }

    public function test_limit_can_be_cleared(): void
    {
        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'login');

        $this->otp()->clearRateLimit('user@example.com', 'login');

        $this->otp()->generate('user@example.com', 'login');
        $this->addToAssertionCount(1);
    }

    public function test_cache_keys_do_not_contain_the_identifier(): void
    {
        $this->otp()->generate('user@example.com', 'login');

        $store = $this->app['cache']->store('array')->getStore();
        $keys = array_keys((new \ReflectionProperty($store, 'storage'))->getValue($store));

        $this->assertNotEmpty($keys);

        foreach ($keys as $key) {
            $this->assertStringNotContainsString('user@example.com', $key);
        }
    }

    public function test_daily_cap_stops_codes_across_windows(): void
    {
        config()->set('otp.rate_limit.max_codes_per_day', 3);
        $this->app->forgetInstance(\AsimCreative\Otp\OtpService::class);

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->otp()->generate('user@example.com', 'login');
        $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:11:00');
        $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 10:22:00');

        try {
            $this->otp()->generate('user@example.com', 'login');
            $this->fail('The fourth code within 24 hours must be refused.');
        } catch (OtpThrottledException $e) {
            $this->assertSame(86400 - 22 * 60, $e->retryAfterSeconds);
        }

        $this->otp()->generate('other@example.com', 'login');

        Carbon::setTestNow('2026-12-17 10:00:01');
        $this->otp()->generate('user@example.com', 'login');
    }

    public function test_daily_cap_of_zero_turns_it_off(): void
    {
        config()->set('otp.rate_limit.max_codes_per_day', 0);
        $this->app->forgetInstance(\AsimCreative\Otp\OtpService::class);

        for ($i = 0; $i < 12; $i++) {
            Carbon::setTestNow(Carbon::parse('2026-12-16 00:00:00')->addMinutes(11 * $i));
            $this->otp()->generate('user@example.com', 'login');
            $this->otp()->generate('user@example.com', 'login');
        }

        $this->addToAssertionCount(1);
    }

    public function test_clear_rate_limit_also_clears_the_daily_cap(): void
    {
        config()->set('otp.rate_limit.max_codes_per_day', 2);
        $this->app->forgetInstance(\AsimCreative\Otp\OtpService::class);

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->otp()->generate('user@example.com', 'login');
        Carbon::setTestNow('2026-12-16 10:11:00');
        $this->otp()->generate('user@example.com', 'login');

        $this->otp()->clearRateLimit('user@example.com', 'login');

        $this->otp()->generate('user@example.com', 'login');
        $this->addToAssertionCount(1);
    }
}
