<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Events\OtpFailed;
use AsimCreative\Otp\Events\OtpGenerated;
use AsimCreative\Otp\Events\OtpVerified;
use AsimCreative\Otp\Tests\TestCase;
use AsimCreative\Otp\VerificationStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

final class EventsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OtpGenerated::class, OtpVerified::class, OtpFailed::class]);
    }

    public function test_generated_event_carries_no_plain_code(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $otp = $this->otp()->generate('user@example.com', 'login');

        Event::assertDispatched(OtpGenerated::class, function (OtpGenerated $event) use ($otp): bool {
            $this->assertStringNotContainsString($otp->code, serialize($event));

            return $event->identifier === 'user@example.com'
                && $event->purpose === 'login'
                && $event->expiresAt->format('H:i') === '10:10';
        });
    }

    public function test_verified_event(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');
        $this->otp()->verify('user@example.com', $otp->code, 'login');

        Event::assertDispatched(OtpVerified::class, fn (OtpVerified $e): bool => $e->purpose === 'login');
        Event::assertNotDispatched(OtpFailed::class);
    }

    public function test_failed_event_for_a_wrong_code_reports_remaining_attempts(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');
        $this->otp()->verify('user@example.com', $otp->code === '000000' ? '000001' : '000000', 'login');

        Event::assertDispatched(OtpFailed::class, fn (OtpFailed $e): bool => $e->reason === VerificationStatus::Invalid
            && $e->attemptsRemaining === 4
            && ! $e->causedLockout());
        Event::assertNotDispatched(OtpVerified::class);
    }

    public function test_failed_event_for_expired_and_missing_codes(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        Carbon::setTestNow('2026-12-16 11:00:00');
        $this->otp()->verify('user@example.com', $otp->code, 'login');
        $this->otp()->verify('nobody@example.com', '123456', 'login');

        Event::assertDispatched(OtpFailed::class, fn (OtpFailed $e): bool => $e->reason === VerificationStatus::Expired);
        Event::assertDispatched(OtpFailed::class, fn (OtpFailed $e): bool => $e->reason === VerificationStatus::NotFound);
    }

    public function test_failed_event_marks_the_lockout(): void
    {
        $this->app['config']->set('otp.max_attempts', 1);
        $this->app->forgetInstance(\AsimCreative\Otp\OtpService::class);

        $otp = $this->otp()->generate('user@example.com', 'login');
        $this->otp()->verify('user@example.com', $otp->code === '000000' ? '000001' : '000000', 'login');

        Event::assertDispatched(OtpFailed::class, fn (OtpFailed $e): bool => $e->causedLockout());
    }
}
