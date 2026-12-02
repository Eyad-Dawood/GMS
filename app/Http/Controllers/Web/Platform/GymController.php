<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Platform\ListGymsRequest;
use App\Models\Gym;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class GymController extends Controller
{
    /**
     * Display the platform gym directory (SaaS metadata only; never private gym operations).
     */
    public function index(ListGymsRequest $request): View
    {
        $search = trim((string) ($request->validated('q') ?? ''));

        $gyms = Gym::query()
            ->with(['billingAccount', 'owner'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $nested) use ($like): void {
                    $nested->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhereHas('owner', function (Builder $ownerQuery) use ($like): void {
                            $ownerQuery->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        });
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('platform.gyms.index', [
            'gyms' => $gyms,
            'search' => $search,
        ]);
    }
}
