<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Platform\ListGymsRequest;
use App\Models\Gym;
use App\Services\Billing\SubscriptionLifecycleService;
use Illuminate\View\View;

class GymController extends Controller
{
    public function __construct(protected SubscriptionLifecycleService $lifecycleService) {}

    /**
     * Display the platform gym directory (SaaS metadata only; never private gym operations).
     */
    public function index(ListGymsRequest $request): View
    {
        $search = $request->validated('q');

        $gyms = Gym::query()
            ->with(['billingAccount.subscriptionPeriods', 'owner'])
            ->search($search)
            ->latest('id')
            ->paginate()
            ->withQueryString();

        $snapshots = [];

        foreach ($gyms as $gym) {
            $account = $gym->billingAccount;

            if (! isset($snapshots[$account->id])) {
                $snapshots[$account->id] = $this->lifecycleService->snapshot($account);
            }
        }

        return view('platform.gyms.index', [
            'gyms' => $gyms,
            'snapshots' => $snapshots,
            'search' => $search,
        ]);
    }
}
