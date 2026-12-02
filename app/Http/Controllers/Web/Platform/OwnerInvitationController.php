<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Platform\StoreOwnerInvitationRequest;
use App\Models\OwnerInvitation;
use App\Models\User;
use App\Services\Onboarding\OwnerInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OwnerInvitationController extends Controller
{
    public function __construct(protected OwnerInvitationService $invitationService) {}

    /**
     * Display owner onboarding invitations and the invite issuance form.
     */
    public function index(): View
    {
        $invitations = OwnerInvitation::query()
            ->with(['invitedBy', 'gym.billingAccount'])
            ->latest('id')
            ->paginate(15);

        return view('platform.invitations.index', [
            'invitations' => $invitations,
        ]);
    }

    /**
     * Issue a single-use 48-hour owner invitation email.
     */
    public function store(StoreOwnerInvitationRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var User $superAdmin */
        $superAdmin = $request->user('web');

        try {
            $invitation = $this->invitationService->issue(
                superAdmin: $superAdmin,
                email: $validated['email'],
                gymName: $validated['gym_name'],
            );
        } catch (BusinessException $e) {
            return back()
                ->withErrors(['email' => $e->getMessage()])
                ->withInput();
        }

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

        try {
            $fresh = $this->invitationService->reissue($superAdmin, $invitation);
        } catch (BusinessException $e) {
            return back()->withErrors(['invitation' => $e->getMessage()]);
        }

        return redirect()
            ->route('platform.invitations.index')
            ->with('status', __('onboarding.invitation_reissued', ['email' => $fresh->email]));
    }
}
