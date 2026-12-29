@extends('layouts.app')

@section('title', 'Admin Operational Exceptions & Payment Review')

@section('content')
<section class="mb-4 rounded border border-slate-200 bg-white p-4">
    <h2 class="font-semibold">Active Orders With Suspended Participants</h2>
    @forelse ($exceptions['suspended_participant_orders'] as $order)
        <p><a href="{{ route('orders.show', $order) }}">Review Order #{{ $order->id }}</a> · {{ $order->status->value }}</p>
    @empty
        <p>None.</p>
    @endforelse
</section>
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Admin Payment Review &amp; Operational Exceptions (F14)</h1>
        <p class="mt-1 text-sm text-slate-600">Payment approvals route through FinanceService under order locking and 48-hour deadline rules.</p>

        <h2 class="mt-5 text-base font-semibold text-slate-900">Pending Simulated Payments ({{ $pendingPayments->count() }})</h2>
        <div class="mt-2 space-y-2 text-sm">
            @forelse ($pendingPayments as $p)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-200 p-3">
                    <div>
                        <a href="{{ route('orders.show', $p->order_id) }}" class="font-semibold text-emerald-700 hover:underline">Order #{{ $p->order_id }}</a>
                        · Payment #{{ $p->id }} · BDT {{ $p->amount_bdt }} ({{ $p->payment_method }}: {{ $p->reference }})
                        · Buyer: {{ $p->submittedBy->name }}
                    </div>
                    <div class="flex gap-2 text-xs">
                        <form method="POST" action="{{ route('payments.approve', $p->id) }}">@csrf<button type="submit" class="rounded bg-emerald-700 px-3 py-1 text-white">Approve</button></form>
                        <form method="POST" action="{{ route('payments.reject', $p->id) }}">@csrf<button type="submit" class="rounded bg-rose-700 px-3 py-1 text-white">Reject</button></form>
                    </div>
                </div>
            @empty
                <p class="text-xs text-slate-500">No pending payments.</p>
            @endforelse
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm">
            <h2 class="font-semibold text-slate-900">Outstanding Balances After Receipt or Settlement ({{ count($exceptions['unpaid_delivered_orders']) }})</h2>
            <ul class="mt-3 space-y-2 text-xs">
                @forelse ($exceptions['unpaid_delivered_orders'] as $row)
                    <li>
                        <a href="{{ route('orders.show', $row['order']->id) }}" class="font-semibold text-emerald-700 hover:underline">Order #{{ $row['order']->id }}</a>
                        — Outstanding Balance: BDT {{ $row['balance_bdt'] }} (Buyer: {{ $row['order']->buyer->name }})
                    </li>
                @empty
                    <li class="text-slate-500">None.</li>
                @endforelse
            </ul>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm">
            <h2 class="font-semibold text-slate-900">Incomplete Shipment Receipts ({{ $exceptions['incomplete_receipt_orders']->count() }})</h2>
            <ul class="mt-3 space-y-2 text-xs">
                @forelse ($exceptions['incomplete_receipt_orders'] as $o)
                    <li><a href="{{ route('shipments.show', $o->id) }}" class="font-semibold text-emerald-700 hover:underline">Order #{{ $o->id }} shipment receipts</a></li>
                @empty
                    <li class="text-slate-500">None.</li>
                @endforelse
            </ul>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm">
            <h2 class="font-semibold text-slate-900">Overdue 48h Advance Orders ({{ $exceptions['overdue_advance_orders']->count() }})</h2>
            <ul class="mt-3 space-y-2 text-xs">
                @forelse ($exceptions['overdue_advance_orders'] as $o)
                    <li><a href="{{ route('orders.show', $o->id) }}" class="font-semibold text-emerald-700 hover:underline">Order #{{ $o->id }}</a> (Due: {{ \App\Support\DhakaTime::format($o->advance_due_at) }})</li>
                @empty
                    <li class="text-slate-500">None.</li>
                @endforelse
            </ul>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm">
            <h2 class="font-semibold text-slate-900">Pending Simulated Refunds ({{ $exceptions['pending_refunds']->count() }})</h2>
            <div class="mt-3 space-y-2 text-xs">
                @forelse ($exceptions['pending_refunds'] as $r)
                    <div class="flex items-center justify-between rounded border border-slate-100 p-2">
                        <span>Refund #{{ $r->id }} · Order #{{ $r->order_id }} · BDT {{ $r->amount_bdt }}</span>
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('refunds.complete', $r->id) }}">@csrf<button type="submit" class="rounded bg-emerald-700 px-2 py-1 text-white">Complete</button></form>
                            <form method="POST" action="{{ route('refunds.reject', $r->id) }}">@csrf<button type="submit" class="rounded bg-rose-700 px-2 py-1 text-white">Reject</button></form>
                        </div>
                    </div>
                @empty
                    <p class="text-slate-500">None.</p>
                @endforelse
            </div>
            @if ($exceptions['refunds_owed']->isNotEmpty())
                <h3 class="mt-3 font-semibold">Rejected refunds that still require payment</h3>
                @foreach ($exceptions['refunds_owed'] as $order)
                    <p><a href="{{ route('orders.show', $order) }}">Order #{{ $order->id }} refund resolution</a></p>
                @endforeach
            @endif
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm">
            <h2 class="font-semibold text-slate-900">Open Disputes ({{ $exceptions['open_disputes']->count() }})</h2>
            <ul class="mt-3 space-y-2 text-xs">
                @forelse ($exceptions['open_disputes'] as $d)
                    <li><a href="{{ route('disputes.show', $d->id) }}" class="font-semibold text-emerald-700 hover:underline">Dispute #{{ $d->id }}</a> · Order #{{ $d->order_id }} · {{ $d->category }} (Opened by: {{ $d->openedBy->name }})</li>
                @empty
                    <li class="text-slate-500">None.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
