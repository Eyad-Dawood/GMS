<?php

namespace App\Services\Tenancy;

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
