@extends('layouts.app')

@section('title', 'Account')

@section('content')
<h1 class="text-3xl font-bold text-slate-900">Account</h1>
<p class="mt-1 text-sm text-slate-600">Signed in as {{ $user->email }}</p>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('profile.update') }}" class="panel space-y-4 p-6">
        @csrf
        <h2 class="text-lg font-semibold">Your details</h2>
        <div class="field"><label for="name">Name</label><input id="name" name="name" required value="{{ old('name', $user->name) }}"></div>
        <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" value="{{ old('phone', $user->phone) }}"></div>
        <div class="field"><label for="location">Location</label><input id="location" name="location" value="{{ old('location', $user->location) }}"></div>
        <div class="field">
            <label for="business_name">Business name</label>
            <input id="business_name" name="business_name" value="{{ old('business_name', $user->business_name) }}" @disabled($user->isBusinessVerified())>
            @if ($user->isBusinessVerified())
                <p class="mt-1 text-xs text-slate-600">Locked because your business is verified.</p>
            @endif
        </div>
        <button type="submit" class="btn">Save Profile</button>
    </form>

    <form method="POST" action="{{ route('profile.password') }}" class="panel space-y-4 p-6">
        @csrf
        <h2 class="text-lg font-semibold">Password</h2>
        <div class="field"><label for="current_password">Current password</label><input id="current_password" type="password" name="current_password" autocomplete="current-password" required></div>
        <div class="field"><label for="password">New password</label><input id="password" type="password" name="password" autocomplete="new-password" required></div>
        <div class="field"><label for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div>
        <button type="submit" class="btn">Change Password</button>
    </form>
</div>
@endsection
