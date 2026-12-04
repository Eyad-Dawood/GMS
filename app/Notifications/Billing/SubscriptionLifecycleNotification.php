<?php

namespace App\Notifications\Billing;

use App\Enums\Billing\SubscriptionNoticeType;
use App\Enums\Billing\SubscriptionTier;
use App\Notifications\Concerns\ConfiguresQueuedRetry;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionLifecycleNotification extends Notification implements ShouldQueue
{
    use ConfiguresQueuedRetry, Queueable;

    public function __construct(
        public SubscriptionNoticeType $noticeType,
        public int $billingAccountId,
        public string $billingAccountName,
        public SubscriptionTier $tier,
        public ?CarbonImmutable $deadlineUtc,
        public string $displayTimezone,
        public ?string $externalReference = null,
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
        $tierLabel = $this->tier->label();
        $localDeadline = $this->deadlineUtc?->utc()->setTimezone($this->displayTimezone)->format('Y-m-d H:i:s T');
        $utcDeadline = $this->deadlineUtc?->utc()->format('Y-m-d H:i:s').' UTC';

        $message = (new MailMessage)
            ->subject(__('billing.notices.'.$this->noticeType->value.'.subject', [
                'account' => $this->billingAccountName,
            ]))
            ->line(__('billing.notices.'.$this->noticeType->value.'.body', [
                'account' => $this->billingAccountName,
                'tier' => $tierLabel,
                'deadline_local' => $localDeadline ?? __('billing.not_applicable'),
                'deadline_utc' => $utcDeadline ?? __('billing.not_applicable'),
            ]))
            ->line(__('billing.notices.account_reference', ['id' => $this->billingAccountId]));

        if ($this->externalReference !== null) {
            $message->line(__('billing.notices.payment_reference', ['reference' => $this->externalReference]));
        }

        return $message->line(__('billing.notices.'.$this->noticeType->value.'.action_note'));
    }
}
