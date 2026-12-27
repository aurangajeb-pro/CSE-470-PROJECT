@extends('layouts.app')

@section('title', 'Orders')

@section('content')
<div class="rounded-lg border border-slate-200 bg-white p-6">
    <h1 class="text-xl font-bold text-slate-900">Orders</h1>

    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">Order</th>
                    <th class="px-3 py-2">Channel</th>
                    <th class="px-3 py-2">Buyer</th>
                    <th class="px-3 py-2">Supplier</th>
                    <th class="px-3 py-2">Total (BDT)</th>
                    <th class="px-3 py-2">Payment Terms</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Created (Dhaka)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($orders as $order)
                    <tr>
                        <td class="px-3 py-2 font-medium"><a href="{{ route('orders.show', $order->id) }}" class="text-emerald-700 hover:underline">#{{ $order->id }}</a></td>
                        <td class="px-3 py-2 uppercase">{{ $order->channel->value }}</td>
                        <td class="px-3 py-2">{{ $order->buyer->name }}</td>
                        <td class="px-3 py-2">{{ $order->supplier->name }}</td>
                        <td class="px-3 py-2 font-semibold">{{ $order->total_bdt }}</td>
                        <td class="px-3 py-2">{{ $order->payment_terms->value }}</td>
                        <td class="px-3 py-2">{{ $order->status->value }}</td>
                        <td class="px-3 py-2">{{ \App\Support\DhakaTime::format($order->created_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-4 text-slate-600">No orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $orders->links() }}</div>
</div>
@endsection
