<?php

namespace App\DTOs\Billing;

use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentCorrection;
use App\Models\SubscriptionPeriod;

final readonly class PaymentCorrectionResult
{
    public function __construct(
        public SubscriptionPaymentCorrection $correction,
        public SubscriptionPayment $payment,
        public SubscriptionPeriod $period,
        public SubscriptionSnapshot $snapshot,
        public bool $replayed,
    ) {}
}
