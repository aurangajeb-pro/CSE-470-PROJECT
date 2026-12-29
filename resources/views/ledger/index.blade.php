@extends('layouts.app')

@section('title', 'Financial Ledger')

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Digital Financial Ledger &amp; Balances (F15)</h1>
        <p class="mt-1 text-sm text-slate-600">Balance = charges − credits − approved payments + completed refunds. Positive = buyer owes; negative = refund owed.</p>
        <form method="GET" action="{{ route('ledger.index') }}" class="mt-3">
            <label>Order number <input name="order_id" type="number" min="1" value="{{ request('order_id') }}"></label>
            <button type="submit">Filter</button>
            <a href="{{ route('ledger.index') }}">Clear filter</a>
        </form>

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Order</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Total (BDT)</th>
                        <th class="px-3 py-2">Approved Paid (BDT)</th>
                        <th class="px-3 py-2">Ledger Balance (BDT)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($orders as $order)
                        <tr>
                            <td class="px-3 py-2 font-medium"><a href="{{ route('orders.show', $order->id) }}" class="text-emerald-700 hover:underline">#{{ $order->id }}</a></td>
                            <td class="px-3 py-2">{{ $order->status->value }}</td>
                            <td class="px-3 py-2">{{ $order->total_bdt }}</td>
                            <td class="px-3 py-2">{{ $approvedPaid[$order->id] ?? '0.00' }}</td>
                            <td class="px-3 py-2 font-bold">{{ $balances[$order->id] ?? '0.00' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No matching orders.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Recent Append-Only Ledger Entries</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Time (Dhaka)</th>
                        <th class="px-3 py-2">Order</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Amount (BDT)</th>
                        <th class="px-3 py-2">Source</th>
                        <th class="px-3 py-2">Operation Key</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($entries as $entry)
                        <tr>
                            <td class="px-3 py-2">{{ \App\Support\DhakaTime::format($entry->created_at) }}</td>
                            <td class="px-3 py-2">#{{ $entry->order_id }}</td>
                            <td class="px-3 py-2 font-semibold uppercase">{{ $entry->type->value }}</td>
                            <td class="px-3 py-2">{{ $entry->amount_bdt }}</td>
                            <td class="px-3 py-2">{{ class_basename($entry->source_type) }} #{{ $entry->source_id }}</td>
                            <td class="px-3 py-2 text-slate-500">{{ $entry->operation_key }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No matching ledger entries.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    </div>
</div>
@endsection
