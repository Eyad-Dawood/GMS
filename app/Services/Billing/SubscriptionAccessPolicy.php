<?php

namespace App\Services\Billing;

use App\DTOs\Billing\SubscriptionSnapshot;
use App\Enums\Billing\SubscriptionOperation;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Models\BillingAccount;
use App\Models\Gym;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

class SubscriptionAccessPolicy
{
    public function __construct(
        protected SubscriptionLifecycleService $lifecycleService,
        protected TenantContext $tenantContext,
    ) {}

    /**
     * Evaluate the live subscription snapshot for a gym or billing account at the given UTC instant.
     */
    public function evaluate(BillingAccount|Gym $subject, ?CarbonImmutable $at = null): SubscriptionSnapshot
    {
        $account = $subject instanceof Gym
            ? $subject->billingAccount()->with('subscriptionPeriods')->firstOrFail()
            : $subject;

        return $this->lifecycleService->snapshot($account, $at);
    }

    /**
     * Determine whether the given operation is permitted under the subject's live subscription state.
     */
    public function allows(
        BillingAccount|Gym $subject,
        SubscriptionOperation $operation,
        ?CarbonImmutable $at = null,
    ): bool {
        $snapshot = $this->evaluate($subject, $at);

        if (! $snapshot->isRestricted()) {
            return true;
        }

        return $operation->allowedWhenRestricted();
    }

    /**
     * Assert that the given operation is permitted, throwing a localized BusinessException when restricted.
     *
     * @throws BusinessException
     */
    public function assertAllows(
        BillingAccount|Gym $subject,
        SubscriptionOperation $operation,
        ?CarbonImmutable $at = null,
    ): void {
        if (! $this->allows($subject, $operation, $at)) {
            throw new BusinessException(__('billing.subscription_restricted'), HttpStatus::FORBIDDEN);
        }
    }

    /**
     * Assert that the currently bound tenant gym permits the requested operation.
     *
     * @throws BusinessException
     */
    public function assertCurrentTenantAllows(
        SubscriptionOperation $operation,
        ?CarbonImmutable $at = null,
    ): void {
        $gymId = $this->tenantContext->id();

        if ($gymId === null) {
            throw new BusinessException(__('tenancy.missing_context'), HttpStatus::FORBIDDEN);
        }

        /** @var Gym|null $gym */
        $gym = Gym::query()->with('billingAccount.subscriptionPeriods')->find($gymId);

        if ($gym === null) {
            throw new BusinessException(__('tenancy.missing_context'), HttpStatus::FORBIDDEN);
        }

        $this->assertAllows($gym, $operation, $at);
    }
}
