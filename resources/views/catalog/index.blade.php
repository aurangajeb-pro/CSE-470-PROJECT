@extends('layouts.app')

@section('title', 'Catalog & Search')

@section('content')
@php
    $more = ['material_type' => 'Material type', 'composition' => 'Composition', 'color' => 'Color', 'condition' => 'Condition', 'location' => 'Supplier location', 'quality_grade' => 'Quality grade'];
    $moreOpen = collect($filters)->only([...array_keys($more), 'min_price', 'max_price'])->filter()->isNotEmpty();
@endphp
<section class="overflow-hidden rounded-lg bg-emerald-900 text-white">
    <div class="grid lg:grid-cols-[1fr_20rem]">
        <div class="p-6 sm:p-8">
            <h1 class="text-3xl font-bold sm:text-4xl">Jhut Material Catalog</h1>
            <p class="mt-2 text-emerald-100">Garment offcuts from suppliers across Bangladesh, by the bundle or by the tonne.</p>
            <form method="GET" action="{{ route('catalog.index') }}" class="mt-6">
                <div class="flex flex-wrap gap-2">
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search cotton, denim, fleece" aria-label="Search" class="min-w-0 flex-[1_1_14rem]">
                    <select name="channel" aria-label="Channel" class="flex-[0_1_11rem]">
                        <option value="">All channels</option>
                        <option value="b2b" @selected(($filters['channel'] ?? '') === 'b2b')>B2B Wholesale</option>
                        <option value="b2c" @selected(($filters['channel'] ?? '') === 'b2c')>B2C Small Lots</option>
                    </select>
                    <button type="submit" class="rounded bg-white px-6 text-emerald-900">Search</button>
                </div>
                <details class="mt-3" @if($moreOpen) open @endif>
                    <summary class="inline-block py-1 text-sm font-semibold underline underline-offset-4">More filters</summary>
                    <div class="mt-3 grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                        @foreach ($more as $name => $label)
                            <label>{{ $label }}<input type="text" name="{{ $name }}" value="{{ $filters[$name] ?? '' }}"></label>
                        @endforeach
                        <label>Lowest price (BDT)<input type="number" step="0.01" name="min_price" value="{{ $filters['min_price'] ?? '' }}"></label>
                        <label>Highest price (BDT)<input type="number" step="0.01" name="max_price" value="{{ $filters['max_price'] ?? '' }}"></label>
                    </div>
                    <a href="{{ route('catalog.index') }}" class="mt-3 inline-block text-sm underline underline-offset-4">Clear filters</a>
                </details>
            </form>
        </div>
        <div class="hidden grid-cols-3 lg:grid" aria-hidden="true">
            <x-swatch color="indigo" class="row-span-2" /><x-swatch color="cream" /><x-swatch color="red" />
            <x-swatch color="yellow" class="col-span-2" /><x-swatch color="olive" class="col-span-2" /><x-swatch color="blue" />
        </div>
    </div>
</section>

@if ($listings->isEmpty())
    <p class="panel mt-6 p-8 text-center text-sm text-slate-600">No active listings matched your selected filters. Try clearing one or more filters.</p>
@else
    <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($listings as $listing)
            @php
                $inspection = $listing->batch->latestQualityInspection;
                $isWholesale = $listing->channel === \App\Enums\Channel::B2b;
                $route = $isWholesale ? route('wholesale.show', $listing->id) : route('small-lots.show', $listing->id);
            @endphp
            <article class="panel flex flex-col overflow-hidden">
                <div class="relative">
                    <x-swatch :color="$listing->batch->color" class="h-32" />
                    <span class="absolute left-3 top-3 rounded bg-white px-2.5 py-0.5 text-xs font-semibold text-slate-800">{{ $isWholesale ? 'Wholesale' : 'Small lot' }}</span>
                </div>
                <div class="flex flex-1 flex-col p-5">
                    <h2 class="text-lg font-semibold text-slate-900"><a href="{{ $route }}" class="hover:text-emerald-700 hover:underline">{{ $listing->batch->material_type }}</a></h2>
                    <p class="text-sm text-slate-600">{{ $listing->batch->composition }} · {{ $listing->batch->color }} · {{ $listing->batch->condition }}</p>
                    <p class="mt-3 text-2xl font-bold text-emerald-800">BDT {{ $listing->unit_price_bdt }} <span class="text-sm font-medium text-slate-600">/ {{ $listing->sale_unit->value }}@if ($listing->kg_per_bundle) of {{ $listing->kg_per_bundle }} kg @endif</span></p>
                    <dl class="mb-5 mt-3 space-y-1 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Available</dt><dd>{{ $listing->availableSaleQuantity() }} {{ $listing->sale_unit->value }}@if ($listing->kg_per_bundle) ({{ $listing->availableKg() }} kg) @endif</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Minimum order</dt><dd>{{ $listing->min_order_quantity }} {{ $listing->sale_unit->value }}</dd></div>
                        @if ($inspection)
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">Quality</dt><dd class="text-right">{{ $inspection->grade }} ({{ $inspection->fabric_type }})</dd></div>
                        @endif
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Supplier</dt><dd class="text-right">{{ $listing->supplier->business_name ?? $listing->supplier->name }}, {{ $listing->supplier->location ?? 'Bangladesh' }}</dd></div>
                    </dl>
                    @if ($listing->supplier->isBusinessVerified())
                        <p class="mb-4 text-sm font-semibold text-emerald-800">Verified supplier</p>
                    @endif
                    <a href="{{ $route }}" class="btn mt-auto">View details</a>
                </div>
            </article>
        @endforeach
    </div>
    <div class="mt-6">{{ $listings->links() }}</div>
@endif
@endsection
