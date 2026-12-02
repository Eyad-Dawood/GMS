<?php

namespace App\Enums\Auth;

use InvalidArgumentException;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case OWNER = 'owner';
    case ADMIN = 'admin';

    // Default non-admin role used by UserFactory and tests.
    // Application code should not hardcode this case directly so it can be renamed or replaced freely.
    case USER = 'user';

    /**
     * Build a pipe-separated role string from the given roles.
     */
    public static function join(self ...$roles): string
    {
        if ($roles === []) {
            throw new InvalidArgumentException('At least one role must be provided.');
        }

        return implode('|', array_map(
            fn (self $role): string => $role->value,
            $roles
        ));
    }

    /**
     * Build the route middleware string for the given roles (e.g. "role:admin|customer").
     */
    public static function middleware(self ...$roles): string
    {
        return 'role:'.self::join(...$roles);
    }
}
