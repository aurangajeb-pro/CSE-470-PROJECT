@extends('layouts.app')

@section('title', 'RFQ #' . $rfq->id)

@section('content')
<div class="space-y-6">
    <a href="{{ route('rfqs.index') }}" class="inline-block text-sm font-medium text-emerald-700 hover:underline">Back to RFQs</a>
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">RFQ #{{ $rfq->id }} — {{ $rfq->listing->batch->material_type }}</h1>
                <p class="text-sm text-slate-600">
                    Buyer: {{ $rfq->buyer->name }} · Supplier: {{ $rfq->supplier->name }} · Status: <strong>{{ $rfq->status->value }}</strong>
                </p>
            </div>
            <div class="flex gap-2">
                @if ($rfq->conversation)
                    @can('view', $rfq->conversation)
                        <a href="{{ route('messages.show', $rfq->conversation) }}" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50">Open RFQ Chat</a>
                    @endcan
                @endif
                @if ($rfq->status === \App\Enums\RfqStatus::Open && auth()->user()->can('cancel', $rfq))
                    <form method="POST" action="{{ route('rfqs.cancel', $rfq->id) }}">
                        @csrf
                        <button type="submit" class="rounded border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-800">Cancel RFQ</button>
                    </form>
                @endif
            </div>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-3">
            <div><dt class="text-slate-500">Initial Request Qty</dt><dd>{{ $rfq->requested_quantity }} kg</dd></div>
            <div><dt class="text-slate-500">Initial Unit Price</dt><dd>BDT {{ $rfq->proposed_unit_price_bdt }}</dd></div>
            <div><dt class="text-slate-500">RFQ Expiry (Dhaka)</dt><dd>{{ \App\Support\DhakaTime::format($rfq->expires_at) }}</dd></div>
            <div class="sm:col-span-3"><dt class="text-slate-500">Delivery Address</dt><dd>{{ $rfq->delivery_address }}</dd></div>
            @if ($rfq->note)
                <div class="sm:col-span-3"><dt class="text-slate-500">Note</dt><dd class="whitespace-pre-line">{{ $rfq->note }}</dd></div>
            @endif
        </dl>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Quotation History</h2>
        <div class="mt-4 space-y-4">
            @foreach ($rfq->quotations as $quote)
                <div class="rounded border border-slate-200 p-4 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold">
                            Revision {{ $quote->revision }} · Status: <span class="uppercase">{{ $quote->status->value }}</span>
                        </p>
                        <span class="text-xs text-slate-500">Offered by {{ $quote->offeredBy->name }} at {{ \App\Support\DhakaTime::format($quote->created_at) }}</span>
                    </div>
                    <dl class="mt-2 grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                        <div><dt class="text-slate-500">Qty</dt><dd>{{ $quote->quantity }} kg</dd></div>
                        <div><dt class="text-slate-500">Unit Price</dt><dd>BDT {{ $quote->unit_price_bdt }}</dd></div>
                        <div><dt class="text-slate-500">Delivery Charge</dt><dd>BDT {{ $quote->delivery_charge_bdt }}</dd></div>
                        <div><dt class="text-slate-500">Quoted Total</dt><dd class="font-semibold">BDT {{ $quote->totalBdt() }}</dd></div>
                        <div><dt class="text-slate-500">Payment Terms</dt><dd>{{ $quote->payment_terms->value }}</dd></div>
                        <div><dt class="text-slate-500">Advance Required</dt><dd>BDT {{ $quote->advance_amount_bdt }}</dd></div>
                        <div><dt class="text-slate-500">Shipments</dt><dd>{{ $quote->planned_shipment_count }}</dd></div>
                        <div><dt class="text-slate-500">Offer Expiry</dt><dd>{{ \App\Support\DhakaTime::format($quote->expires_at) }}</dd></div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-600">Delivery Terms: {{ $quote->delivery_terms }}</p>
                    @if ($quote->order)
                        <a href="{{ route('orders.show', $quote->order) }}" class="mt-3 inline-block text-emerald-700 hover:underline">View Order #{{ $quote->order->id }}</a>
                    @elseif ($rfq->buyer_id === auth()->id() && auth()->user()->hasRole('bulk_buyer')
                        && $rfq->status === \App\Enums\RfqStatus::Open && now()->lt($rfq->expires_at)
                        && $quote->status === \App\Enums\QuotationStatus::Accepted && ! $quote->isExpired())
                        <form method="POST" action="{{ route('quotations.checkout', $quote) }}" class="mt-3">
                            @csrf
                            <button class="rounded bg-emerald-700 px-3 py-1.5 font-semibold text-white">Confirm Purchase &amp; Reserve Stock</button>
                        </form>
                    @endif
                    @if ($rfq->status === \App\Enums\RfqStatus::Open && now()->lt($rfq->expires_at)
                        && $quote->status === \App\Enums\QuotationStatus::Pending && ! $quote->isExpired())
                        @can('respond', [$rfq, $quote])
                            <div class="mt-3 flex gap-2">
                                <form method="POST" action="{{ route('quotations.accept', $quote->id) }}">
                                    @csrf
                                    <button type="submit" class="rounded bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white">Accept Terms</button>
                                </form>
                                <form method="POST" action="{{ route('quotations.reject', $quote->id) }}">
                                    @csrf
                                    <button type="submit" class="rounded border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-800">Reject Offer</button>
                                </form>
                            </div>
                        @endcan
                    @endif
                </div>
            @endforeach
        </div>
    </div>
    @can('revise', $rfq)
        @if ($rfq->status === \App\Enums\RfqStatus::Open && now()->lt($rfq->expires_at)
            && ! $rfq->quotations->contains(fn ($quote) => $quote->accepted_at !== null))
            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-slate-900">Revise Terms or Make a Counteroffer</h2>
                @include('rfqs.revision-form')
            </div>
        @endif
    @endcan
</div>
@endsection
