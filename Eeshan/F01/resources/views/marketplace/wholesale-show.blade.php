@extends('layouts.app')

@section('title', 'Wholesale Listing #' . $listing->id)

@section('content')
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold text-slate-900">{{ $listing->batch->material_type }} (Wholesale #{{ $listing->id }})</h1>
                <span class="rounded bg-slate-100 px-2.5 py-1 text-xs font-semibold uppercase">{{ $listing->status->value }}</span>
            </div>
            <p class="mt-1 text-sm text-slate-600">
                Supplier: {{ $listing->supplier->business_name ?? $listing->supplier->name }}
                ({{ $listing->supplier->location ?? 'Bangladesh' }})
                @if ($listing->supplier->isBusinessVerified())
                    <span class="ml-2 rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Verified Identity (Document Reviewed)</span>
                @endif
            </p>
            <dl class="mt-4 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">Composition</dt><dd class="font-medium">{{ $listing->batch->composition }}</dd></div>
                <div><dt class="text-slate-500">Color</dt><dd class="font-medium">{{ $listing->batch->color }}</dd></div>
                <div><dt class="text-slate-500">Condition</dt><dd class="font-medium">{{ $listing->batch->condition }}</dd></div>
                <div><dt class="text-slate-500">Unit Price</dt><dd class="font-semibold text-emerald-800">BDT {{ $listing->unit_price_bdt }} / kg</dd></div>
                <div><dt class="text-slate-500">Available</dt><dd class="font-medium">{{ $listing->availableKg() }} kg</dd></div>
                <div><dt class="text-slate-500">Minimum Qty</dt><dd class="font-medium">{{ $listing->min_order_quantity }} kg</dd></div>
            </dl>
            <div class="mt-4 flex flex-wrap gap-3">
                @can('viewHistory', [\App\Models\QualityInspection::class, $listing->batch])
                    <a href="{{ route('quality.show', $listing->batch_id) }}" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50">
                    Quality History
                </a>
                @endcan
                @auth
                    @if(auth()->id() !== $listing->supplier_id)
                        <form method="POST" action="{{ route('messages.start-listing', $listing->id) }}">
                            @csrf
                            <button type="submit" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50">
                                Message Supplier
                            </button>
                        </form>
                    @endif
                @endauth
            </div>
        </div>

        @include('quality.latest')

        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-slate-900">Supplier Reviews</h2>
            @forelse ($reviews as $review)
                <div class="mt-3 border-t border-slate-100 pt-3 text-sm">
                    <p class="font-medium">{{ $review->buyer->name }} · Supplier {{ $review->supplier_rating }}/5 · Material {{ $review->material_rating }}/5</p>
                    <p class="mt-1 text-slate-700">{{ $review->body }}</p>
                </div>
            @empty
                <p class="mt-2 text-sm text-slate-500">No visible reviews for this supplier yet.</p>
            @endforelse
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Submit Request for Quotation (F06)</h2>
        @auth
            @if (auth()->user()->hasRole('bulk_buyer') && auth()->id() !== $listing->supplier_id && $listing->isAvailableForTrade())
                @include('rfqs.initial-offer')
            @elseif (! $listing->isAvailableForTrade())
                <p class="mt-3 text-sm text-slate-600">This listing is currently unavailable for a new offer.</p>
            @else
                <p class="mt-3 text-sm text-slate-600">Sign in with a bulk buyer role (not the listing supplier) to submit an RFQ.</p>
            @endif
        @else
            <p class="mt-3 text-sm text-slate-600"><a href="{{ route('login') }}" class="text-emerald-700 underline">Log in</a> as a bulk buyer to request a quotation.</p>
        @endauth
    </div>
</div>
@endsection
