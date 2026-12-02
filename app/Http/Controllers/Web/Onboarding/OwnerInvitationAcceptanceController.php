<?php

namespace App\Http\Controllers\Web\Onboarding;

use App\Enums\Billing\SubscriptionTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Onboarding\AcceptOwnerInvitationRequest;
use App\Models\User;
use App\Services\Onboarding\GymOnboardingService;
use App\Services\Onboarding\OwnerInvitationService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class OwnerInvitationAcceptanceController extends Controller
{
    public function __construct(
        protected GymOnboardingService $onboardingService,
        protected OwnerInvitationService $invitationService,
    ) {}

    /**
     * Render the invitation acceptance form or replay the accepting owner's existing gym.
     */
    public function show(Request $request, string $token): Response|RedirectResponse
    {
        /** @var User|null $actingUser */
        $actingUser = $request->user('web');
        $inspection = $this->onboardingService->inspectForDisplay($token, $actingUser);

        if ($inspection['outcome'] === 'replay') {
            return redirect()
                ->route('owner.gyms.show', $inspection['gym'])
                ->with('status', __('onboarding.invitation_already_completed'));
        }

        return response()->view('onboarding.accept', [
            'invitation' => $inspection['invitation'],
            'token' => $token,
            'tiers' => SubscriptionTier::cases(),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    /**
     * Accept a valid single-use owner invitation or replay an already-completed onboarding for the accepting owner.
     */
    public function store(Request $request, string $token): RedirectResponse
    {
        /** @var User|null $actingUser */
        $actingUser = $request->user('web');
        $existingInvitation = $this->invitationService->findByPlainToken($token);

        if (
            $existingInvitation !== null
            && $this->onboardingService->isAcceptingOwnerReplay($existingInvitation, $actingUser)
        ) {
            return redirect()
                ->route('owner.gyms.show', $existingInvitation->gym_id)
                ->with('status', __('onboarding.invitation_already_completed'));
        }

        /** @var AcceptOwnerInvitationRequest $validatedRequest */
        $validatedRequest = app(AcceptOwnerInvitationRequest::class);
        $validated = $validatedRequest->validated();

        $result = $this->onboardingService->accept($token, $validated, $actingUser);

        if (! $result['replayed']) {
            Auth::guard('web')->login($result['owner']);
            $request->session()->regenerate();
        }

        $statusKey = $result['replayed']
            ? 'onboarding.invitation_already_completed'
            : 'onboarding.onboarding_completed';

        return redirect()
            ->route('owner.gyms.show', $result['gym'])
            ->with('status', __($statusKey));
    }
}
