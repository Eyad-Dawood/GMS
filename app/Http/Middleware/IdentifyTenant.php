<?php

namespace App\Http\Middleware;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    public function __construct(protected TenantContext $tenantContext) {}

    /**
     * Resolve and bind the authenticated user's gym tenant context for the request lifecycle.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $gymId = $user?->gym_id;

        if (! $user || $gymId === null || ! Gym::query()->whereKey($gymId)->exists()) {
            $this->tenantContext->clear();

            if ($request->is('api/*') || $request->expectsJson()) {
                throw new BusinessException(__('tenancy.missing_context'), HttpStatus::FORBIDDEN);
            }

            abort(HttpStatus::FORBIDDEN->value, __('tenancy.missing_context'));
        }

        $this->tenantContext->set((int) $gymId);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
