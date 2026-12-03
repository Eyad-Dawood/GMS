@extends('layouts.portal')

@section('title', $gym->name . ' - ' . config('app.name', 'GMS'))

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4 pb-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ $gym->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                Gym Workspace · Slug: <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">{{ $gym->slug }}</code> · Timezone: {{ $gym->timezone }}
            </p>
        </div>

        <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
            {{ __('billing.active_trial') }}
        </span>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">Trial Window ({{ $gym->trialDurationHours() }} Hours)</h2>
            <dl class="mt-4 flex flex-col gap-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Started (Gym Local)</dt>
                    <dd class="font-medium text-slate-900">{{ $gym->trialStartsAtLocal()->format('Y-m-d H:i:s T') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Ends (Gym Local)</dt>
                    <dd class="font-medium text-slate-900">{{ $gym->trialEndsAtLocal()->format('Y-m-d H:i:s T') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Ends (UTC)</dt>
                    <dd class="text-slate-700">{{ $gym->trialEndsAtUtc()->format('Y-m-d H:i:s') }} UTC</dd>
                </div>
            </dl>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">Subscription Tier & Entitlements</h2>
            <dl class="mt-4 flex flex-col gap-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Selected Tier</dt>
                    <dd class="font-medium text-slate-900">{{ $tier->label() }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Active Members Limit</dt>
                    <dd class="font-medium text-slate-900">{{ $entitlements['max_active_members'] ?? __('billing.unlimited') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Trainers Limit</dt>
                    <dd class="font-medium text-slate-900">{{ $entitlements['max_trainers'] ?? __('billing.unlimited') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Locations Limit</dt>
                    <dd class="font-medium text-slate-900">{{ $entitlements['max_locations'] ?? __('billing.multi_branch') }}</dd>
                </div>
            </dl>
        </section>
    </div>
@endsection
