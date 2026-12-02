<?php

namespace App\Http\Controllers\Web\Onboarding;

use App\Enums\Billing\SubscriptionTier;
use App\Enums\Http\HttpStatus;
use App\Exceptions\BusinessException;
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
     * Render the invitation acceptance form, replay the owner's existing gym, or show a safe refusal.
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

        if ($inspection['outcome'] === 'invalid') {
            /** @var HttpStatus $status */
            $status = $inspection['http_status'] ?? HttpStatus::GONE;

            return response()->view('onboarding.invitation-invalid', [
                'message' => $inspection['message'] ?? __('onboarding.invitation_unavailable'),
            ], $status->value);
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
    public function store(Request $request, string $token): Response|RedirectResponse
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

        try {
            $result = $this->onboardingService->accept($token, $validated, $actingUser);
        } catch (BusinessException $e) {
            return response()->view('onboarding.invitation-invalid', [
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }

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
