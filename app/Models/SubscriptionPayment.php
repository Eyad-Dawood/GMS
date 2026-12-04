<?php

namespace App\Models;

use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionPaymentStatus;
use App\Models\Concerns\HasPagination;
use App\Support\BillingMoney;
use App\Traits\Normalizations\NormalizesExternalReference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property int $subscription_period_id
 * @property string $external_reference
 * @property int $amount_piasters
 * @property BillingCurrency $currency
 * @property SubscriptionPaymentStatus $status
 * @property CarbonImmutable $paid_at
 * @property CarbonImmutable $confirmed_at
 * @property int|null $confirmed_by_user_id
 * @property string|null $notes
 */
#[Fillable([
    'billing_account_id',
    'subscription_period_id',
    'external_reference',
    'amount_piasters',
    'currency',
    'status',
    'paid_at',
    'confirmed_at',
    'confirmed_by_user_id',
    'notes',
])]
class SubscriptionPayment extends Model
{
    use HasPagination, NormalizesExternalReference;

    /**
     * Normalize external payment references before persistence.
     *
     * @return Attribute<string, string|null>
     */
    protected function externalReference(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $this->normalizeExternalReference($value),
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_piasters' => 'integer',
            'currency' => BillingCurrency::class,
            'status' => SubscriptionPaymentStatus::class,
            'paid_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the billing account that owns this payment.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Get the subscription period settled by this payment.
     */
    public function subscriptionPeriod(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPeriod::class);
    }

    /**
     * Get the SuperAdmin user who confirmed this payment.
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    /**
     * Get the correction record reversing this payment, if any.
     */
    public function correction(): HasOne
    {
        return $this->hasOne(SubscriptionPaymentCorrection::class);
    }

    /**
     * Format the payment amount in EGP for display.
     */
    public function formattedAmount(): string
    {
        return BillingMoney::formatPiasters($this->amount_piasters, $this->currency);
    }
}
