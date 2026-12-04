<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Platform\UpdateBillingSettingsRequest;
use App\Settings\BusinessSettings;
use App\Support\BillingMoney;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BillingSettingsController extends Controller
{
    public function __construct(protected BusinessSettings $businessSettings) {}

    /**
     * Display the runtime billing settings editor for Starter/Growth defaults and grace duration.
     */
    public function edit(): View
    {
        return view('platform.billing.settings', [
            'businessSettings' => $this->businessSettings,
            'starterPriceEgp' => BillingMoney::formatInputPiasters($this->businessSettings->starter_monthly_price_piasters),
            'growthPriceEgp' => BillingMoney::formatInputPiasters($this->businessSettings->growth_monthly_price_piasters),
        ]);
    }

    /**
     * Update runtime billing defaults for future uncommitted subscription periods.
     */
    public function update(UpdateBillingSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->businessSettings->starter_monthly_price_piasters = BillingMoney::egpToPiasters((string) $validated['starter_monthly_price_egp']);
        $this->businessSettings->growth_monthly_price_piasters = BillingMoney::egpToPiasters((string) $validated['growth_monthly_price_egp']);
        $this->businessSettings->subscription_grace_duration_hours = (int) $validated['subscription_grace_duration_hours'];
        $this->businessSettings->save();

        return redirect()
            ->route('platform.billing-settings.edit')
            ->with('status', __('billing.settings_updated'));
    }
}
