<?php

namespace App\Http\Controllers\Web\Platform;

use App\DTOs\Billing\ConfirmManualPaymentData;
use App\DTOs\Billing\CorrectManualPaymentData;
use App\DTOs\Billing\RecordPaymentFailureData;
use App\DTOs\Billing\RevisePeriodAgreementData;
use App\Enums\Billing\SubscriptionTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Platform\ConfirmManualPaymentRequest;
use App\Http\Requests\Web\Platform\CorrectManualPaymentRequest;
use App\Http\Requests\Web\Platform\RecordPaymentFailureRequest;
use App\Http\Requests\Web\Platform\RevisePeriodAgreementRequest;
use App\Http\Requests\Web\Platform\ScheduleTierChangeRequest;
use App\Http\Requests\Web\Platform\UpdateEnterprisePriceRequest;
use App\Http\Requests\Web\Platform\UpdateTrialTierRequest;
use App\Models\BillingAccount;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Services\Billing\SubscriptionAgreementService;
use App\Services\Billing\SubscriptionPaymentCorrectionService;
use App\Services\Billing\SubscriptionPaymentService;
use App\Services\Billing\SubscriptionQuotaService;
use App\Services\Billing\SubscriptionSnapshotResolver;
use App\Settings\BusinessSettings;
use App\Support\BillingMoney;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingAccountController extends Controller
{
    public function __construct(
        protected SubscriptionAgreementService $agreementService,
        protected SubscriptionPaymentService $paymentService,
        protected SubscriptionPaymentCorrectionService $correctionService,
        protected SubscriptionSnapshotResolver $snapshotResolver,
        protected SubscriptionQuotaService $quotaService,
        protected BusinessSettings $businessSettings,
    ) {}

    /**
     * Display the SuperAdmin subscription console and full collection history for a billing account.
     */
    public function show(BillingAccount $billingAccount): View
    {
        $billingAccount->load([
            'billingContact',
            'scheduledTierRequestedBy',
            'gyms.owner',
            'subscriptionPeriods' => fn ($query) => $query->orderByDesc('sequence_number')->orderByDesc('id'),
            'subscriptionPayments' => fn ($query) => $query->with(['confirmedBy', 'correction.correctedBy', 'subscriptionPeriod'])->latest('id'),
            'subscriptionPaymentFailures' => fn ($query) => $query->with(['recordedBy', 'subscriptionPeriod'])->latest('id'),
            'subscriptionPaymentCorrections' => fn ($query) => $query->with(['correctedBy', 'payment'])->latest('id'),
            'subscriptionEvents' => fn ($query) => $query->with('actor')->latest('id'),
            'subscriptionNoticeDeliveries' => fn ($query) => $query->with('recipient')->latest('id'),
        ]);

        $snapshot = $this->snapshotResolver->resolve($billingAccount);

        $tierEvaluations = [];

        foreach (SubscriptionTier::cases() as $tier) {
            $tierEvaluations[$tier->value] = $this->quotaService->evaluate($billingAccount, $tier);
        }

        return view('platform.billing.show', [
            'billingAccount' => $billingAccount,
            'snapshot' => $snapshot,
            'tierEvaluations' => $tierEvaluations,
            'tiers' => SubscriptionTier::cases(),
            'businessSettings' => $this->businessSettings,
        ]);
    }

    /**
     * Update the individually negotiated monthly Enterprise price for future uncommitted periods.
     */
    public function updateEnterprisePrice(
        UpdateEnterprisePriceRequest $request,
        BillingAccount $billingAccount,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $pricePiasters = BillingMoney::egpToPiasters((string) $request->validated('negotiated_enterprise_price_egp'));

        $this->agreementService->updateEnterprisePrice($superAdmin, $billingAccount, $pricePiasters);

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', __('billing.enterprise_price_updated'));
    }

    /**
     * Change the tier of an unpaid trial without changing trial deadlines.
     */
    public function updateTrialTier(
        UpdateTrialTierRequest $request,
        BillingAccount $billingAccount,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $tier = SubscriptionTier::from((string) $request->validated('tier'));

        $this->agreementService->changeTrialTier($superAdmin, $billingAccount, $tier);

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', __('billing.trial_tier_updated'));
    }

    /**
     * Schedule a tier change for the next renewal settlement.
     */
    public function scheduleTierChange(
        ScheduleTierChangeRequest $request,
        BillingAccount $billingAccount,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $tier = SubscriptionTier::from((string) $request->validated('tier'));

        $this->agreementService->scheduleTierChange($superAdmin, $billingAccount, $tier);

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', __('billing.tier_change_scheduled'));
    }

    /**
     * Cancel a pending scheduled renewal tier change.
     */
    public function cancelScheduledTierChange(Request $request, BillingAccount $billingAccount): RedirectResponse
    {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');

        $this->agreementService->cancelScheduledTierChange($superAdmin, $billingAccount);

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', __('billing.tier_change_cancelled'));
    }

    /**
     * Confirm an externally verified full-amount manual EGP payment.
     */
    public function confirmPayment(
        ConfirmManualPaymentRequest $request,
        BillingAccount $billingAccount,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $result = $this->paymentService->confirmManualPayment(
            $superAdmin,
            $billingAccount,
            ConfirmManualPaymentData::fromArray($request->validated()),
        );

        $message = $result->replayed
            ? __('billing.payment_replayed')
            : __('billing.payment_confirmed');

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', $message);
    }

    /**
     * Record an externally reported billing failure without extending grace.
     */
    public function recordPaymentFailure(
        RecordPaymentFailureRequest $request,
        BillingAccount $billingAccount,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $failure = $this->paymentService->recordPaymentFailure(
            $superAdmin,
            $billingAccount,
            RecordPaymentFailureData::fromArray($request->validated()),
        );

        $message = $failure->ignored_as_stale
            ? __('billing.failure_recorded_stale')
            : __('billing.failure_recorded');

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', $message);
    }

    /**
     * Correct a previously confirmed manual payment while preserving the original evidence.
     */
    public function correctPayment(
        CorrectManualPaymentRequest $request,
        BillingAccount $billingAccount,
        SubscriptionPayment $payment,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $result = $this->correctionService->correctPayment(
            $superAdmin,
            $billingAccount,
            $payment,
            CorrectManualPaymentData::fromArray($request->validated()),
        );

        $message = $result->replayed
            ? __('billing.correction_replayed')
            : __('billing.payment_corrected');

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', $message);
    }

    /**
     * Revise a prepaid trial agreement with matching payment evidence or resolve an unpaid due period.
     */
    public function revisePeriod(
        RevisePeriodAgreementRequest $request,
        BillingAccount $billingAccount,
        SubscriptionPeriod $period,
    ): RedirectResponse {
        /** @var User $superAdmin */
        $superAdmin = $request->user('web');
        $this->agreementService->revisePeriodAgreement(
            $superAdmin,
            $billingAccount,
            $period,
            RevisePeriodAgreementData::fromArray($request->validated()),
        );

        return redirect()
            ->route('platform.billing-accounts.show', $billingAccount)
            ->with('status', __('billing.period_agreement_revised'));
    }
}
