<?php

namespace App\DTOs\Billing;

use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPeriod;

final readonly class PaymentConfirmationResult
{
    public function __construct(
        public SubscriptionPayment $payment,
        public SubscriptionPeriod $period,
        public SubscriptionSnapshot $snapshot,
        public bool $replayed,
        public bool $restoredAccess,
    ) {}
}
