@extends('layouts.app')

@section('title', 'Invoice ' . $invoice->invoice_number)

@section('content')
<div class="mx-auto max-w-3xl rounded-lg border border-slate-200 bg-white p-8">
    <div class="flex items-start justify-between border-b border-slate-200 pb-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">JhutLedgerBD — Invoice</h1>
            <p class="text-sm text-slate-600">Invoice Number: <strong>{{ $invoice->invoice_number }}</strong></p>
            <p class="text-xs text-slate-500">Issued (Dhaka): {{ \App\Support\DhakaTime::format($invoice->issued_at) }}</p>
        </div>
        <div class="text-right">
            <p class="text-sm font-semibold">Order #{{ $order->id }} ({{ strtoupper($order->channel->value) }})</p>
            <button type="button" onclick="window.print()" class="mt-2 rounded border border-slate-300 px-3 py-1 text-xs print:hidden">Print Invoice</button>
        </div>
    </div>

    <div class="mt-4 grid grid-cols-2 gap-6 text-sm">
        <div>
            <h2 class="text-xs font-semibold uppercase text-slate-500">Supplier (Frozen Snapshot)</h2>
            <p class="mt-1 font-medium">{{ $order->supplier_snapshot['business_name'] ?? $order->supplier_snapshot['name'] }}</p>
            <p class="text-xs text-slate-600">{{ $order->supplier_snapshot['email'] ?? '' }} · {{ $order->supplier_snapshot['phone'] ?? '' }}</p>
            <p class="text-xs text-slate-600">{{ $order->supplier_snapshot['location'] ?? '' }}</p>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase text-slate-500">Buyer (Frozen Snapshot)</h2>
            <p class="mt-1 font-medium">{{ $order->buyer_snapshot['business_name'] ?? $order->buyer_snapshot['name'] }}</p>
            <p class="text-xs text-slate-600">{{ $order->buyer_snapshot['email'] ?? '' }} · {{ $order->buyer_snapshot['phone'] ?? '' }}</p>
            <p class="text-xs text-slate-600">Delivery: {{ $order->delivery_address }}</p>
        </div>
    </div>

    <table class="mt-6 min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
            <tr>
                <th class="px-3 py-2">Material</th>
                <th class="px-3 py-2">Qty</th>
                <th class="px-3 py-2">Unit Price (BDT)</th>
                <th class="px-3 py-2 text-right">Line Total (BDT)</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($order->items as $item)
                <tr>
                    <td class="px-3 py-2">
                        {{ $item->material_snapshot['material_type'] ?? 'Material' }}
                        <span class="block text-xs text-slate-500">{{ $item->material_snapshot['composition'] ?? '' }} · {{ $item->material_snapshot['color'] ?? '' }} · {{ $item->material_snapshot['condition'] ?? '' }}</span>
                    </td>
                    <td class="px-3 py-2">{{ $item->quantity }} {{ $item->sale_unit->value }} ({{ $item->quantity_kg }} kg)</td>
                    <td class="px-3 py-2">{{ $item->unit_price_bdt }}</td>
                    <td class="px-3 py-2 text-right font-medium">{{ $item->line_total_bdt }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-6 flex justify-end border-t border-slate-200 pt-4 text-sm">
        <dl class="w-64 space-y-1">
            <div class="flex justify-between"><dt>Subtotal</dt><dd>BDT {{ $order->subtotal_bdt }}</dd></div>
            <div class="flex justify-between"><dt>Delivery Charge</dt><dd>BDT {{ $order->delivery_charge_bdt }}</dd></div>
            <div class="flex justify-between border-t border-slate-200 pt-1 text-base font-bold"><dt>Invoice Total</dt><dd>BDT {{ $invoice->total_bdt }}</dd></div>
            @if ($order->undispatchedSettlement)
                <div class="flex justify-between"><dt>Undispatched material credit</dt><dd>BDT {{ $order->undispatchedSettlement->material_credit_bdt }}</dd></div>
                <div class="flex justify-between"><dt>Undispatched delivery credit</dt><dd>BDT {{ $order->undispatchedSettlement->delivery_credit_bdt }}</dd></div>
            @endif
            <div class="flex justify-between text-xs text-slate-600 print:hidden"><dt>Current Approved Paid</dt><dd>BDT {{ $approvedPaid }}</dd></div>
            <div class="flex justify-between text-xs text-slate-600 print:hidden"><dt>Current Ledger Balance</dt><dd>BDT {{ $balance }}</dd></div>
        </dl>
    </div>

    <p class="mt-6 border-t border-slate-100 pt-3 text-xs text-slate-500">
        Academic Demo Document. Ledger records do not independently establish that money was transferred.
    </p>
</div>
@endsection
