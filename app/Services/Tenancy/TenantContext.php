<?php

namespace App\Services\Tenancy;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\User;

class TenantContext
{
    private ?int $gymId = null;

    /**
     * Set the active gym tenant ID for the current request or execution unit.
     */
    public function set(?int $gymId): void
    {
        $this->gymId = $gymId;
    }

    /**
     * Get the active gym tenant ID, or null when no tenant is bound.
     */
    public function id(): ?int
    {
        return $this->gymId;
    }

    /**
     * Determine whether a gym tenant context is currently active.
     */
    public function hasTenant(): bool
    {
        return $this->gymId !== null;
    }

    /**
     * Clear the active gym tenant context.
     */
    public function clear(): void
    {
        $this->gymId = null;
    }

    /**
     * Assert that the active tenant context and authenticated user are authorized for the given gym.
     *
     * @throws BusinessException
     */
    public function assertUserCanAccessGym(?User $user, Gym $gym): void
    {
        if (
            $this->gymId === null
            || $user === null
            || (int) $gym->id !== $this->gymId
            || (int) $user->gym_id !== (int) $gym->id
        ) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }
    }

    /**
     * Execute a callback within a temporary gym tenant context, restoring the previous context afterward.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runFor(?int $gymId, callable $callback): mixed
    {
        $previous = $this->gymId;
        $this->gymId = $gymId;

        try {
            return $callback();
        } finally {
            $this->gymId = $previous;
        }
    }
}
