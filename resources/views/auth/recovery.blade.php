@extends('layouts.app')

@section('title', 'Password Recovery')

@section('content')
<form method="POST" action="{{ route(isset($token) ? 'password.update' : 'password.email') }}" class="panel mx-auto max-w-md space-y-4 p-6 sm:p-10">
    @csrf
    <h1 class="text-3xl font-bold text-slate-900">Password Recovery</h1>
    <p class="text-sm text-slate-600">{{ isset($token) ? 'Choose a new password for your account.' : 'Enter your email and we will send you a reset link.' }}</p>
    <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $email ?? '') }}" autocomplete="email" required></div>
    @isset($token)
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="field"><label for="password">New password</label><input id="password" type="password" name="password" autocomplete="new-password" required></div>
        <div class="field"><label for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div>
    @endisset
    <button type="submit" class="btn w-full">{{ isset($token) ? 'Reset Password' : 'Send Reset Link' }}</button>
    <p class="text-center text-sm"><a href="{{ route('login') }}">Back to sign in</a></p>
</form>
@endsection
