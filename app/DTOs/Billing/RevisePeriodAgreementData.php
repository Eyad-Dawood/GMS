<?php

namespace App\DTOs\Billing;

use App\Enums\Billing\BillingCurrency;
use App\Enums\Billing\SubscriptionTier;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;

final readonly class RevisePeriodAgreementData
{
    public function __construct(
        public SubscriptionTier $targetTier,
        public string $reason,
        public ?int $amountPiasters = null,
        public BillingCurrency $currency = BillingCurrency::EGP,
        public ?string $externalReference = null,
        public ?CarbonImmutable $paidAtUtc = null,
    ) {}

    /**
     * Construct a period agreement revision DTO from validated request data.
     *
     * @param  array{
     *     tier: string,
     *     reason: string,
     *     amount_egp?: string|int|float|null,
     *     currency?: string|null,
     *     external_reference?: string|null,
     *     paid_at?: string|null
     * }  $data
     */
    public static function fromArray(array $data): self
    {
        $amount = $data['amount_egp'] ?? null;
        $reference = $data['external_reference'] ?? null;
        $paidAt = $data['paid_at'] ?? null;
        $currency = $data['currency'] ?? null;

        return new self(
            targetTier: SubscriptionTier::from($data['tier']),
            reason: trim($data['reason']),
            amountPiasters: $amount !== null && $amount !== '' ? BillingMoney::egpToPiasters((string) $amount) : null,
            currency: $currency !== null && $currency !== '' ? BillingCurrency::from($currency) : BillingCurrency::EGP,
            externalReference: $reference !== null && trim($reference) !== '' ? mb_strtoupper(trim($reference)) : null,
            paidAtUtc: $paidAt !== null && trim($paidAt) !== '' ? CarbonImmutable::parse($paidAt, 'UTC')->utc() : null,
        );
    }
}
