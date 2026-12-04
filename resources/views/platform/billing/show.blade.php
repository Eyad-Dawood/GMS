@extends('layouts.portal')

@section('title', 'Billing Account #' . $billingAccount->id . ' - ' . config('app.name', 'GMS'))

@section('content')
    @php
        $statusClasses = match ($snapshot->status) {
            \App\Enums\Billing\SubscriptionStatus::ACTIVE => 'bg-emerald-50 text-emerald-700',
            \App\Enums\Billing\SubscriptionStatus::TRIALING => 'bg-sky-50 text-sky-700',
            \App\Enums\Billing\SubscriptionStatus::GRACE => 'bg-amber-50 text-amber-800',
            \App\Enums\Billing\SubscriptionStatus::RESTRICTED => 'bg-red-50 text-red-700',
        };
    @endphp

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-semibold text-slate-900">
                    Billing Account #{{ $billingAccount->id }} · {{ $billingAccount->name }}
                </h1>
                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $statusClasses }}">
                    {{ $snapshot->status->label() }}
                </span>
            </div>
            <p class="mt-1 text-sm text-slate-600">
                Effective Tier: <strong>{{ $snapshot->effectiveTier->label() }}</strong>
                @if ($billingAccount->billingContact)
                    · Billing Contact: <strong>{{ $billingAccount->billingContact->name }}</strong> ({{ $billingAccount->billingContact->email }})
                @endif
            </p>
        </div>

        <a href="{{ route('platform.gyms.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            Back to Gyms
        </a>
    </div>

    @if ($snapshot->activationBlockedByQuota)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
            <p class="font-semibold">{{ __('billing.owner_quota_blocked_notice') }}</p>
            <ul class="mt-2 list-disc pl-5">
                @foreach ($snapshot->blockingMessages as $msg)
                    <li>{{ $msg }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-8 grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-700">Subscription Snapshot (UTC)</h2>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Trial Window</dt>
                    <dd class="text-right text-slate-900">{{ $snapshot->trialEndsAtUtc->format('Y-m-d H:i:s') }} UTC</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">UTC Anchor</dt>
                    <dd class="text-right text-slate-900">
                        {{ $billingAccount->billing_anchor_day ? 'Day '.$billingAccount->billing_anchor_day.' @ '.$billingAccount->billing_anchor_time.' UTC' : 'Not anchored yet' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Current Period End</dt>
                    <dd class="text-right text-slate-900">
                        {{ $snapshot->currentPeriodEndsAtUtc ? $snapshot->currentPeriodEndsAtUtc->format('Y-m-d H:i:s').' UTC' : '—' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Grace Deadline</dt>
                    <dd class="text-right text-slate-900">
                        {{ $snapshot->graceEndsAtUtc ? $snapshot->graceEndsAtUtc->format('Y-m-d H:i:s').' UTC' : '—' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Scheduled Tier</dt>
                    <dd class="text-right text-slate-900">
                        {{ $snapshot->scheduledTier ? $snapshot->scheduledTier->label() : 'None' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-slate-500">Enterprise Price</dt>
                    <dd class="text-right text-slate-900">
                        {{ $billingAccount->negotiated_enterprise_price_piasters !== null ? \App\Support\BillingMoney::formatPiasters($billingAccount->negotiated_enterprise_price_piasters) : 'Not negotiated' }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-700">Assigned Gyms & Usage</h2>
            @php $currentEval = $tierEvaluations[$snapshot->effectiveTier->value]; @endphp
            <p class="mt-2 text-xs text-slate-600">
                Locations: <strong>{{ $currentEval->locationCount }}</strong> / {{ $currentEval->maxLocations ?? __('billing.multi_branch') }}
                · Trainers: <strong>{{ $currentEval->trainerCount }}</strong> / {{ $currentEval->maxTrainers ?? __('billing.unlimited') }}
                · Members: <strong>{{ $currentEval->activeMemberCount }}</strong> / {{ $currentEval->maxActiveMembers ?? __('billing.unlimited') }}
            </p>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @foreach ($billingAccount->gyms as $gym)
                    <li class="py-2">
                        <div class="font-medium text-slate-900">{{ $gym->name }} <span class="text-xs text-slate-500">({{ $gym->timezone }})</span></div>
                        <div class="text-xs text-slate-500">
                            #{{ $gym->id }} · {{ $gym->slug }}
                            @if ($gym->owner)
                                · Owner: {{ $gym->owner->email }}
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-700">Pricing & Tier Controls</h2>

            <form method="POST" action="{{ route('platform.billing-accounts.enterprise-price', $billingAccount) }}" class="space-y-2 border-b border-slate-100 pb-4">
                @csrf
                <label class="block text-xs font-medium text-slate-700">Negotiated Enterprise Monthly Price (EGP)</label>
                <div class="flex gap-2">
                    <input
                        type="text"
                        name="negotiated_enterprise_price_egp"
                        value="{{ old('negotiated_enterprise_price_egp', $billingAccount->negotiated_enterprise_price_piasters !== null ? \App\Support\BillingMoney::formatInputPiasters($billingAccount->negotiated_enterprise_price_piasters) : '') }}"
                        placeholder="e.g. 2500.00"
                        class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    >
                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Save
                    </button>
                </div>
            </form>

            @if ($snapshot->status === \App\Enums\Billing\SubscriptionStatus::TRIALING && $snapshot->prepaidPeriod === null)
                <form method="POST" action="{{ route('platform.billing-accounts.trial-tier', $billingAccount) }}" class="space-y-2">
                    @csrf
                    <label class="block text-xs font-medium text-slate-700">Change Unpaid Trial Tier</label>
                    <div class="flex gap-2">
                        <select name="tier" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                            @foreach ($tiers as $tierOption)
                                <option value="{{ $tierOption->value }}" @selected($snapshot->effectiveTier === $tierOption)>
                                    {{ $tierOption->label() }}
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                            Update
                        </button>
                    </div>
                </form>
            @elseif ($snapshot->latestPaidPeriod !== null)
                <form method="POST" action="{{ route('platform.billing-accounts.schedule-tier', $billingAccount) }}" class="space-y-2">
                    @csrf
                    <label class="block text-xs font-medium text-slate-700">Schedule Renewal Tier Change</label>
                    <div class="flex gap-2">
                        <select name="tier" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                            @foreach ($tiers as $tierOption)
                                <option value="{{ $tierOption->value }}" @selected(($snapshot->scheduledTier ?? $snapshot->effectiveTier) === $tierOption)>
                                    {{ $tierOption->label() }}
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                            Schedule
                        </button>
                    </div>
                </form>

                @if ($snapshot->scheduledTier !== null)
                    <form method="POST" action="{{ route('platform.billing-accounts.cancel-schedule-tier', $billingAccount) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-xs font-semibold text-red-600 hover:text-red-800">
                            Cancel Scheduled Change ({{ $snapshot->scheduledTier->label() }})
                        </button>
                    </form>
                @endif
            @endif
        </section>
    </div>

    <div class="mb-8 grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">Confirm Verified Manual Payment</h2>
            <form method="POST" action="{{ route('platform.billing-accounts.payments.store', $billingAccount) }}" class="mt-4 space-y-3 text-sm">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Full Amount (EGP)</label>
                        <input type="text" name="amount_egp" value="{{ old('amount_egp') }}" placeholder="500.00" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Currency</label>
                        <input type="text" name="currency" value="EGP" readonly class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">External Payment Reference</label>
                        <input type="text" name="external_reference" value="{{ old('external_reference') }}" placeholder="BANK-2027-001" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Verified Payment Time (UTC)</label>
                        <input type="text" name="paid_at" value="{{ old('paid_at', now()->utc()->format('Y-m-d H:i:s')) }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Target Period ID (Optional)</label>
                    <input type="number" name="subscription_period_id" value="{{ old('subscription_period_id') }}" placeholder="Auto-selected from payment time" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Notes (Optional)</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
                <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">
                    Confirm Manual Payment
                </button>
            </form>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">Record Payment Failure</h2>
            <form method="POST" action="{{ route('platform.billing-accounts.failures.store', $billingAccount) }}" class="mt-4 space-y-3 text-sm">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Failure Time (UTC)</label>
                        <input type="text" name="failed_at" value="{{ old('failed_at', now()->utc()->format('Y-m-d H:i:s')) }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Attempted Amount (EGP, Optional)</label>
                        <input type="text" name="attempted_amount_egp" value="{{ old('attempted_amount_egp') }}" placeholder="500.00" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <input type="hidden" name="currency" value="EGP">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">External Reference (Optional)</label>
                        <input type="text" name="external_reference" value="{{ old('external_reference') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Target Period ID (Optional)</label>
                        <input type="number" name="subscription_period_id" value="{{ old('subscription_period_id') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Failure Reason</label>
                    <input type="text" name="reason" value="{{ old('reason') }}" placeholder="Bank transfer declined / insufficient funds" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
                <button type="submit" class="rounded-lg bg-amber-700 px-4 py-2 text-sm font-medium text-white hover:bg-amber-800">
                    Record Payment Failure
                </button>
            </form>
        </section>
    </div>

    <section class="mb-8 rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h2 class="mb-4 text-base font-semibold text-slate-900">Subscription Periods</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase text-slate-600">
                    <tr>
                        <th class="px-3 py-2">#</th>
                        <th class="px-3 py-2">Tier & Price</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Start — End (UTC)</th>
                        <th class="px-3 py-2">Grace Deadline (UTC)</th>
                        <th class="px-3 py-2">Revision / Resolution</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($billingAccount->subscriptionPeriods as $period)
                        <tr>
                            <td class="px-3 py-2 text-slate-700">{{ $period->id }} (seq {{ $period->sequence_number }})</td>
                            <td class="px-3 py-2">
                                <div class="font-medium text-slate-900">{{ $period->tier->label() }}</div>
                                <div class="text-xs text-slate-600">{{ $period->formattedAgreedAmount() }}</div>
                            </td>
                            <td class="px-3 py-2">{{ $period->status->label() }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">
                                {{ $period->starts_at->utc()->format('Y-m-d H:i:s') }} → {{ $period->ends_at->utc()->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="px-3 py-2 text-xs text-slate-700">
                                {{ $period->grace_ends_at ? $period->grace_ends_at->utc()->format('Y-m-d H:i:s') : '—' }}
                            </td>
                            <td class="px-3 py-2">
                                @if ($period->status === \App\Enums\Billing\SubscriptionPeriodStatus::DUE || ($period->status === \App\Enums\Billing\SubscriptionPeriodStatus::PAID && $period->is_prepaid_trial_term && now()->utc()->lt($period->starts_at->utc())))
                                    <form method="POST" action="{{ route('platform.billing-accounts.periods.revise', [$billingAccount, $period]) }}" class="flex flex-wrap items-center gap-2 text-xs">
                                        @csrf
                                        <select name="tier" class="rounded border border-slate-300 px-2 py-1">
                                            @foreach ($tiers as $tierOption)
                                                <option value="{{ $tierOption->value }}" @selected($period->tier === $tierOption)>{{ $tierOption->label() }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="reason" placeholder="Audit reason" required class="rounded border border-slate-300 px-2 py-1">
                                        @if ($period->status === \App\Enums\Billing\SubscriptionPeriodStatus::PAID)
                                            <input type="text" name="amount_egp" placeholder="Amount EGP" required class="w-24 rounded border border-slate-300 px-2 py-1">
                                            <input type="hidden" name="currency" value="EGP">
                                            <input type="text" name="external_reference" placeholder="New ref" required class="w-28 rounded border border-slate-300 px-2 py-1">
                                            <input type="text" name="paid_at" value="{{ now()->utc()->format('Y-m-d H:i:s') }}" required class="w-36 rounded border border-slate-300 px-2 py-1">
                                        @endif
                                        <button type="submit" class="rounded bg-slate-900 px-2.5 py-1 font-medium text-white hover:bg-slate-800">
                                            Revise
                                        </button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-6 text-center text-slate-500">No subscription periods recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="mb-8 rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h2 class="mb-4 text-base font-semibold text-slate-900">Manual Payments & Corrections</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Reference</th>
                        <th class="px-3 py-2">Amount</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Paid / Confirmed (UTC)</th>
                        <th class="px-3 py-2">Correction</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($billingAccount->subscriptionPayments as $payment)
                        <tr>
                            <td class="px-3 py-2 font-mono text-xs text-slate-900">{{ $payment->external_reference }}</td>
                            <td class="px-3 py-2">{{ $payment->formattedAmount() }}</td>
                            <td class="px-3 py-2">{{ $payment->status->label() }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">
                                Paid: {{ $payment->paid_at->utc()->format('Y-m-d H:i:s') }}<br>
                                Confirmed: {{ $payment->confirmed_at->utc()->format('Y-m-d H:i:s') }}
                                @if ($payment->confirmedBy)
                                    ({{ $payment->confirmedBy->email }})
                                @endif
                            </td>
                            <td class="px-3 py-2 text-xs">
                                @if ($payment->correction)
                                    <div class="font-medium text-red-700">{{ $payment->correction->correction_reference }}</div>
                                    <div class="text-slate-600">{{ $payment->correction->reason }}</div>
                                @elseif ($payment->status === \App\Enums\Billing\SubscriptionPaymentStatus::CONFIRMED)
                                    <form method="POST" action="{{ route('platform.billing-accounts.payments.correct', [$billingAccount, $payment]) }}" class="flex flex-wrap gap-2">
                                        @csrf
                                        <input type="text" name="correction_reference" placeholder="CORR-001" required class="w-28 rounded border border-slate-300 px-2 py-1">
                                        <input type="text" name="reason" placeholder="Correction reason" required class="rounded border border-slate-300 px-2 py-1">
                                        <button type="submit" class="rounded border border-red-300 bg-red-50 px-2.5 py-1 font-medium text-red-700 hover:bg-red-100">
                                            Reverse
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-6 text-center text-slate-500">No payments recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="mb-4 text-base font-semibold text-slate-900">Payment Failures</h2>
            <ul class="divide-y divide-slate-200 text-sm">
                @forelse ($billingAccount->subscriptionPaymentFailures as $failure)
                    <li class="py-2.5">
                        <div class="flex justify-between text-xs text-slate-500">
                            <span>{{ $failure->failed_at->utc()->format('Y-m-d H:i:s') }} UTC</span>
                            <span>{{ $failure->ignored_as_stale ? 'Ignored (Stale)' : 'Active Failure' }}</span>
                        </div>
                        <div class="mt-1 font-medium text-slate-900">{{ $failure->reason }}</div>
                        @if ($failure->external_reference || $failure->formattedAttemptedAmount())
                            <div class="text-xs text-slate-600">
                                {{ $failure->external_reference ?? 'No reference' }}
                                @if ($failure->formattedAttemptedAmount())
                                    · {{ $failure->formattedAttemptedAmount() }}
                                @endif
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="py-4 text-slate-500">No payment failures recorded.</li>
                @endforelse
            </ul>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="mb-4 text-base font-semibold text-slate-900">Audit Events & Sent Notices</h2>
            <ul class="divide-y divide-slate-200 text-sm">
                @forelse ($billingAccount->subscriptionEvents as $event)
                    <li class="py-2">
                        <div class="flex justify-between text-xs text-slate-500">
                            <span>{{ $event->event_type->label() }}</span>
                            <span>Effective {{ $event->effective_at->utc()->format('Y-m-d H:i:s') }} UTC</span>
                        </div>
                        @if ($event->reason)
                            <div class="text-xs text-slate-700">{{ $event->reason }}</div>
                        @endif
                    </li>
                @empty
                    <li class="py-4 text-slate-500">No audit events recorded yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
