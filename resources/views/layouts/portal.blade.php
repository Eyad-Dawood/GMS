<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'GMS'))</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-4">
            <div class="flex items-center gap-6">
                <span class="text-lg font-semibold tracking-tight text-slate-900">
                    {{ config('app.name', 'GMS') }}
                </span>

                @auth('web')
                    <nav class="flex items-center gap-4 text-sm font-medium">
                        @if (auth('web')->user()->role === \App\Enums\Auth\UserRole::SUPER_ADMIN)
                            <a href="{{ route('platform.gyms.index') }}" class="text-slate-700 hover:text-slate-950">
                                Gyms
                            </a>
                            <a href="{{ route('platform.invitations.index') }}" class="text-slate-700 hover:text-slate-950">
                                Invitations
                            </a>
                            <a href="{{ route('platform.billing-settings.edit') }}" class="text-slate-700 hover:text-slate-950">
                                Billing Settings
                            </a>
                        @elseif (auth('web')->user()->role === \App\Enums\Auth\UserRole::OWNER)
                            <a href="{{ route('owner.dashboard') }}" class="text-slate-700 hover:text-slate-950">
                                My Gym
                            </a>
                        @endif
                    </nav>
                @endauth
            </div>

            @auth('web')
                <div class="flex items-center gap-4 text-sm">
                    <span class="text-slate-600">
                        {{ auth('web')->user()->name }}
                        <span class="ml-1 rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                            {{ auth('web')->user()->role->value }}
                        </span>
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                            Sign out
                        </button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-6 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
