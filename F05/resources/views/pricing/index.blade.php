@extends('layouts.app')

@section('title', 'Pricing & Price Trends')

@section('content')
<div class="space-y-6">
    @if (auth()->user()->hasRole('supplier'))
        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h1 class="text-xl font-bold text-slate-900">Cost-Based Pricing &amp; Margin Calculator (F05)</h1>
            <p class="mt-1 text-sm text-slate-600">Break-even from batch cost per sale unit; target gross margin <em>m</em> gives suggested price = cost / (1 − m), 0 &le; m &lt; 1.</p>

            @if ($calcError)
                <p class="mt-3 rounded bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $calcError }}</p>
            @endif

            <form method="GET" action="{{ route('pricing.index') }}" class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-5">
                <select name="batch_id" required class="rounded border border-slate-300 px-3 py-2">
                    <option value="">Select Batch</option>
                    @foreach ($batches as $b)
                        <option value="{{ $b->id }}" @selected(request('batch_id') == $b->id)>#{{ $b->id }} {{ $b->material_type }} (BDT {{ $b->cost_per_kg_bdt }}/kg)</option>
                    @endforeach
                </select>
                <select name="sale_unit" required class="rounded border border-slate-300 px-3 py-2">
                    @foreach ($saleUnits as $unit)
                        <option value="{{ $unit }}" @selected(request('sale_unit') === $unit)>{{ $unit }}</option>
                    @endforeach
                </select>
                <input type="number" step="0.001" name="kg_per_bundle" value="{{ request('kg_per_bundle') }}" placeholder="Kg/bundle (if bundle)" class="rounded border border-slate-300 px-3 py-2">
                <input type="number" step="0.01" name="target_margin" value="{{ request('target_margin', '0.20') }}" placeholder="Margin ratio (0..0.99)" required class="rounded border border-slate-300 px-3 py-2">
                <button type="submit" class="rounded bg-emerald-700 px-4 py-2 font-semibold text-white">Calculate</button>
            </form>

            @if ($suggestion)
                <div class="mt-4 rounded border border-emerald-200 bg-emerald-50 p-4 text-sm">
                    <p>Sale Unit: <strong>{{ $suggestion['sale_unit'] }}</strong> · Break-Even Cost: <strong>BDT {{ $suggestion['break_even_bdt'] }}</strong> · Target Margin: <strong>{{ $suggestion['target_margin'] }}</strong></p>
                    <p class="mt-1 text-lg font-bold text-emerald-900">Suggested Selling Price: BDT {{ $suggestion['suggested_price_bdt'] }} / {{ $suggestion['sale_unit'] }}</p>
                </div>
            @endif
        </div>
    @endif

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-xl font-bold text-slate-900">Historical Platform Price Trends (F05)</h2>
        <p class="mt-1 text-sm text-slate-600">Calculated strictly from completed order item snapshots, grouped by material, condition, sale unit, and month.</p>

        <form method="GET" action="{{ route('pricing.index') }}" class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-6">
            <input type="text" name="material_type" value="{{ $filters['material_type'] ?? '' }}" placeholder="Material" class="rounded border border-slate-300 px-3 py-1.5">
            <input type="text" name="condition" value="{{ $filters['condition'] ?? '' }}" placeholder="Condition" class="rounded border border-slate-300 px-3 py-1.5">
            <select name="sale_unit" class="rounded border border-slate-300 px-3 py-1.5">
                <option value="">All Units</option>
                <option value="kg" @selected(($filters['sale_unit'] ?? '') === 'kg')>kg</option>
                <option value="bundle" @selected(($filters['sale_unit'] ?? '') === 'bundle')>bundle</option>
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="rounded border border-slate-300 px-3 py-1.5">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="rounded border border-slate-300 px-3 py-1.5">
            <button type="submit" class="rounded bg-slate-800 px-4 py-1.5 font-semibold text-white">Filter Trends</button>
        </form>

        @if (empty($trends))
            <p class="mt-4 text-sm text-slate-600">Insufficient completed transaction data for the selected filters.</p>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Period</th>
                            <th class="px-3 py-2">Material</th>
                            <th class="px-3 py-2">Condition</th>
                            <th class="px-3 py-2">Unit</th>
                            <th class="px-3 py-2">Sample Size</th>
                            <th class="px-3 py-2">Avg Price (BDT)</th>
                            <th class="px-3 py-2">Min / Max (BDT)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($trends as $t)
                            <tr>
                                <td class="px-3 py-2">{{ $t['period'] }}</td>
                                <td class="px-3 py-2">{{ $t['material_type'] }}</td>
                                <td class="px-3 py-2">{{ $t['condition'] }}</td>
                                <td class="px-3 py-2">{{ $t['kg_per_bundle'] === null ? 'kg' : $t['kg_per_bundle'].' kg/bundle' }}</td>
                                <td class="px-3 py-2">{{ $t['sample_size'] }}</td>
                                <td class="px-3 py-2 font-semibold">{{ $t['avg_price_bdt'] }}</td>
                                <td class="px-3 py-2">{{ $t['min_price_bdt'] }} / {{ $t['max_price_bdt'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
