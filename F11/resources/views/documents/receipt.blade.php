@extends('layouts.app')

@section('title', 'Receipt ' . $receipt->receipt_number)

@section('content')
<div class="mx-auto max-w-xl rounded-lg border border-slate-200 bg-white p-8">
    <div class="flex items-start justify-between border-b border-slate-200 pb-4">
        <div>
            <span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold uppercase text-amber-900">Simulated Transaction Receipt</span>
            <h1 class="mt-2 text-xl font-bold text-slate-900">{{ $receipt->receipt_number }}</h1>
            <p class="text-xs text-slate-500">Issued (Dhaka): {{ \App\Support\DhakaTime::format($receipt->issued_at) }}</p>
        </div>
        <button type="button" onclick="window.print()" class="rounded border border-slate-300 px-3 py-1 text-xs print:hidden">Print Receipt</button>
    </div>

    <dl class="mt-5 space-y-2 text-sm">
        <div class="flex justify-between"><dt class="text-slate-500">Receipt Type</dt><dd class="font-semibold uppercase">{{ $receipt->receipt_type->value }}</dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Order</dt><dd><a href="{{ route('orders.show', $order->id) }}" class="text-emerald-700 hover:underline">#{{ $order->id }}</a></dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Buyer</dt><dd>{{ $order->buyer_snapshot['name'] ?? '' }}</dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Supplier</dt><dd>{{ $order->supplier_snapshot['name'] ?? '' }}</dd></div>
        @if ($receipt->payment)
            <div class="flex justify-between"><dt class="text-slate-500">Method / Reference</dt><dd>{{ $receipt->payment->payment_method }} · {{ $receipt->payment->reference }}</dd></div>
        @endif
        @if ($receipt->refund)
            <div class="flex justify-between"><dt class="text-slate-500">Refund ID</dt><dd>#{{ $receipt->refund_id }} (Payment #{{ $receipt->refund->payment_id }})</dd></div>
        @endif
        <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-bold"><dt>Confirmed Amount</dt><dd>BDT {{ $receipt->amount_bdt }}</dd></div>
    </dl>

    <p class="mt-6 border-t border-slate-100 pt-3 text-xs text-slate-500">
        This document confirms a simulated {{ $receipt->receipt_type->value }} recorded in JhutLedgerBD and does not represent real payment-gateway settlement.
    </p>
</div>
@endsection
