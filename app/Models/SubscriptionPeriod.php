<?php

namespace App\Models;

use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionPeriodStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\Concerns\HasPagination;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property int $sequence_number
 * @property SubscriptionTier $tier
 * @property int $agreed_amount_piasters
 * @property BillingCurrency $currency
 * @property SubscriptionPeriodStatus $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable|null $grace_starts_at
 * @property CarbonImmutable|null $grace_ends_at
 * @property bool $is_prepaid_trial_term
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $confirmed_at
 * @property int|null $revised_from_period_id
 */
#[Fillable([
    'billing_account_id',
    'sequence_number',
    'tier',
    'agreed_amount_piasters',
    'currency',
    'status',
    'starts_at',
    'ends_at',
    'grace_starts_at',
    'grace_ends_at',
    'is_prepaid_trial_term',
    'paid_at',
    'confirmed_at',
    'revised_from_period_id',
])]
class SubscriptionPeriod extends Model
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
            'sequence_number' => 'integer',
            'tier' => SubscriptionTier::class,
            'agreed_amount_piasters' => 'integer',
            'currency' => BillingCurrency::class,
            'status' => SubscriptionPeriodStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'grace_starts_at' => 'immutable_datetime',
            'grace_ends_at' => 'immutable_datetime',
            'is_prepaid_trial_term' => 'boolean',
            'paid_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the billing account that owns this period.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Get the earlier agreement period that this period revised, if any.
     */
    public function revisedFromPeriod(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revised_from_period_id');
    }

    /**
     * Get all manual payments linked to this period.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * Get all payment failure entries linked to this period.
     */
    public function paymentFailures(): HasMany
    {
        return $this->hasMany(SubscriptionPaymentFailure::class);
    }

    /**
     * Format the agreed price in EGP for display.
     */
    public function formattedAgreedAmount(): string
    {
        return BillingMoney::formatPiasters($this->agreed_amount_piasters, $this->currency);
    }
}
