@extends('layouts.app')

@section('title', 'B2B Wholesale Marketplace')

@section('content')
<h1 class="text-3xl font-bold text-slate-900">B2B Wholesale Marketplace</h1>
<p class="mt-1 text-sm text-slate-600">Sold by the kilo in bulk. Send a request to negotiate price, quantity and delivery.</p>

@if ($listings->isEmpty())
    <p class="panel mt-6 p-8 text-center text-sm text-slate-600">No active wholesale listings are currently available.</p>
@else
    <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($listings as $listing)
            <article class="panel flex flex-col overflow-hidden">
                <x-swatch :color="$listing->batch->color" class="h-28" />
                <div class="flex flex-1 flex-col p-5">
                    <h2 class="text-lg font-semibold text-slate-900">{{ $listing->batch->material_type }}</h2>
                    <p class="text-sm text-slate-600">{{ $listing->batch->composition }} · {{ $listing->batch->color }} · {{ $listing->batch->condition }}</p>
                    <p class="mt-3 text-2xl font-bold text-emerald-800">BDT {{ $listing->unit_price_bdt }} <span class="text-sm font-medium text-slate-600">/ kg</span></p>
                    <dl class="mb-5 mt-3 space-y-1 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Available</dt><dd>{{ $listing->availableKg() }} kg</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Minimum order</dt><dd>{{ $listing->min_order_quantity }} kg</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Supplier</dt><dd class="text-right">{{ $listing->supplier->business_name ?? $listing->supplier->name }}</dd></div>
                    </dl>
                    @if ($listing->supplier->isBusinessVerified())
                        <p class="mb-4 text-sm font-semibold text-emerald-800">Verified supplier</p>
                    @endif
                    <a href="{{ route('wholesale.show', $listing->id) }}" class="btn mt-auto">Request a quote</a>
                </div>
            </article>
        @endforeach
    </div>
    <div class="mt-6">{{ $listings->links() }}</div>
@endif
@endsection
