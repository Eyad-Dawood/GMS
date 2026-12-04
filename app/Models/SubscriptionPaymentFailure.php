<?php

namespace App\Models;

use App\Enums\Billing\BillingCurrency;
use App\Models\Concerns\HasPagination;
use App\Support\BillingMoney;
use App\Traits\Normalizations\NormalizesExternalReference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property int|null $subscription_period_id
 * @property string|null $external_reference
 * @property int|null $attempted_amount_piasters
 * @property BillingCurrency $currency
 * @property CarbonImmutable $failed_at
 * @property string $reason
 * @property bool $ignored_as_stale
 * @property int|null $recorded_by_user_id
 */
#[Fillable([
    'billing_account_id',
    'subscription_period_id',
    'external_reference',
    'attempted_amount_piasters',
    'currency',
    'failed_at',
    'reason',
    'ignored_as_stale',
    'recorded_by_user_id',
])]
class SubscriptionPaymentFailure extends Model
{
    use HasPagination, NormalizesExternalReference;

    /**
     * Normalize optional external references before persistence.
     *
     * @return Attribute<string|null, string|null>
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
            'attempted_amount_piasters' => 'integer',
            'currency' => BillingCurrency::class,
            'failed_at' => 'immutable_datetime',
            'ignored_as_stale' => 'boolean',
        ];
    }

    /**
     * Get the billing account associated with this failure record.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Get the period associated with this failure record, if known.
     */
    public function subscriptionPeriod(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPeriod::class);
    }

    /**
     * Get the SuperAdmin user who recorded this failure.
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * Format the attempted amount in EGP for display, if provided.
     */
    public function formattedAttemptedAmount(): ?string
    {
        if ($this->attempted_amount_piasters === null) {
            return null;
        }

        return BillingMoney::formatPiasters($this->attempted_amount_piasters, $this->currency);
    }
}
