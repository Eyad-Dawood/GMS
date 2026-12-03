<?php

namespace App\Notifications\Onboarding;

use App\Notifications\Concerns\ConfiguresQueuedRetry;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerInvitationNotification extends Notification implements ShouldQueue
{
    use ConfiguresQueuedRetry, Queueable;

    public function __construct(
        public int $invitationId,
        public string $gymName,
        public string $acceptUrl,
        public CarbonImmutable $expiresAtUtc,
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
        return (new MailMessage)
            ->subject(__('onboarding.email_subject', ['gym' => $this->gymName]))
            ->line(__('onboarding.email_intro', ['gym' => $this->gymName]))
            ->line(__('onboarding.email_reference', ['id' => $this->invitationId]))
            ->action(__('onboarding.email_action'), $this->acceptUrl)
            ->line(__('onboarding.email_expires', [
                'expires_at' => $this->expiresAtUtc->format('Y-m-d H:i:s').' UTC',
            ]))
            ->line(__('onboarding.email_ignore'));
    }
}
