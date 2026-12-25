@extends('layouts.app')

@section('title', 'B2B Wholesale Marketplace')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">B2B Wholesale Marketplace (F01)</h1>
            <p class="text-sm text-slate-600">Active wholesale kg listings eligible for formal RFQ &amp; quotation negotiation.</p>
        </div>
    </div>

    @if ($listings->isEmpty())
        <div class="rounded-lg border border-slate-200 bg-white p-8 text-center text-sm text-slate-600">
            No active wholesale listings are currently available.
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach ($listings as $listing)
                <div class="rounded-lg border border-slate-200 bg-white p-5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-500">Listing #{{ $listing->id }}</span>
                        @if ($listing->supplier->isBusinessVerified())
                            <span class="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800">Verified Identity</span>
                        @endif
                    </div>
                    <h2 class="mt-2 text-lg font-semibold text-slate-900">{{ $listing->batch->material_type }}</h2>
                    <p class="text-xs text-slate-600">{{ $listing->batch->composition }} · {{ $listing->batch->color }} · {{ $listing->batch->condition }}</p>
                    <dl class="mt-3 space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Supplier</dt><dd>{{ $listing->supplier->business_name ?? $listing->supplier->name }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Reference Price</dt><dd class="font-semibold">BDT {{ $listing->unit_price_bdt }} / kg</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Available</dt><dd>{{ $listing->availableKg() }} kg</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Min Order</dt><dd>{{ $listing->min_order_quantity }} kg</dd></div>
                    </dl>
                    <div class="mt-4">
                        <a href="{{ route('wholesale.show', $listing->id) }}" class="inline-block rounded bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">
                            Inspect Terms &amp; Request Quote
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
        <div>{{ $listings->links() }}</div>
    @endif
</div>
@endsection
