<?php

namespace App\Validation;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

final class GeneralRules
{
    /** @var list<string> */
    public const NAME = ['string', 'max:255'];

    /** @var list<string> */
    public const EMAIL = ['string', 'email', 'max:255'];

    /** @var list<string> */
    public const LOGIN_PASSWORD = ['string'];

    /** @var list<string> */
    public const OTP_CODE = ['string', 'digits:6'];

    /** @var list<string> */
    public const TIMEZONE = ['string', 'timezone:all'];

    /**
     * Build the shared validation rules for creating or resetting a password.
     *
     * @return list<ValidationRule|string>
     */
    public static function newPassword(bool $confirmed = true): array
    {
        return [
            'string',
            Password::defaults(),
            ...($confirmed ? ['confirmed'] : []),
        ];
    }

    /**
     * Build the shared validation rules for a client-controlled pagination size.
     *
     * @return list<string>
     */
    public static function perPage(): array
    {
        return [
            'integer',
            'min:1',
            'max:'.(int) config('pagination.max', 100),
        ];
    }
}
