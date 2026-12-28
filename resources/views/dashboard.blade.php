@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php
    $user ??= auth()->user();
    $actions = array_filter([
        ['supplier.batches.index', 'Add stock', 'Record a batch and publish a listing', ['supplier']],
        ['wholesale.index', 'Browse wholesale', 'Find bulk lots and ask for a quotation', ['bulk_buyer']],
        ['small-lots.index', 'Shop small lots', 'Buy by the kilo or by the bundle', ['small_lot_buyer']],
        ['rfqs.index', 'View RFQs', 'Negotiate price, quantity and delivery', ['bulk_buyer', 'supplier', 'admin']],
        ['admin.exceptions', 'Review exceptions', 'Payments, refunds and late orders', ['admin']],
        ['admin.accounts', 'Manage accounts', 'Change account status and roles', ['admin']],
        ['ledger.index', 'Open ledger', 'See charges, payments and balances', ['supplier', 'bulk_buyer', 'small_lot_buyer']],
    ], fn ($a) => Route::has($a[0]) && $user->hasAnyRole($a[3]));
@endphp
<div class="space-y-6">
    <section class="overflow-hidden rounded-lg bg-emerald-900 text-white">
        <div class="grid md:grid-cols-[1fr_16rem]">
            <div class="p-6 sm:p-8">
                <h1 class="text-3xl font-bold">Welcome, {{ $user->name }}</h1>
                <p class="mt-2 text-sm text-emerald-100">
                    {{ $user->roles->pluck('name')->map(fn ($role) => ucfirst(str_replace('_', ' ', $role)))->join(', ') }}
                    @if ($user->business_name) · {{ $user->business_name }} @endif
                    @if ($user->isBusinessVerified()) · Verified business @endif
                </p>
                <div class="mt-6 flex flex-wrap gap-x-10 gap-y-4">
                    @if (isset($openRfqsCount) && $user->hasAnyRole(['supplier', 'bulk_buyer', 'admin']))
                        <a href="{{ route('rfqs.index') }}" class="hover:underline"><span class="block text-4xl font-bold">{{ $openRfqsCount }}</span><span class="text-sm text-emerald-100">Open RFQs</span></a>
                    @endif
                    @if (isset($unreadNotificationsCount) && Route::has('notifications.index'))
                        <a href="{{ route('notifications.index') }}" class="hover:underline"><span class="block text-4xl font-bold">{{ $unreadNotificationsCount }}</span><span class="text-sm text-emerald-100">Unread notifications</span></a>
                    @endif
                </div>
            </div>
            <div class="hidden grid-cols-2 md:grid" aria-hidden="true">
                <x-swatch color="indigo" /><x-swatch color="yellow" /><x-swatch color="cream" /><x-swatch color="red" />
            </div>
        </div>
    </section>

    @if ($actions)
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($actions as [$route, $label, $hint])
                <a href="{{ route($route) }}" class="panel block p-5 hover:border-emerald-700">
                    <span class="block font-semibold text-emerald-800">{{ $label }}</span>
                    <span class="mt-0.5 block text-sm text-slate-600">{{ $hint }}</span>
                </a>
            @endforeach
        </section>
    @endif

    @isset($recentOrders)
        <section class="panel p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-slate-900">Recent Orders</h2>
                <a href="{{ route('orders.index') }}">All orders</a>
            </div>
            @if ($recentOrders->isEmpty())
                <p class="mt-2 text-sm text-slate-600">No orders yet. They will appear here once a purchase is confirmed.</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-slate-500">
                            <tr>
                                <th class="px-3 py-2">Order</th><th class="px-3 py-2">Channel</th><th class="px-3 py-2">Buyer</th><th class="px-3 py-2">Supplier</th>
                                <th class="px-3 py-2 text-right">Total (BDT)</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Created (Dhaka)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($recentOrders as $order)
                                <tr>
                                    <td class="px-3 py-2"><a href="{{ route('orders.show', $order->id) }}">#{{ $order->id }}</a></td>
                                    <td class="px-3 py-2 uppercase">{{ $order->channel->value }}</td>
                                    <td class="px-3 py-2">{{ $order->buyer->name }}</td>
                                    <td class="px-3 py-2">{{ $order->supplier->name }}</td>
                                    <td class="px-3 py-2 text-right font-semibold">{{ $order->total_bdt }}</td>
                                    <td class="px-3 py-2"><x-status :value="$order->status->value" /></td>
                                    <td class="whitespace-nowrap px-3 py-2">{{ \App\Support\DhakaTime::format($order->created_at) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endisset
</div>
@endsection
