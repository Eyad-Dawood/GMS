<?php

namespace App\Validation;

use App\Enums\Billing\BillingCurrency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class BillingRules
{
    /** @var list<string> */
    public const EGP_AMOUNT = ['numeric', 'gt:0', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/'];

    /** @var list<string> */
    public const EXTERNAL_REFERENCE = ['string', 'max:191'];

    /** @var list<string> */
    public const REASON = ['string', 'min:3', 'max:1000'];

    /** @var list<string> */
    public const NOTES = ['string', 'max:1000'];

    /** @var list<string> */
    public const UTC_DATETIME = ['date'];

    /** @var list<string> */
    public const GRACE_DURATION_HOURS = ['integer', 'min:1', 'max:720'];

    /**
     * Build the validation rules for selecting a SaaS subscription tier.
     *
     * @return list<ValidationRule|string>
     */
    public static function tier(): array
    {
        return GymRules::tier();
    }

    /**
     * Build the validation rules for selecting a billing currency.
     *
     * @return list<ValidationRule|string>
     */
    public static function currency(): array
    {
        return [
            'string',
            Rule::enum(BillingCurrency::class),
        ];
    }
}
