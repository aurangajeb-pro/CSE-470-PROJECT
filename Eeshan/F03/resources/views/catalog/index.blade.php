@extends('layouts.app')

@section('title', 'Catalog & Search')

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Jhut Material Catalog (F03)</h1>
        <form method="GET" action="{{ route('catalog.index') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-5">
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search keyword..." class="rounded border border-slate-300 px-3 py-2 text-sm">
            <select name="channel" class="rounded border border-slate-300 px-3 py-2 text-sm">
                <option value="">All Channels</option>
                <option value="b2b" @selected(($filters['channel'] ?? '') === 'b2b')>B2B Wholesale</option>
                <option value="b2c" @selected(($filters['channel'] ?? '') === 'b2c')>B2C Small Lots</option>
            </select>
            <input type="text" name="material_type" value="{{ $filters['material_type'] ?? '' }}" placeholder="Material type" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <input type="text" name="composition" value="{{ $filters['composition'] ?? '' }}" placeholder="Composition" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <input type="text" name="color" value="{{ $filters['color'] ?? '' }}" placeholder="Color" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <input type="text" name="condition" value="{{ $filters['condition'] ?? '' }}" placeholder="Condition" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <input type="text" name="location" value="{{ $filters['location'] ?? '' }}" placeholder="Supplier location" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <input type="text" name="quality_grade" value="{{ $filters['quality_grade'] ?? '' }}" placeholder="Quality grade" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <input type="number" step="0.01" name="min_price" value="{{ $filters['min_price'] ?? '' }}" placeholder="Min BDT" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <div class="flex gap-2">
                <input type="number" step="0.01" name="max_price" value="{{ $filters['max_price'] ?? '' }}" placeholder="Max BDT" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <button type="submit" class="rounded bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Filter</button>
            </div>
        </form>
    </div>

    @if ($listings->isEmpty())
        <div class="rounded-lg border border-slate-200 bg-white p-8 text-center text-sm text-slate-600">
            No active listings matched your selected filters. Try clearing one or more filters.
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach ($listings as $listing)
                @php
                    $inspection = $listing->batch->latestQualityInspection;
                    $route = $listing->channel === \App\Enums\Channel::B2b
                        ? route('wholesale.show', $listing->id)
                        : route('small-lots.show', $listing->id);
                @endphp
                <div class="flex flex-col justify-between rounded-lg border border-slate-200 bg-white p-5">
                    <div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="rounded bg-slate-100 px-2 py-0.5 font-semibold uppercase">{{ $listing->channel->value }}</span>
                            @if ($listing->supplier->isBusinessVerified())
                                <span class="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800">Verified Identity</span>
                            @endif
                        </div>
                        <h2 class="mt-2 text-lg font-semibold text-slate-900">
                            <a href="{{ $route }}" class="hover:text-emerald-700">{{ $listing->batch->material_type }}</a>
                        </h2>
                        <p class="text-xs text-slate-600">{{ $listing->batch->composition }} · {{ $listing->batch->color }} · {{ $listing->batch->condition }}</p>
                        <p class="mt-2 text-sm font-semibold text-emerald-800">
                            BDT {{ $listing->unit_price_bdt }} / {{ $listing->sale_unit->value }}
                            @if ($listing->kg_per_bundle)
                                <span class="text-xs font-normal text-slate-500">({{ $listing->kg_per_bundle }} kg/bundle)</span>
                            @endif
                        </p>
                        <p class="text-xs text-slate-600">Available: {{ $listing->availableSaleQuantity() }} {{ $listing->sale_unit->value }} ({{ $listing->availableKg() }} kg)</p>
                        <p class="text-xs text-slate-600">Min order: {{ $listing->min_order_quantity }} {{ $listing->sale_unit->value }}</p>
                        <p class="mt-1 text-xs text-slate-500">Supplier: {{ $listing->supplier->business_name ?? $listing->supplier->name }} ({{ $listing->supplier->location ?? 'Bangladesh' }})</p>
                        @if ($inspection)
                            <p class="mt-1 text-xs text-slate-600">Latest Quality Grade: {{ $inspection->grade }} ({{ $inspection->fabric_type }})</p>
                        @endif
                    </div>
                    <div class="mt-4">
                        <a href="{{ $route }}" class="inline-block rounded bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">
                            View Details
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
        <div>{{ $listings->links() }}</div>
    @endif
</div>
@endsection
