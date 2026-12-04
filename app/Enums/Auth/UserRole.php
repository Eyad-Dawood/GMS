<?php

namespace App\Enums\Auth;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\User;
use InvalidArgumentException;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case OWNER = 'owner';

    // Default non-privileged role used by UserFactory and tests.
    // Application code should not hardcode this case directly so it can be renamed or replaced freely.
    case USER = 'user';

    /**
     * Determine whether the role is permitted to establish a web portal session.
     */
    public function canAccessWebPortal(): bool
    {
        return $this->defaultWebRouteName() !== null;
    }

    /**
     * Resolve the default named route for supported web portal roles.
     */
    public function defaultWebRouteName(): ?string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'platform.gyms.index',
            self::OWNER => 'owner.dashboard',
            default => null,
        };
    }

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
     * Build the route middleware string for the given roles (e.g. "role:super_admin|owner").
     */
    public static function middleware(self ...$roles): string
    {
        return 'role:'.self::join(...$roles);
    }

    /**
     * Assert that the user holds one of the required roles, throwing a localized 403 BusinessException otherwise.
     *
     * @throws BusinessException
     */
    public static function assertMatches(User $user, self ...$roles): void
    {
        if (! in_array($user->role, $roles, true)) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }
    }
}
