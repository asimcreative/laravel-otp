<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Notifications;

use AsimCreative\Otp\GeneratedOtp;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Example mail notification that delivers a code.
 *
 *     $otp = Otp::generate($user->email, 'login');
 *     $user->notify(new OtpNotification($otp));
 *
 *     // Or without a user model:
 *     Notification::route('mail', $email)->notify(new OtpNotification($otp));
 *
 * It is intentionally not queued: a queued notification is serialized into
 * the jobs table, which would store the plain code. If you queue it, make
 * sure the queue storage is encrypted or short-lived.
 *
 * Extend the idea for SMS or WhatsApp by adding a channel and a toXxx()
 * method in your own notification class.
 */
final class OtpNotification extends Notification
{
    public function __construct(
        public readonly GeneratedOtp $otp,
        private readonly ?string $appName = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = $this->appName ?? (string) config('app.name', 'our app');
        $minutes = max(1, $this->otp->expiresInMinutes());

        return (new MailMessage())
            ->subject(sprintf('Your %s verification code', $app))
            ->greeting('Your verification code')
            ->line(sprintf('Use this code to %s:', $this->action()))
            ->line('**'.$this->otp->code.'**')
            ->line(sprintf('It expires in %d minute%s and can be used once.', $minutes, $minutes === 1 ? '' : 's'))
            ->line('If you did not request this code, you can ignore this e-mail. Never share it with anyone.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        // Used by the database channel; deliberately excludes the code.
        return [
            'purpose' => $this->otp->purpose,
            'expires_at' => $this->otp->expiresAt->toIso8601String(),
        ];
    }

    private function action(): string
    {
        return match ($this->otp->purpose) {
            'login' => 'sign in',
            'password-reset' => 'reset your password',
            'email-verify' => 'verify your e-mail address',
            'phone-verify' => 'verify your phone number',
            default => 'continue',
        };
    }
}
