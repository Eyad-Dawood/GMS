<?php

namespace App\Http\Controllers\Web\Owner;

use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GymDashboardController extends Controller
{
    public function __construct(protected TenantContext $tenantContext) {}

    /**
     * Redirect the authenticated gym owner to their assigned gym workspace.
     */
    public function redirectToGym(): RedirectResponse
    {
        return redirect()->route('owner.gyms.show', $this->tenantContext->id());
    }

    /**
     * Display the owner's isolated gym workspace and 14-day trial summary.
     */
    public function show(Request $request, Gym $gym): View
    {
        $activeTenantId = $this->tenantContext->id();

        if (
            $activeTenantId === null
            || (int) $gym->id !== $activeTenantId
            || (int) $request->user('web')?->gym_id !== (int) $gym->id
        ) {
            throw new BusinessException(__('auth.unauthorized_access'), HttpStatus::FORBIDDEN);
        }

        $gym->load('billingAccount');

        return view('owner.gyms.show', [
            'gym' => $gym,
            'billingAccount' => $gym->billingAccount,
            'tier' => $gym->subscriptionTier(),
            'entitlements' => $gym->entitlements(),
        ]);
    }
}
