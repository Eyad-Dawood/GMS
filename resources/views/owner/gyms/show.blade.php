@extends('layouts.portal')

@section('title', $gym->name . ' - ' . config('app.name', 'GMS'))

@section('content')
    @php
        $badgeClasses = match ($snapshot->status) {
            \App\Enums\Billing\SubscriptionStatus::ACTIVE => 'bg-emerald-50 text-emerald-700',
            \App\Enums\Billing\SubscriptionStatus::TRIALING => 'bg-sky-50 text-sky-700',
            \App\Enums\Billing\SubscriptionStatus::GRACE => 'bg-amber-50 text-amber-800',
            \App\Enums\Billing\SubscriptionStatus::RESTRICTED => 'bg-red-50 text-red-700',
        };
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4 pb-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ $gym->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                Gym Workspace · Slug: <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">{{ $gym->slug }}</code> · Timezone: {{ $gym->timezone }}
            </p>
        </div>

        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $badgeClasses }}">
            {{ $snapshot->status->label() }}
        </span>
    </div>

    @if ($snapshot->status === \App\Enums\Billing\SubscriptionStatus::GRACE)
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
            <p class="font-semibold">{{ __('billing.owner_grace_banner_title') }}</p>
            <p class="mt-1">{{ __('billing.owner_instructions.grace') }}</p>
            @if ($snapshot->graceEndsAtUtc)
                <p class="mt-2 text-xs font-medium">
                    Grace Deadline: {{ $gym->formatLocalDeadline($snapshot->graceEndsAtUtc)?->format('Y-m-d H:i:s T') }}
                    ({{ $snapshot->graceEndsAtUtc->format('Y-m-d H:i:s') }} UTC)
                </p>
            @endif
        </div>
    @elseif ($snapshot->status === \App\Enums\Billing\SubscriptionStatus::RESTRICTED)
        <div class="mb-6 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-950">
            <p class="font-semibold">{{ __('billing.owner_restricted_banner_title') }}</p>
            <p class="mt-1">{{ __('billing.owner_instructions.restricted') }}</p>
            @if ($snapshot->activationBlockedByQuota && $snapshot->blockingMessages !== [])
                <p class="mt-2 font-medium">{{ __('billing.owner_quota_blocked_notice') }}</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($snapshot->blockingMessages as $blockingMessage)
                        <li>{{ $blockingMessage }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="grid gap-6 md:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">
                @if ($snapshot->status === \App\Enums\Billing\SubscriptionStatus::TRIALING)
                    Trial Window ({{ $gym->trialDurationHours() }} Hours)
                @else
                    Subscription Timeline
                @endif
            </h2>
            <dl class="mt-4 flex flex-col gap-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Current State</dt>
                    <dd class="font-medium text-slate-900">{{ $snapshot->status->label() }}</dd>
                </div>

                @if ($snapshot->status === \App\Enums\Billing\SubscriptionStatus::TRIALING)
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
                @endif

                @if ($snapshot->currentPeriodEndsAtUtc && $snapshot->status !== \App\Enums\Billing\SubscriptionStatus::TRIALING)
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Term Ends (Gym Local)</dt>
                        <dd class="font-medium text-slate-900">{{ $gym->formatLocalDeadline($snapshot->currentPeriodEndsAtUtc)?->format('Y-m-d H:i:s T') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Term Ends (UTC)</dt>
                        <dd class="text-slate-700">{{ $snapshot->currentPeriodEndsAtUtc->format('Y-m-d H:i:s') }} UTC</dd>
                    </div>
                @endif

                @if ($snapshot->graceEndsAtUtc)
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Grace Ends (Gym Local)</dt>
                        <dd class="font-medium text-slate-900">{{ $gym->formatLocalDeadline($snapshot->graceEndsAtUtc)?->format('Y-m-d H:i:s T') }}</dd>
                    </div>
                @endif

                @if ($snapshot->restrictedSinceUtc)
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Restricted Since (Gym Local)</dt>
                        <dd class="font-medium text-red-700">{{ $gym->formatLocalDeadline($snapshot->restrictedSinceUtc)?->format('Y-m-d H:i:s T') }}</dd>
                    </div>
                @endif
            </dl>

            <p class="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                {{ __('billing.owner_instructions.'.$snapshot->status->value) }}
            </p>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">Subscription Tier & Entitlements</h2>
            <dl class="mt-4 flex flex-col gap-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Effective Tier</dt>
                    <dd class="font-medium text-slate-900">{{ $tier->label() }}</dd>
                </div>
                @if ($snapshot->scheduledTier !== null)
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Scheduled Next Renewal Tier</dt>
                        <dd class="font-medium text-indigo-700">{{ $snapshot->scheduledTier->label() }}</dd>
                    </div>
                @endif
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
