@extends('layouts.portal')

@section('title', 'Platform Gyms - ' . config('app.name', 'GMS'))

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Platform Gym Directory</h1>
            <p class="mt-1 text-sm text-slate-600">
                SaaS tenant metadata, subscription status, and billing links. Private gym operations remain isolated.
            </p>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('platform.billing-settings.edit') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Billing Settings
            </a>
            <a href="{{ route('platform.invitations.index') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                Invite Gym Owner
            </a>
        </div>
    </div>

    <form method="GET" action="{{ route('platform.gyms.index') }}" class="mb-6 flex gap-3">
        <input
            type="search"
            name="q"
            value="{{ $search }}"
            placeholder="Search by gym name, slug, owner name, or owner email"
            class="w-full max-w-md rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
        >
        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            Search
        </button>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                <tr>
                    <th class="px-4 py-3">Gym</th>
                    <th class="px-4 py-3">Owner</th>
                    <th class="px-4 py-3">Tier</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Timezone</th>
                    <th class="px-4 py-3">Key Deadline (Local / UTC)</th>
                    <th class="px-4 py-3 text-right">Billing</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse ($gyms as $gym)
                    @php
                        $snapshot = $snapshots[$gym->billing_account_id];
                        $deadlineUtc = $snapshot->primaryDeadlineUtc();
                        $deadlineLocal = $gym->formatLocalDeadline($deadlineUtc);
                        $badgeClasses = match ($snapshot->status) {
                            \App\Enums\Billing\SubscriptionStatus::ACTIVE => 'bg-emerald-50 text-emerald-700',
                            \App\Enums\Billing\SubscriptionStatus::TRIALING => 'bg-sky-50 text-sky-700',
                            \App\Enums\Billing\SubscriptionStatus::GRACE => 'bg-amber-50 text-amber-800',
                            \App\Enums\Billing\SubscriptionStatus::RESTRICTED => 'bg-red-50 text-red-700',
                        };
                    @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-900">{{ $gym->name }}</div>
                            <div class="text-xs text-slate-500">#{{ $gym->id }} · {{ $gym->slug }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if ($gym->owner)
                                <div class="text-slate-900">{{ $gym->owner->name }}</div>
                                <div class="text-xs text-slate-500">{{ $gym->owner->email }}</div>
                            @else
                                <span class="text-slate-400">Unassigned</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">
                                {{ $snapshot->effectiveTier->label() }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badgeClasses }}">
                                {{ $snapshot->status->label() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $gym->timezone }}</td>
                        <td class="px-4 py-3">
                            @if ($deadlineUtc && $deadlineLocal)
                                <div class="text-slate-900">{{ $deadlineLocal->format('Y-m-d H:i:s T') }}</div>
                                <div class="text-xs text-slate-500">{{ $deadlineUtc->format('Y-m-d H:i:s') }} UTC</div>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('platform.billing-accounts.show', $gym->billing_account_id) }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                                Manage Billing
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                            No gyms provisioned yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $gyms->links() }}
    </div>
@endsection
