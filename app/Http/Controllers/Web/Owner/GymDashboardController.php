<?php

namespace App\Http\Controllers\Web\Owner;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Services\Billing\SubscriptionLifecycleService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GymDashboardController extends Controller
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected SubscriptionLifecycleService $lifecycleService,
    ) {}

    /**
     * Redirect the authenticated gym owner to their assigned gym workspace.
     */
    public function redirectToGym(): RedirectResponse
    {
        return redirect()->route('owner.gyms.show', $this->tenantContext->id());
    }

    /**
     * Display the owner's isolated gym workspace, subscription status, local deadlines, and resolution instructions.
     */
    public function show(Request $request, Gym $gym): View
    {
        $this->tenantContext->assertUserCanAccessGym($request->user('web'), $gym);

        $gym->load('billingAccount.subscriptionPeriods');
        $snapshot = $this->lifecycleService->snapshot($gym->billingAccount);

        return view('owner.gyms.show', [
            'gym' => $gym,
            'billingAccount' => $gym->billingAccount,
            'snapshot' => $snapshot,
            'tier' => $snapshot->effectiveTier,
            'entitlements' => $snapshot->entitlements,
        ]);
    }
}
