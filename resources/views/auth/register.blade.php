@extends('layouts.app')

@section('title', 'Register')

@section('content')
<div class="mx-auto max-w-lg rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-xl font-bold text-slate-900">Create JhutLedgerBD Account</h1>
    <p class="mt-1 text-sm text-slate-600">Select one or more marketplace roles. Administrator accounts cannot be self-assigned.</p>

    <form method="POST" action="{{ route('register.submit') }}" class="mt-5 space-y-4">
        @csrf
        <div>
            <label for="name" class="block text-sm font-medium text-slate-700">Full Name</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" required
                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required
                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="password" class="block text-sm font-medium text-slate-700">Password (min 8 chars)</label>
                <input id="password" name="password" type="password" required
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm Password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="phone" class="block text-sm font-medium text-slate-700">Phone</label>
                <input id="phone" name="phone" type="text" value="{{ old('phone') }}"
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="business_name" class="block text-sm font-medium text-slate-700">Business Name</label>
                <input id="business_name" name="business_name" type="text" value="{{ old('business_name') }}"
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="location" class="block text-sm font-medium text-slate-700">Location</label>
                <input id="location" name="location" type="text" value="{{ old('location') }}"
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
        <div>
            <span class="block text-sm font-medium text-slate-700">Account Roles</span>
            <div class="mt-2 flex flex-wrap gap-4 text-sm">
                @foreach (['supplier' => 'Supplier / Collector', 'bulk_buyer' => 'Bulk Buyer / Recycler', 'small_lot_buyer' => 'Small-Lot Buyer / Maker'] as $val => $label)
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="roles[]" value="{{ $val }}"
                            @checked(in_array($val, old('roles', []), true))>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <button type="submit" class="w-full rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">
            Create Account
        </button>
    </form>
</div>
@endsection
