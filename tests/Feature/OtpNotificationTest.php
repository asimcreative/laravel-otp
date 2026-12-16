<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Tests\Feature;

use AsimCreative\Otp\Notifications\OtpNotification;
use AsimCreative\Otp\Tests\TestCase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

final class OtpNotificationTest extends TestCase
{
    public function test_mail_contains_the_code_and_expiry(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $otp = $this->otp()->generate('user@example.com', 'login');

        $mail = (new OtpNotification($otp, 'Acme Store'))->toMail(new AnonymousNotifiable());
        $text = implode("\n", $mail->introLines);

        $this->assertSame('Your Acme Store verification code', $mail->subject);
        $this->assertStringContainsString($otp->code, $text);
        $this->assertStringContainsString('sign in', $text);
        $this->assertStringContainsString('expires in 10 minutes', $text);
    }

    public function test_it_can_be_sent_to_an_address_without_a_user_model(): void
    {
        Notification::fake();

        $otp = $this->otp()->generate('user@example.com', 'email-verify');
        Notification::route('mail', 'user@example.com')->notify(new OtpNotification($otp));

        Notification::assertSentOnDemand(
            OtpNotification::class,
            fn (OtpNotification $notification, array $channels, object $notifiable): bool => $channels === ['mail']
                && $notifiable->routes['mail'] === 'user@example.com'
                && $notification->otp->code === $otp->code,
        );
    }

    public function test_array_form_never_contains_the_code(): void
    {
        $otp = $this->otp()->generate('user@example.com', 'login');

        $array = (new OtpNotification($otp))->toArray(new AnonymousNotifiable());

        $this->assertNotContains($otp->code, $array);
        $this->assertSame('login', $array['purpose']);
    }

    public function test_notification_is_not_queued_by_default(): void
    {
        $this->assertNotInstanceOf(ShouldQueue::class, new OtpNotification($this->otp()->generate('a@b.c')));
    }
}
