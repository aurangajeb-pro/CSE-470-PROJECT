@extends('layouts.app')

@section('title', 'Log In')

@section('content')
<p class="mb-3"></p>
<div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-xl font-bold text-slate-900">Sign in to JhutLedgerBD</h1>
    <p class="mt-1 text-sm text-slate-600">Session-based marketplace and business ledger access.</p>

    <form method="POST" action="{{ route('login.submit') }}" class="mt-5 space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" name="password" type="password" required
                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
        </div>
        <button type="submit" class="w-full rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">
            Sign in
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-slate-600">
        Need an account? <a href="{{ route('register') }}" class="font-medium text-emerald-700 hover:underline">Register here</a>
    </p>
</div>
@endsection
