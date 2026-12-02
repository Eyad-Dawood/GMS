@extends('layouts.portal')

@section('title', $exception->getStatusCode() . ' - ' . config('app.name', 'GMS'))

@section('content')
    <div class="mx-auto max-w-lg rounded-xl border border-slate-200 bg-white p-8 text-center shadow-xs">
        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
            {{ $exception->getStatusCode() }}
        </p>
        <h1 class="mt-2 text-xl font-semibold text-slate-900">
            {{ __('http-statuses.' . $exception->getStatusCode()) }}
        </h1>
        @if ($exception->getMessage() !== '')
            <p class="mt-3 text-sm text-slate-600">{{ $exception->getMessage() }}</p>
        @endif
        <div class="mt-6">
            <a href="{{ route('login') }}" class="inline-block rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Go to Sign In
            </a>
        </div>
    </div>
@endsection
