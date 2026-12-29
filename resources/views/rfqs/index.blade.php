@extends('layouts.app')

@section('title', 'RFQs')

@section('content')
<div class="space-y-6">
    @can('create', \App\Models\Rfq::class)
        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-slate-900">Submit Request for Quotation</h2>
            @if ($listings->isEmpty())
                <p class="mt-3 text-sm text-slate-600">No wholesale listings are available for a new RFQ.</p>
            @else
                <form method="GET" action="{{ route('rfqs.index') }}" class="mt-3 flex flex-wrap items-end gap-3 text-sm">
                    <div>
                        <label for="rfq-listing" class="block font-medium text-slate-700">Wholesale listing</label>
                        <select id="rfq-listing" name="listing_id" required class="mt-1 rounded border border-slate-300 px-3 py-1.5">
                            <option value="">Select a listing</option>
                            @foreach ($listings as $option)
                                <option value="{{ $option->id }}" @selected($listing?->is($option))>
                                    #{{ $option->id }} · {{ $option->batch->material_type }} · {{ $option->supplier->name }} · BDT {{ $option->unit_price_bdt }}/kg
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="rounded border border-slate-300 px-3 py-1.5 font-medium hover:bg-slate-50">Use listing</button>
                </form>
                @if ($listing)
                <form method="POST" action="{{ route('messages.start-listing', $listing) }}" class="mt-3">
                    @csrf
                    <button class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">Message Supplier</button>
                </form>
                    @include('rfqs.initial-offer')
                @endif
            @endif
        </div>
    @endcan

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-bold text-slate-900">Requests for Quotation</h1>
            @can('create', \App\Models\Rfq::class)
                <a href="{{ route('quotations.compare') }}" class="rounded bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">
                    Compare Accepted Offers
                </a>
            @endcan
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">RFQ</th>
                        <th class="px-3 py-2">Material</th>
                        <th class="px-3 py-2">Buyer</th>
                        <th class="px-3 py-2">Supplier</th>
                        <th class="px-3 py-2">Qty (kg)</th>
                        <th class="px-3 py-2">Proposed Price</th>
                        <th class="px-3 py-2">Expires (Dhaka)</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Active Quote</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rfqs as $rfq)
                        <tr>
                            <td class="px-3 py-2 font-medium"><a href="{{ route('rfqs.show', $rfq->id) }}" class="text-emerald-700 hover:underline">#{{ $rfq->id }}</a></td>
                            <td class="px-3 py-2">{{ $rfq->listing->batch->material_type }}</td>
                            <td class="px-3 py-2">{{ $rfq->buyer->name }}</td>
                            <td class="px-3 py-2">{{ $rfq->supplier->name }}</td>
                            <td class="px-3 py-2">{{ $rfq->requested_quantity }}</td>
                            <td class="px-3 py-2">BDT {{ $rfq->proposed_unit_price_bdt }}</td>
                            <td class="px-3 py-2">{{ \App\Support\DhakaTime::format($rfq->expires_at) }}</td>
                            <td class="px-3 py-2">{{ $rfq->status->value }}</td>
                            <td class="px-3 py-2">
                                @if ($rfq->activeQuotation)
                                    Rev {{ $rfq->activeQuotation->revision }} ({{ $rfq->activeQuotation->status->value }})
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-3 py-4 text-slate-600">No requests for quotation yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rfqs->links() }}</div>
    </div>
</div>
@endsection
