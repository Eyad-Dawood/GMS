@extends('layouts.portal')

@section('title', 'Invitation Unavailable - ' . config('app.name', 'GMS'))

@section('content')
    <div class="mx-auto max-w-lg rounded-xl border border-slate-200 bg-white p-8 text-center shadow-xs">
        <h1 class="text-xl font-semibold text-slate-900">Invitation Unavailable</h1>
        <p class="mt-3 text-sm text-slate-600">{{ $message }}</p>
        <div class="mt-6">
            <a href="{{ route('login') }}" class="inline-block rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Go to Sign In
            </a>
        </div>
    </div>
@endsection
