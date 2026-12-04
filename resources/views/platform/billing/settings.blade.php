@extends('layouts.portal')

@section('title', 'Billing Settings - ' . config('app.name', 'GMS'))

@section('content')
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">SaaS Billing Settings</h1>
            <p class="mt-1 text-sm text-slate-600">
                Configure default monthly EGP prices and renewal grace duration for future uncommitted periods. Committed period history remains unchanged.
            </p>
        </div>

        <a href="{{ route('platform.gyms.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            Back to Gyms
        </a>
    </div>

    <form method="POST" action="{{ route('platform.billing-settings.update') }}" class="max-w-xl space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        @csrf

        <div>
            <label for="starter_monthly_price_egp" class="block text-sm font-medium text-slate-700">
                Starter Monthly Price (EGP)
            </label>
            <input
                id="starter_monthly_price_egp"
                name="starter_monthly_price_egp"
                type="text"
                value="{{ old('starter_monthly_price_egp', $starterPriceEgp) }}"
                required
                class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            >
        </div>

        <div>
            <label for="growth_monthly_price_egp" class="block text-sm font-medium text-slate-700">
                Growth Monthly Price (EGP)
            </label>
            <input
                id="growth_monthly_price_egp"
                name="growth_monthly_price_egp"
                type="text"
                value="{{ old('growth_monthly_price_egp', $growthPriceEgp) }}"
                required
                class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            >
        </div>

        <div>
            <label for="subscription_grace_duration_hours" class="block text-sm font-medium text-slate-700">
                Renewal Grace Duration (Elapsed Hours)
            </label>
            <input
                id="subscription_grace_duration_hours"
                name="subscription_grace_duration_hours"
                type="number"
                min="1"
                max="720"
                value="{{ old('subscription_grace_duration_hours', $businessSettings->subscription_grace_duration_hours) }}"
                required
                class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            >
        </div>

        <div class="pt-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                Save Settings
            </button>
        </div>
    </form>
@endsection
