<?php

namespace App\Models\Concerns;

use App\Models\Gym;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Enforces PRD §2.1 single-database multi-tenant isolation via gym_id.
 *
 * @phpstan-require-extends Model
 *
 * @mixin Model
 *
 * @method static mixed addGlobalScope(\Illuminate\Database\Eloquent\Scope|\Closure|string $scope, \Illuminate\Database\Eloquent\Scope|\Closure|null $implementation = null)
 * @method static void creating(\Illuminate\Events\QueuedClosure|callable|array|string $callback)
 * @method static void updating(\Illuminate\Events\QueuedClosure|callable|array|string $callback)
 * @method static void deleting(\Illuminate\Events\QueuedClosure|callable|array|string $callback)
 */
trait BelongsToGym
{
    /**
     * Boot the tenant global scope and write guards for gym-owned models.
     */
    public static function bootBelongsToGym(): void
    {
        static::addGlobalScope('gym', function (Builder $builder): void {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                // Fail closed when no tenant context is bound.
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->qualifyColumn('gym_id'), $tenantId);
        });

        static::creating(function (Model $model): void {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new AuthorizationException(__('tenancy.missing_context'));
            }

            $modelGymId = $model->getAttribute('gym_id');

            if ($modelGymId === null) {
                $model->setAttribute('gym_id', $tenantId);

                return;
            }

            if ((int) $modelGymId !== $tenantId) {
                throw new AuthorizationException(__('tenancy.cross_tenant_write'));
            }
        });

        static::updating(function (Model $model): void {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new AuthorizationException(__('tenancy.missing_context'));
            }

            $originalGymId = $model->getOriginal('gym_id');
            $currentGymId = $model->getAttribute('gym_id');

            if ((int) $originalGymId !== $tenantId || (int) $currentGymId !== $tenantId) {
                throw new AuthorizationException(__('tenancy.cross_tenant_write'));
            }
        });

        static::deleting(function (Model $model): void {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new AuthorizationException(__('tenancy.missing_context'));
            }

            if ((int) $model->getOriginal('gym_id') !== $tenantId) {
                throw new AuthorizationException(__('tenancy.cross_tenant_write'));
            }
        });
    }

    /**
     * Get the gym that owns this record.
     */
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    /**
     * Bypass the tenant global scope explicitly (reserved for authorized platform operations).
     */
    public function scopeWithoutGymScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('gym');
    }

    /**
     * Verify that a referenced related record belongs to the currently active gym tenant.
     *
     * @throws AuthorizationException
     */
    public static function assertOwnedByCurrentGym(?Model $related): void
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            throw new AuthorizationException(__('tenancy.missing_context'));
        }

        if ($related === null || (int) $related->getAttribute('gym_id') !== $tenantId) {
            throw new AuthorizationException(__('tenancy.cross_tenant_reference'));
        }
    }

    /**
     * Build a validation rule ensuring a referenced ID belongs to the active gym tenant.
     */
    public static function existsInCurrentGymRule(string $table, string $column = 'id'): Exists
    {
        $tenantId = app(TenantContext::class)->id();

        return Rule::exists($table, $column)->where('gym_id', $tenantId ?? -1);
    }
}
