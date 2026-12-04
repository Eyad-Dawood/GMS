<?php

namespace App\DTOs\Billing;

use App\Enums\Billing\BillingCurrency;
use App\Support\BillingMoney;
use Carbon\CarbonImmutable;

final readonly class RecordPaymentFailureData
{
    public function __construct(
        public CarbonImmutable $failedAtUtc,
        public string $reason,
        public ?string $externalReference = null,
        public ?int $attemptedAmountPiasters = null,
        public BillingCurrency $currency = BillingCurrency::EGP,
        public ?int $subscriptionPeriodId = null,
    ) {}

    /**
     * Construct a payment failure DTO from validated request data.
     *
     * @param  array{
     *     failed_at: string,
     *     reason: string,
     *     external_reference?: string|null,
     *     attempted_amount_egp?: string|int|float|null,
     *     currency: string,
     *     subscription_period_id?: int|string|null
     * }  $data
     */
    public static function fromArray(array $data): self
    {
        $periodId = $data['subscription_period_id'] ?? null;
        $attemptedAmount = $data['attempted_amount_egp'] ?? null;
        $reference = $data['external_reference'] ?? null;

        return new self(
            failedAtUtc: CarbonImmutable::parse($data['failed_at'], 'UTC')->utc(),
            reason: trim($data['reason']),
            externalReference: $reference !== null && trim($reference) !== '' ? mb_strtoupper(trim($reference)) : null,
            attemptedAmountPiasters: $attemptedAmount !== null && $attemptedAmount !== ''
                ? BillingMoney::egpToPiasters((string) $attemptedAmount)
                : null,
            currency: BillingCurrency::from($data['currency']),
            subscriptionPeriodId: $periodId !== null && $periodId !== '' ? (int) $periodId : null,
        );
    }
}
