<?php

namespace App\Support;

use App\Enums\Billing\BillingCurrency;
use InvalidArgumentException;

final class BillingMoney
{
    public const PIASTERS_PER_EGP = 100;

    /**
     * Convert a validated EGP decimal string (up to 2 decimal places) to integer piasters without float rounding.
     */
    public static function egpToPiasters(string $egp): int
    {
        $normalized = trim($egp);

        if (! preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException("Invalid EGP amount string [{$egp}].");
        }

        $whole = (int) $matches[1];
        $fractional = str_pad($matches[2] ?? '', 2, '0', STR_PAD_RIGHT);

        return ($whole * self::PIASTERS_PER_EGP) + (int) $fractional;
    }

    /**
     * Format integer piasters as a human-readable currency amount (e.g. "500.00 EGP").
     */
    public static function formatPiasters(int $piasters, BillingCurrency $currency = BillingCurrency::EGP): string
    {
        return number_format($piasters / self::PIASTERS_PER_EGP, 2).' '.$currency->value;
    }

    /**
     * Format integer piasters as a plain decimal input string (e.g. "500.00").
     */
    public static function formatInputPiasters(int $piasters): string
    {
        return number_format($piasters / self::PIASTERS_PER_EGP, 2, '.', '');
    }
}
