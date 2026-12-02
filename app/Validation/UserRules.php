<?php

namespace App\Validation;

use Illuminate\Contracts\Validation\ValidationRule;

final class UserRules
{
    /** @var list<string> */
    public const NAME = GeneralRules::NAME;

    /** @var list<string> */
    public const EMAIL = GeneralRules::EMAIL;

    /** @var list<string> */
    public const LOGIN_PASSWORD = GeneralRules::LOGIN_PASSWORD;

    /**
     * Build the validation rules for a unique user email address.
     *
     * @return list<string>
     */
    public static function uniqueEmail(): array
    {
        return [
            ...self::EMAIL,
            'unique:users,email',
        ];
    }

    /**
     * Build the validation rules for setting or resetting a user password.
     *
     * @return list<ValidationRule|string>
     */
    public static function newPassword(bool $confirmed = true): array
    {
        return GeneralRules::newPassword($confirmed);
    }
}
