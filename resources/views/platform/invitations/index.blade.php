@extends('layouts.portal')

@section('title', 'Owner Invitations - ' . config('app.name', 'GMS'))

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Owner Onboarding Invitations</h1>
            <p class="mt-1 text-sm text-slate-600">
                Single-use links valid for {{ $expiryHours }} hours. Issuing an invitation starts no trial until accepted.
            </p>
        </div>

        <a href="{{ route('platform.gyms.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            View Gyms
        </a>
    </div>

    <section class="mb-8 rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h2 class="text-base font-semibold text-slate-900">Send Owner Invitation</h2>
        <form method="POST" action="{{ route('platform.invitations.store') }}" class="mt-4 grid gap-4 md:grid-cols-3">
            @csrf

            <div>
                <label for="gym_name" class="block text-sm font-medium text-slate-700">Gym Name</label>
                <input
                    id="gym_name"
                    name="gym_name"
                    type="text"
                    value="{{ old('gym_name') }}"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                >
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700">Owner Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                >
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    Send Invitation
                </button>
            </div>
        </form>
    </section>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                <tr>
                    <th class="px-4 py-3">Invitation</th>
                    <th class="px-4 py-3">Recipient</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Expires (UTC)</th>
                    <th class="px-4 py-3">Trial</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse ($invitations as $invitation)
                    @php
                        $effectiveStatus = $invitation->effectiveStatus();
                    @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-900">{{ $invitation->gym_name }}</div>
                            <div class="text-xs text-slate-500">#{{ $invitation->id }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $invitation->email }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                {{ $effectiveStatus }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $invitation->expires_at->utc()->format('Y-m-d H:i:s') }} UTC</td>
                        <td class="px-4 py-3 text-slate-700">
                            @if ($invitation->gym && $invitation->gym->billingAccount)
                                {{ $invitation->gym->subscriptionTier()->label() }}
                                <div class="text-xs text-slate-500">
                                    Ends {{ $invitation->gym->trialEndsAtLocal()->format('Y-m-d H:i T') }}
                                </div>
                            @else
                                <span class="text-xs text-slate-500">{{ __('billing.no_trial_started') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if ($invitation->status !== \App\Enums\Onboarding\OwnerInvitationStatus::ACCEPTED)
                                <form method="POST" action="{{ route('platform.invitations.reissue', $invitation) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                        Reissue
                                    </button>
                                </form>
                            @else
                                <span class="text-xs text-slate-400">Accepted</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                            No owner invitations sent yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $invitations->links() }}
    </div>
@endsection
