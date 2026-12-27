@extends('layouts.app')

@section('title', 'Small-Lot #' . $listing->id)

@section('content')
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h1 class="text-2xl font-bold text-slate-900">{{ $listing->batch->material_type }} (Small Lot #{{ $listing->id }})</h1>
            <p class="mt-1 text-sm text-slate-600">
                Supplier: {{ $listing->supplier->business_name ?? $listing->supplier->name }}
                @if ($listing->supplier->isBusinessVerified())
                    <span class="ml-2 rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Verified Identity</span>
                @endif
            </p>
            <dl class="mt-4 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">Sale Unit</dt><dd class="font-medium uppercase">{{ $listing->sale_unit->value }}</dd></div>
                @if ($listing->kg_per_bundle)
                    <div><dt class="text-slate-500">Kg / Bundle</dt><dd class="font-medium">{{ $listing->kg_per_bundle }} kg</dd></div>
                @endif
                <div><dt class="text-slate-500">Price</dt><dd class="font-semibold text-emerald-800">BDT {{ $listing->unit_price_bdt }} / {{ $listing->sale_unit->value }}</dd></div>
                <div><dt class="text-slate-500">Available</dt><dd class="font-medium">{{ $listing->availableSaleQuantity() }} {{ $listing->sale_unit->value }} ({{ $listing->availableKg() }} kg)</dd></div>
                <div><dt class="text-slate-500">Minimum Order</dt><dd class="font-medium">{{ $listing->min_order_quantity }} {{ $listing->sale_unit->value }}</dd></div>
            </dl>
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
                <p class="mt-2 text-sm text-slate-500">No reviews yet.</p>
            @endforelse
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Direct B2C Checkout (F02)</h2>
        <p class="mt-1 text-xs text-slate-600">Full advance payment required before dispatch. Displayed delivery fee: BDT {{ config('jhutledger.b2c_default_delivery_charge_bdt', '0.00') }}.</p>
        @auth
            @if (auth()->user()->hasRole('small_lot_buyer') && auth()->id() !== $listing->supplier_id && $listing->isAvailableForTrade())
                <form method="POST" action="{{ route('small-lots.checkout') }}" class="mt-4 space-y-4 text-sm">
                    @csrf
                    <input type="hidden" name="listing_id" value="{{ $listing->id }}">
                    <input type="hidden" name="expected_price" value="{{ $listing->unit_price_bdt }}">
                    <input type="hidden" name="checkout_key" value="{{ old('checkout_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <div>
                        <label class="block font-medium text-slate-700">
                            Quantity ({{ $listing->sale_unit->value }}{{ $listing->sale_unit === \App\Enums\SaleUnit::Bundle ? ', whole numbers only' : '' }})
                        </label>
                        <input type="number" step="{{ $listing->sale_unit === \App\Enums\SaleUnit::Bundle ? '1' : '0.001' }}"
                            name="quantity" value="{{ old('quantity', $listing->min_order_quantity) }}" required
                            class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700">Delivery Address</label>
                        <textarea name="delivery_address" rows="3" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">{{ old('delivery_address', auth()->user()->location) }}</textarea>
                    </div>
                    <button type="submit" class="w-full rounded bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">
                        Confirm Direct Order
                    </button>
                </form>
            @elseif (! $listing->isAvailableForTrade())
                <p class="mt-3 text-sm text-slate-600">This listing is currently unavailable for checkout.</p>
            @else
                <p class="mt-3 text-sm text-slate-600">Sign in with a small-lot buyer account (not the seller) to purchase directly.</p>
            @endif
        @else
            <p class="mt-3 text-sm text-slate-600"><a href="{{ route('login') }}" class="text-emerald-700 underline">Log in</a> as a small-lot buyer to buy directly.</p>
        @endauth
    </div>
</div>
@endsection
