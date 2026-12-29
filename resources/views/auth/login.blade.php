@extends('layouts.app')

@section('title', 'Log In')

@section('content')
<div class="panel mx-auto grid max-w-4xl overflow-hidden md:grid-cols-2">
    <div class="grid min-h-28 grid-cols-3 md:min-h-full" aria-hidden="true">
        <x-swatch color="indigo" class="row-span-2" /><x-swatch color="cream" /><x-swatch color="red" />
        <x-swatch color="green" class="col-span-2" /><x-swatch color="yellow" class="col-span-2" /><x-swatch color="black" />
    </div>
    <div class="p-6 sm:p-10">
        <h1 class="text-3xl font-bold text-slate-900">Sign in to JhutLedgerBD</h1>
        <p class="mt-2 text-sm text-slate-600">Buy and sell garment offcuts, and keep every order and payment in one ledger.</p>

        <form method="POST" action="{{ route('login.submit') }}" class="mt-6 space-y-4">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn w-full">Sign in</button>
        </form>

        <div class="mt-5 flex flex-wrap justify-between gap-2 text-sm">
            <p>New here? <a href="{{ route('register') }}">Create an account</a></p>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}">Forgot your password?</a>
            @endif
        </div>
    </div>
</div>
@endsection
