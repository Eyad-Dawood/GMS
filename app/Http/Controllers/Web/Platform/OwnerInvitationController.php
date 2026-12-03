<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Platform\StoreOwnerInvitationRequest;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Services\Onboarding\OwnerInvitationService;
use App\Settings\BusinessSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OwnerInvitationController extends Controller
{
    public function __construct(
        protected OwnerInvitationService $invitationService,
        protected BusinessSettings $businessSettings,
    ) {}

    /**
     * Display owner onboarding invitations and the invite issuance form.
     */
    public function index(): View
    {
        $invitations = OwnerInvitation::query()
            ->with(['invitedBy', 'gym.billingAccount'])
            ->latest('id')
            ->paginate();

        return view('platform.invitations.index', [
            'invitations' => $invitations,
            'expiryHours' => $this->businessSettings->owner_invitation_expiry_hours,
        ]);
    }

    /**
     * Issue a single-use owner invitation email.
     */
    public function store(StoreOwnerInvitationRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var User $superAdmin */
        $superAdmin = $request->user('web');

        $invitation = $this->invitationService->issue(
            superAdmin: $superAdmin,
            email: $validated['email'],
            gymName: $validated['gym_name'],
        );

        return redirect()
            ->route('platform.invitations.index')
            ->with('status', __('onboarding.invitation_sent', ['email' => $invitation->email]));
    }

    /**
     * Reissue an existing pending or expired invitation, superseding previous links.
     */
    public function reissue(Request $request, OwnerInvitation $invitation): RedirectResponse
    {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');

        $fresh = $this->invitationService->reissue($superAdmin, $invitation);

        return redirect()
            ->route('platform.invitations.index')
            ->with('status', __('onboarding.invitation_reissued', ['email' => $fresh->email]));
    }
}
