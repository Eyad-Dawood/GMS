<?php

namespace App\Models;

use App\Enums\Billing\SubscriptionEventType;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\Concerns\HasPagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property int|null $subscription_period_id
 * @property SubscriptionEventType $event_type
 * @property SubscriptionStatus|null $from_status
 * @property SubscriptionStatus|null $to_status
 * @property SubscriptionTier|null $from_tier
 * @property SubscriptionTier|null $to_tier
 * @property int|null $actor_user_id
 * @property CarbonImmutable $effective_at
 * @property CarbonImmutable $recorded_at
 * @property string|null $reason
 * @property array<string, mixed>|null $metadata
 */
#[Fillable([
    'billing_account_id',
    'subscription_period_id',
    'event_type',
    'from_status',
    'to_status',
    'from_tier',
    'to_tier',
    'actor_user_id',
    'effective_at',
    'recorded_at',
    'reason',
    'metadata',
])]
class SubscriptionEvent extends Model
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
            'event_type' => SubscriptionEventType::class,
            'from_status' => SubscriptionStatus::class,
            'to_status' => SubscriptionStatus::class,
            'from_tier' => SubscriptionTier::class,
            'to_tier' => SubscriptionTier::class,
            'effective_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the billing account associated with this audit event.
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
     * Get the actor who initiated this event, or null for system transitions.
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Persist a subscription audit event inside the current transaction.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public static function record(
        BillingAccount $account,
        SubscriptionEventType $eventType,
        ?User $actor,
        CarbonImmutable $effectiveAt,
        CarbonImmutable $recordedAt,
        ?int $subscriptionPeriodId = null,
        ?SubscriptionStatus $fromStatus = null,
        ?SubscriptionStatus $toStatus = null,
        ?SubscriptionTier $fromTier = null,
        ?SubscriptionTier $toTier = null,
        ?string $reason = null,
        ?array $metadata = null,
    ): self {
        return self::query()->create([
            'billing_account_id' => $account->id,
            'subscription_period_id' => $subscriptionPeriodId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'from_tier' => $fromTier,
            'to_tier' => $toTier,
            'actor_user_id' => $actor?->id,
            'effective_at' => $effectiveAt,
            'recorded_at' => $recordedAt,
            'reason' => $reason,
            'metadata' => $metadata,
        ]);
    }
}
