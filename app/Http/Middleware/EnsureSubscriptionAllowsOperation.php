<?php

namespace App\Http\Middleware;

use App\Enums\Billing\SubscriptionOperation;
use App\Services\Billing\SubscriptionAccessPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionAllowsOperation
{
    public function __construct(protected SubscriptionAccessPolicy $subscriptionAccessPolicy) {}

    /**
     * Enforce the centralized Subscription Access Policy for the active gym tenant after auth and tenant binding.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $operation): Response
    {
        $this->subscriptionAccessPolicy->assertCurrentTenantAllows(
            SubscriptionOperation::from($operation)
        );

        return $next($request);
    }
}
