<?php

namespace App\Notifications\Auth;

use App\Enums\Auth\OtpPurpose;
use App\Notifications\Concerns\ConfiguresQueuedRetry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendOtpNotification extends Notification implements ShouldQueue
{
    use ConfiguresQueuedRetry, Queueable;

    public function __construct(
        public string $code,
        public OtpPurpose $purpose,
    ) {
        $this->configureQueuedRetry();
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $expiresInMinutes = (int) config('auth.otp.expires_in', 10);

        $subject = match ($this->purpose) {
            OtpPurpose::EMAIL_VERIFICATION => __('auth.otp_email_verification_subject'),
            OtpPurpose::PASSWORD_RESET => __('auth.otp_password_reset_subject'),
        };

        $line = match ($this->purpose) {
            OtpPurpose::EMAIL_VERIFICATION => __('auth.otp_email_verification_line'),
            OtpPurpose::PASSWORD_RESET => __('auth.otp_password_reset_line'),
        };

        return (new MailMessage)
            ->subject($subject)
            ->line($line)
            ->line(__('auth.otp_code_line', ['code' => $this->code]))
            ->line(__('auth.otp_expires_line', ['minutes' => $expiresInMinutes]))
            ->line(__('auth.otp_ignore_line'));
    }
}
