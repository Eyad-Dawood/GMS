<?php

namespace App\DTOs\Billing;

use App\Enums\Billing\BillingCurrency;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;

final readonly class ConfirmManualPaymentData
{
    public function __construct(
        public int $amountPiasters,
        public BillingCurrency $currency,
        public string $externalReference,
        public CarbonImmutable $paidAtUtc,
        public ?int $subscriptionPeriodId = null,
        public ?string $notes = null,
    ) {}

    /**
     * Construct a payment confirmation DTO from validated request data.
     *
     * @param  array{
     *     amount_egp: string|int|float,
     *     currency: string,
     *     external_reference: string,
     *     paid_at: string,
     *     subscription_period_id?: int|string|null,
     *     notes?: string|null
     * }  $data
     */
    public static function fromArray(array $data): self
    {
        $periodId = $data['subscription_period_id'] ?? null;

        return new self(
            amountPiasters: BillingMoney::egpToPiasters((string) $data['amount_egp']),
            currency: BillingCurrency::from($data['currency']),
            externalReference: mb_strtoupper(trim($data['external_reference'])),
            paidAtUtc: CarbonImmutable::parse($data['paid_at'], 'UTC')->utc(),
            subscriptionPeriodId: $periodId !== null && $periodId !== '' ? (int) $periodId : null,
            notes: isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
        );
    }
}
