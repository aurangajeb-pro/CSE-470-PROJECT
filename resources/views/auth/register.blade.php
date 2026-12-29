@extends('layouts.app')

@section('title', 'Register')

@section('content')
<div class="panel mx-auto max-w-3xl p-6 sm:p-10">
    <h1 class="text-3xl font-bold text-slate-900">Create your account</h1>
    <p class="mt-2 text-sm text-slate-600">Choose every role that fits you. Administrator accounts cannot be self-assigned.</p>

    <form method="POST" action="{{ route('register.submit') }}" class="mt-7 space-y-7">
        @csrf
        <fieldset>
            <legend class="font-semibold">I want to</legend>
            <div class="mt-2 grid gap-3 sm:grid-cols-3">
                @foreach (['supplier' => ['Sell jhut', 'Supplier / Collector'], 'bulk_buyer' => ['Buy in bulk', 'Bulk Buyer / Recycler'], 'small_lot_buyer' => ['Buy small lots', 'Small-Lot Buyer / Maker']] as $val => [$action, $label])
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-300 p-4 hover:border-emerald-700 has-checked:border-emerald-700 has-checked:bg-emerald-50">
                        <input type="checkbox" name="roles[]" value="{{ $val }}" class="mt-0.5" @checked(in_array($val, old('roles', []), true))>
                        <span><span class="block font-semibold">{{ $action }}</span><span class="block text-xs text-slate-600">{{ $label }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-2 font-semibold">Sign-in details</legend>
            <div class="field"><label for="name">Full name</label><input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required></div>
            <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></div>
            <div class="field"><label for="password">Password (at least 8 characters)</label><input id="password" name="password" type="password" autocomplete="new-password" required></div>
            <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold">Contact (optional)</legend>
            <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" type="text" value="{{ old('phone') }}" autocomplete="tel"></div>
            <div class="field"><label for="business_name">Business name</label><input id="business_name" name="business_name" type="text" value="{{ old('business_name') }}" autocomplete="organization"></div>
            <div class="field"><label for="location">Location</label><input id="location" name="location" type="text" value="{{ old('location') }}"></div>
        </fieldset>

        <button type="submit" class="btn w-full">Create account</button>
    </form>
    <p class="mt-5 text-center text-sm">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
</div>
@endsection
