@extends('layouts.app')

@section('title', 'B2C Small-Lot Marketplace')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">B2C Small-Lot Marketplace (F02)</h1>
        <p class="text-sm text-slate-600">Direct fixed-price small lots sold by kg or whole bundles without an RFQ.</p>
    </div>

    @if ($listings->isEmpty())
        <div class="rounded-lg border border-slate-200 bg-white p-8 text-center text-sm text-slate-600">
            No active small-lot listings available right now.
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach ($listings as $listing)
                <div class="rounded-lg border border-slate-200 bg-white p-5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-500">Lot #{{ $listing->id }}</span>
                        <span class="rounded bg-slate-100 px-2 py-0.5 font-semibold uppercase">{{ $listing->sale_unit->value }}</span>
                    </div>
                    <h2 class="mt-2 text-lg font-semibold text-slate-900">{{ $listing->batch->material_type }}</h2>
                    <p class="text-xs text-slate-600">{{ $listing->batch->composition }} · {{ $listing->batch->color }} · {{ $listing->batch->condition }}</p>
                    <dl class="mt-3 space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Price</dt><dd class="font-semibold">BDT {{ $listing->unit_price_bdt }} / {{ $listing->sale_unit->value }}</dd></div>
                        @if ($listing->kg_per_bundle)
                            <div class="flex justify-between"><dt class="text-slate-500">Bundle Size</dt><dd>{{ $listing->kg_per_bundle }} kg/bundle</dd></div>
                        @endif
                        <div class="flex justify-between"><dt class="text-slate-500">Available</dt><dd>{{ $listing->availableSaleQuantity() }} {{ $listing->sale_unit->value }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Min Order</dt><dd>{{ $listing->min_order_quantity }} {{ $listing->sale_unit->value }}</dd></div>
                    </dl>
                    <div class="mt-4">
                        <a href="{{ route('small-lots.show', $listing->id) }}" class="inline-block rounded bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">
                            Buy Directly
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
        <div>{{ $listings->links() }}</div>
    @endif
</div>
@endsection
