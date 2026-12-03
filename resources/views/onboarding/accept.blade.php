@extends('layouts.portal')

@section('title', 'Accept Owner Invitation - ' . config('app.name', 'GMS'))

@section('content')
    <div class="mx-auto max-w-2xl rounded-xl border border-slate-200 bg-white p-8 shadow-xs">
        <h1 class="text-2xl font-semibold text-slate-900">Set Up Your Gym & Start Your Trial</h1>
        <p class="mt-2 text-sm text-slate-600">
            Accepting invitation for <strong>{{ $invitation->email }}</strong>. Your {{ $trialDurationHours }}-hour trial begins when you submit this form.
        </p>

        <form method="POST" action="{{ route('onboarding.invitations.store', ['token' => $token]) }}" class="mt-6 flex flex-col gap-5">
            @csrf

            <div>
                <label for="gym_name" class="block text-sm font-medium text-slate-700">Gym Name</label>
                <input
                    id="gym_name"
                    name="gym_name"
                    type="text"
                    value="{{ old('gym_name', $invitation->gym_name) }}"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                >
            </div>

            <div>
                <label for="owner_name" class="block text-sm font-medium text-slate-700">Owner Full Name</label>
                <input
                    id="owner_name"
                    name="owner_name"
                    type="text"
                    value="{{ old('owner_name') }}"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                >
            </div>

            <div>
                <label for="timezone" class="block text-sm font-medium text-slate-700">Gym Timezone</label>
                <select
                    id="timezone"
                    name="timezone"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                >
                    @foreach ($timezones as $tz)
                        <option value="{{ $tz }}" @selected(old('timezone', 'UTC') === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <span class="block text-sm font-medium text-slate-700">Subscription Tier (14-Day Trial)</span>
                <div class="mt-2 grid gap-3 sm:grid-cols-3">
                    @foreach ($tiers as $tierOption)
                        @php($limits = $tierEntitlements[$tierOption->value])
                        <label class="flex cursor-pointer flex-col gap-1 rounded-lg border border-slate-200 p-3.5 hover:border-indigo-400">
                            <div class="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="tier"
                                    value="{{ $tierOption->value }}"
                                    @checked(old('tier', 'starter') === $tierOption->value)
                                    required
                                >
                                <span class="text-sm font-semibold text-slate-900">{{ $tierOption->label() }}</span>
                            </div>
                            <div class="text-xs text-slate-600">
                                {{ $limits['max_active_members'] ?? __('billing.unlimited') }} active members
                            </div>
                            <div class="text-xs text-slate-600">
                                {{ $limits['max_trainers'] ?? __('billing.unlimited') }} trainers
                            </div>
                            <div class="text-xs text-slate-600">
                                {{ $limits['max_locations'] !== null ? $limits['max_locations'] . ' ' . \Illuminate\Support\Str::plural('location', $limits['max_locations']) : __('billing.multi_branch') }}
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm Password</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                    >
                </div>
            </div>

            <button type="submit" class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">
                Complete Onboarding & Start 14-Day Trial
            </button>
        </form>
    </div>
@endsection
