<?php

namespace App\Models;

use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\Concerns\HasPagination;
use App\Settings\BusinessSettings;
use Carbon\CarbonImmutable;
use Database\Factories\BillingAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int|null $billing_contact_user_id
 * @property SubscriptionTier $subscription_tier
 * @property SubscriptionStatus $subscription_status
 * @property int|null $negotiated_enterprise_price_piasters
 * @property CarbonImmutable $trial_starts_at
 * @property CarbonImmutable $trial_ends_at
 * @property int|null $billing_anchor_day
 * @property string|null $billing_anchor_time
 * @property SubscriptionTier|null $scheduled_tier
 * @property int|null $scheduled_tier_requested_by_user_id
 * @property CarbonImmutable|null $scheduled_tier_requested_at
 */
#[Fillable([
    'name',
    'billing_contact_user_id',
    'subscription_tier',
    'subscription_status',
    'negotiated_enterprise_price_piasters',
    'trial_starts_at',
    'trial_ends_at',
    'billing_anchor_day',
    'billing_anchor_time',
    'scheduled_tier',
    'scheduled_tier_requested_by_user_id',
    'scheduled_tier_requested_at',
])]
class BillingAccount extends Model
{
    /** @use HasFactory<BillingAccountFactory> */
    use HasFactory, HasPagination;

    /** @var array<string, mixed> */
    protected $attributes = [
        'subscription_status' => SubscriptionStatus::TRIALING->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subscription_tier' => SubscriptionTier::class,
            'subscription_status' => SubscriptionStatus::class,
            'negotiated_enterprise_price_piasters' => 'integer',
            'trial_starts_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
            'billing_anchor_day' => 'integer',
            'scheduled_tier' => SubscriptionTier::class,
            'scheduled_tier_requested_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the designated billing contact owner for this account.
     */
    public function billingContact(): BelongsTo
    {
        return $this->belongsTo(User::class, 'billing_contact_user_id');
    }

    /**
     * Get the administrator who requested the pending scheduled tier change.
     */
    public function scheduledTierRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_tier_requested_by_user_id');
    }

    /**
     * Get all gym tenants billed under this billing account.
     */
    public function gyms(): HasMany
    {
        return $this->hasMany(Gym::class);
    }

    /**
     * Get all owner invitations linked to this billing account.
     */
    public function ownerInvitations(): HasMany
    {
        return $this->hasMany(OwnerInvitation::class);
    }

    /**
     * Get all subscription periods for this billing account.
     */
    public function subscriptionPeriods(): HasMany
    {
        return $this->hasMany(SubscriptionPeriod::class);
    }

    /**
     * Get all manual payment confirmations recorded for this billing account.
     */
    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * Get all recorded payment failure entries for this billing account.
     */
    public function subscriptionPaymentFailures(): HasMany
    {
        return $this->hasMany(SubscriptionPaymentFailure::class);
    }

    /**
     * Get all manual payment corrections recorded for this billing account.
     */
    public function subscriptionPaymentCorrections(): HasMany
    {
        return $this->hasMany(SubscriptionPaymentCorrection::class);
    }

    /**
     * Get all subscription audit events recorded for this billing account.
     */
    public function subscriptionEvents(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class);
    }

    /**
     * Get all deduplicated billing notice delivery logs for this billing account.
     */
    public function subscriptionNoticeDeliveries(): HasMany
    {
        return $this->hasMany(SubscriptionNoticeDelivery::class);
    }

    /**
     * Lock the billing account and eager-load the relations required for billing and lifecycle calculations.
     */
    public static function lockForUpdateWithBillingRelations(int $accountId): self
    {
        return self::query()
            ->with(['billingContact', 'gyms', 'subscriptionPeriods'])
            ->whereKey($accountId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Resolve the configured or negotiated monthly EGP price in piasters for the given tier, or null if unset.
     */
    public function agreedPricePiastersFor(SubscriptionTier $tier, ?BusinessSettings $businessSettings = null): ?int
    {
        if ($tier === SubscriptionTier::ENTERPRISE) {
            return $this->negotiated_enterprise_price_piasters;
        }

        return ($businessSettings ?? app(BusinessSettings::class))->monthlyPricePiastersFor($tier);
    }
}
