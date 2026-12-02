<?php

namespace App\Validation;

use App\Enums\Billing\SubscriptionTier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class GymRules
{
    /** @var list<string> */
    public const NAME = GeneralRules::NAME;

    /** @var list<string> */
    public const TIMEZONE = GeneralRules::TIMEZONE;

    /**
     * Build the validation rules for selecting a SaaS subscription tier.
     *
     * @return list<ValidationRule|string>
     */
    public static function tier(): array
    {
        return [
            'string',
            Rule::enum(SubscriptionTier::class),
        ];
    }
}
