@extends('layouts.app')

@section('title', 'Batches & Listings')

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h1 class="text-lg font-bold text-slate-900">Record New Batch</h1>
            <form method="POST" action="{{ route('supplier.batches.store') }}" class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                @csrf
                <div>
                    <label class="block font-medium text-slate-700">Material Type</label>
                    <input type="text" name="material_type" value="{{ old('material_type') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Composition</label>
                    <input type="text" name="composition" value="{{ old('composition') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Color</label>
                    <input type="text" name="color" value="{{ old('color') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Condition</label>
                    <input type="text" name="condition" value="{{ old('condition') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Cost per kg (BDT)</label>
                    <input type="number" step="0.01" name="cost_per_kg_bdt" value="{{ old('cost_per_kg_bdt') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Initial On-Hand (kg)</label>
                    <input type="number" step="0.001" name="on_hand_kg" value="{{ old('on_hand_kg') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">Create Batch</button>
                </div>
            </form>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-bold text-slate-900">Publish Listing from Batch</h2>
            <form method="POST" action="{{ route('supplier.listings.store') }}" class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                @csrf
                <div class="sm:col-span-2">
                    <label class="block font-medium text-slate-700">Batch</label>
                    <select name="batch_id" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                        @foreach ($batches as $batch)
                            @if ($batch->status === \App\Enums\RecordStatus::Active)
                                <option value="{{ $batch->id }}">#{{ $batch->id }} {{ $batch->material_type }} (Unallocated: {{ $batch->unallocatedKg() }} kg)</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Channel</label>
                    <select name="channel" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                        <option value="b2b">B2B Wholesale (kg only)</option>
                        <option value="b2c">B2C Small Lot (kg or bundle)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Sale Unit</label>
                    <select name="sale_unit" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                        <option value="kg">kg</option>
                        <option value="bundle">bundle (B2C only)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Kg per Bundle (if bundle)</label>
                    <input type="number" step="0.001" name="kg_per_bundle" value="{{ old('kg_per_bundle') }}" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Unit Price (BDT)</label>
                    <input type="number" step="0.01" name="unit_price_bdt" value="{{ old('unit_price_bdt') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Min Order Quantity</label>
                    <input type="number" step="0.001" name="min_order_quantity" value="{{ old('min_order_quantity', '1.000') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Allocated Stock (kg)</label>
                    <input type="number" step="0.001" name="allocated_kg" value="{{ old('allocated_kg') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">Publish Listing</button>
                </div>
            </form>
        </div>
    </div>

    <div class="space-y-4">
        @foreach ($batches as $batch)
            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">
                            Batch #{{ $batch->id }}: {{ $batch->material_type }} ({{ $batch->status->value }})
                        </h3>
                        <p class="text-xs text-slate-600">
                            {{ $batch->composition }} · {{ $batch->color }} · {{ $batch->condition }} · Cost: BDT {{ $batch->cost_per_kg_bdt }}/kg
                        </p>
                        <p class="mt-1 text-sm font-medium">
                            On Hand: {{ $batch->on_hand_kg }} kg · Allocated: {{ $batch->allocatedKg() }} kg · Unallocated: {{ $batch->unallocatedKg() }} kg
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <a href="{{ route('quality.show', $batch->id) }}" class="rounded border border-slate-300 px-3 py-1.5 font-medium hover:bg-slate-50">Quality Records</a>
                        @if ($batch->status === \App\Enums\RecordStatus::Active)
                            <form method="POST" action="{{ route('supplier.batches.archive', $batch->id) }}">
                                @csrf
                                <button type="submit" class="rounded border border-amber-300 bg-amber-50 px-3 py-1.5 font-medium text-amber-900">Archive Batch</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($batch->status === \App\Enums\RecordStatus::Active)
                    <form method="POST" action="{{ route('supplier.batches.adjust', $batch->id) }}" class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 text-xs">
                        @csrf
                        <select name="direction" class="rounded border border-slate-300 px-2 py-1">
                            <option value="adjust_in">Adjust In (+kg)</option>
                            <option value="adjust_out">Adjust Out (-kg)</option>
                        </select>
                        <input type="number" step="0.001" name="quantity_kg" placeholder="kg" required class="w-24 rounded border border-slate-300 px-2 py-1">
                        <input type="text" name="reason" placeholder="Adjustment reason" required class="w-56 rounded border border-slate-300 px-2 py-1">
                        <button type="submit" class="rounded bg-slate-800 px-3 py-1 font-medium text-white">Adjust Batch Stock</button>
                    </form>
                @endif

                @if ($batch->listings->isNotEmpty())
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-left uppercase text-slate-500">
                                <tr>
                                    <th class="px-2 py-1.5">Listing</th>
                                    <th class="px-2 py-1.5">Channel / Unit</th>
                                    <th class="px-2 py-1.5">Price</th>
                                    <th class="px-2 py-1.5">Allocated / Reserved / Avail</th>
                                    <th class="px-2 py-1.5">Status</th>
                                    <th class="px-2 py-1.5">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($batch->listings as $listing)
                                    <tr>
                                        <td class="px-2 py-2 font-medium">#{{ $listing->id }}</td>
                                        <td class="px-2 py-2">{{ strtoupper($listing->channel->value) }} / {{ $listing->sale_unit->value }}</td>
                                        <td class="px-2 py-2">BDT {{ $listing->unit_price_bdt }}</td>
                                        <td class="px-2 py-2">{{ $listing->allocated_kg }} / {{ $listing->reserved_kg }} / {{ $listing->availableKg() }} kg</td>
                                        <td class="px-2 py-2"><x-status :value="$listing->status->value" /></td>
                                        <td class="px-2 py-2">
                                            @if ($listing->status === \App\Enums\RecordStatus::Active)
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <form method="POST" action="{{ route('supplier.listings.adjust', $listing->id) }}" class="flex items-center gap-1">
                                                        @csrf
                                                        <input type="number" step="0.001" name="delta_kg" placeholder="+/- kg" required class="w-20 rounded border border-slate-300 px-1.5 py-0.5">
                                                        <input type="text" name="reason" placeholder="Reason" required class="w-28 rounded border border-slate-300 px-1.5 py-0.5">
                                                        <button type="submit" class="rounded bg-slate-700 px-2 py-0.5 text-white">Update</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('supplier.listings.archive', $listing->id) }}">
                                                        @csrf
                                                        <button type="submit" class="rounded border border-amber-300 px-2 py-0.5 text-amber-900">Archive</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('supplier.listings.reprice', $listing) }}">
                                                        @csrf
                                                        <label>New price (BDT) <input type="number" name="unit_price_bdt" min="0.01" step="0.01" value="{{ $listing->unit_price_bdt }}" required></label>
                                                        <button type="submit">Update Price</button>
                                                    </form>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
