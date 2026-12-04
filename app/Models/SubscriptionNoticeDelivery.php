<?php

namespace App\Models;

use App\Enums\Billing\SubscriptionNoticeType;
use App\Models\Concerns\HasPagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property int|null $subscription_period_id
 * @property int $recipient_user_id
 * @property SubscriptionNoticeType $notice_type
 * @property string $deduplication_key
 * @property CarbonImmutable $effective_at
 * @property CarbonImmutable $queued_at
 */
#[Fillable([
    'billing_account_id',
    'subscription_period_id',
    'recipient_user_id',
    'notice_type',
    'deduplication_key',
    'effective_at',
    'queued_at',
])]
class SubscriptionNoticeDelivery extends Model
{
    use HasPagination;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notice_type' => SubscriptionNoticeType::class,
            'effective_at' => 'immutable_datetime',
            'queued_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the billing account associated with this delivery record.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Get the related subscription period, if any.
     */
    public function subscriptionPeriod(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPeriod::class);
    }

    /**
     * Get the designated billing contact recipient user.
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}
