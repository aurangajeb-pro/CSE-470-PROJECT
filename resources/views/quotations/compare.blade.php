@extends('layouts.app')

@section('title', 'Compare Accepted Offers')

@section('content')
<div class="panel p-6">
    <a href="{{ route('rfqs.index') }}" class="mb-3 inline-block text-sm font-medium text-emerald-700 hover:underline">Back to RFQs</a>
    <h1 class="text-xl font-bold text-slate-900">Compare Accepted Quotations</h1>
    <p class="mt-1 text-sm text-slate-600">Compare your accepted, unexpired quotations. Accepted terms are frozen. Availability reflects current stock.</p>

    @if ($acceptedOffers->isEmpty())
        <p class="mt-4 text-sm text-slate-600">You have no accepted, unexpired quotations.</p>
    @else
        <div class="mt-4 overflow-x-auto" tabindex="0" role="region" aria-label="Accepted quotation comparison">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-2">RFQ / Rev</th>
                        <th scope="col" class="px-3 py-2">Supplier</th>
                        <th scope="col" class="px-3 py-2">Material</th>
                        <th scope="col" class="px-3 py-2">Qty (kg)</th>
                        <th scope="col" class="px-3 py-2">Unit Price</th>
                        <th scope="col" class="px-3 py-2">Delivery</th>
                        <th scope="col" class="px-3 py-2">Total (BDT)</th>
                        <th scope="col" class="px-3 py-2">Payment / Shipments</th>
                        <th scope="col" class="px-3 py-2">Expires (Dhaka)</th>
                        <th scope="col" class="px-3 py-2">Availability</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($acceptedOffers as $quote)
                        @php $rfq = $quote->rfq; @endphp
                        <tr>
                            <td class="px-3 py-2"><a href="{{ route('rfqs.show', $rfq->id) }}" class="text-emerald-700 hover:underline">#{{ $rfq->id }} (Rev {{ $quote->revision }})</a></td>
                            <td class="px-3 py-2">
                                {{ $rfq->supplier->business_name ?? $rfq->supplier->name }}
                            </td>
                            <td class="px-3 py-2">
                                {{ $rfq->listing->batch->material_type }} ({{ $rfq->listing->batch->condition }})
                            </td>
                            <td class="px-3 py-2">{{ $quote->quantity }}</td>
                            <td class="px-3 py-2">BDT {{ $quote->unit_price_bdt }}</td>
                            <td class="px-3 py-2">BDT {{ $quote->delivery_charge_bdt }} <span class="block text-xs text-slate-500">{{ $quote->delivery_terms }}</span></td>
                            <td class="px-3 py-2 font-semibold">BDT {{ $quote->totalBdt() }}</td>
                            <td class="px-3 py-2">{{ $quote->payment_terms->value }} (Adv: {{ $quote->advance_amount_bdt }}) · {{ $quote->planned_shipment_count }} slot(s)</td>
                            <td class="px-3 py-2">{{ \App\Support\DhakaTime::format($quote->expires_at) }}</td>
                            <td class="px-3 py-2">
                                @if ($rfq->listing->isAvailableForTrade() && \App\Support\Decimal::comp($rfq->listing->availableKg(), $quote->quantity) >= 0)
                                    <form method="POST" action="{{ route('quotations.checkout', $quote) }}">
                                        @csrf
                                        <button class="btn">Confirm &amp; Buy</button>
                                    </form>
                                @else
                                    <span class="text-slate-600">Listing or offered quantity unavailable</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
