<?php

namespace App\Http\Controllers\Web\Onboarding;

use App\DTOs\Onboarding\AcceptOwnerInvitationData;
use App\Enums\Billing\SubscriptionTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Onboarding\AcceptOwnerInvitationRequest;
use App\Models\User;
use App\Services\Onboarding\GymOnboardingService;
use App\Settings\BusinessSettings;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class OwnerInvitationAcceptanceController extends Controller
{
    public function __construct(
        protected GymOnboardingService $onboardingService,
        protected BusinessSettings $businessSettings,
    ) {}

    /**
     * Render the invitation acceptance form or replay the accepting owner's existing gym.
     */
    public function show(Request $request, string $token): Response|RedirectResponse
    {
        /** @var User|null $actingUser */
        $actingUser = $request->user('web');
        $inspection = $this->onboardingService->inspectForDisplay($token, $actingUser);

        if ($inspection->replayed && $inspection->gym !== null) {
            return redirect()
                ->route('owner.gyms.show', $inspection->gym)
                ->with('status', __('onboarding.invitation_already_completed'));
        }

        $tierEntitlements = [];

        foreach (SubscriptionTier::cases() as $tier) {
            $tierEntitlements[$tier->value] = $this->businessSettings->entitlementsFor($tier);
        }

        return response()->view('onboarding.accept', [
            'invitation' => $inspection->invitation,
            'token' => $token,
            'tiers' => SubscriptionTier::cases(),
            'tierEntitlements' => $tierEntitlements,
            'timezones' => DateTimeZone::listIdentifiers(),
            'trialDurationHours' => $this->businessSettings->gym_trial_duration_hours,
        ]);
    }

    /**
     * Accept a valid single-use owner invitation or replay an already-completed onboarding for the accepting owner.
     */
    public function store(Request $request, string $token): RedirectResponse
    {
        /** @var User|null $actingUser */
        $actingUser = $request->user('web');
        $replayedGymId = $this->onboardingService->findAcceptingOwnerReplayGymId($token, $actingUser);

        if ($replayedGymId !== null) {
            return redirect()
                ->route('owner.gyms.show', $replayedGymId)
                ->with('status', __('onboarding.invitation_already_completed'));
        }

        /** @var AcceptOwnerInvitationRequest $validatedRequest */
        $validatedRequest = app(AcceptOwnerInvitationRequest::class);
        $data = AcceptOwnerInvitationData::fromArray($validatedRequest->validated());

        $result = $this->onboardingService->accept($token, $data, $actingUser);

        if (! $result->replayed) {
            Auth::guard('web')->login($result->owner);
            $request->session()->regenerate();
        }

        $statusKey = $result->replayed
            ? 'onboarding.invitation_already_completed'
            : 'onboarding.onboarding_completed';

        return redirect()
            ->route('owner.gyms.show', $result->gym)
            ->with('status', __($statusKey));
    }
}
