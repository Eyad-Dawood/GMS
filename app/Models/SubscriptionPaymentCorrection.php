<?php

namespace App\Models;

use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Billing\SubscriptionTier;
use App\Models\Concerns\HasPagination;
use App\Traits\Normalizations\NormalizesExternalReference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $billing_account_id
 * @property int $subscription_payment_id
 * @property int $subscription_period_id
 * @property string $correction_reference
 * @property string $reason
 * @property int|null $corrected_by_user_id
 * @property CarbonImmutable $corrected_at
 * @property SubscriptionStatus $resulting_status
 * @property SubscriptionTier $resulting_tier
 */
#[Fillable([
    'billing_account_id',
    'subscription_payment_id',
    'subscription_period_id',
    'correction_reference',
    'reason',
    'corrected_by_user_id',
    'corrected_at',
    'resulting_status',
    'resulting_tier',
])]
class SubscriptionPaymentCorrection extends Model
{
    use HasPagination, NormalizesExternalReference;

    /**
     * Normalize correction references before persistence.
     *
     * @return Attribute<string, string|null>
     */
    protected function correctionReference(): Attribute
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
            'corrected_at' => 'immutable_datetime',
            'resulting_status' => SubscriptionStatus::class,
            'resulting_tier' => SubscriptionTier::class,
        ];
    }

    /**
     * Get the billing account associated with this correction.
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * Get the original payment reversed by this correction.
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'subscription_payment_id');
    }

    /**
     * Get the period affected by this correction.
     */
    public function subscriptionPeriod(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPeriod::class);
    }

    /**
     * Get the SuperAdmin user who recorded this correction.
     */
    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_user_id');
    }
}
