@extends('layouts.app')

@section('title', 'Textile Recirculation Analytics')

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Textile Recirculation &amp; Sustainability Analytics (F13)</h1>
        <p class="mt-1 text-xs text-slate-600">{{ $summary['calculation_basis'] }}</p>

        <form method="GET" action="{{ route('analytics.recirculation') }}" class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-4">
            <select name="channel" class="rounded border border-slate-300 px-3 py-1.5">
                <option value="">All Channels</option>
                <option value="b2b" @selected(($filters['channel'] ?? '') === 'b2b')>B2B</option>
                <option value="b2c" @selected(($filters['channel'] ?? '') === 'b2c')>B2C</option>
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="rounded border border-slate-300 px-3 py-1.5">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="rounded border border-slate-300 px-3 py-1.5">
            <button type="submit" class="rounded bg-emerald-700 px-4 py-1.5 font-semibold text-white">Filter</button>
        </form>

        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="rounded border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Total Net Recirculated Mass (kg)</p>
                <p class="text-2xl font-bold text-emerald-800">{{ $summary['total_net_kg'] }} kg</p>
            </div>
            <div class="rounded border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Total Net Recovered Material Value (BDT)</p>
                <p class="text-2xl font-bold">BDT {{ $summary['total_net_recovered_value_bdt'] }}</p>
            </div>
        </div>

        <div class="mt-6 max-w-2xl">
            <canvas data-chart-config='@json($chartConfig)'></canvas>
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Material</th>
                        <th class="px-3 py-2">Sale Unit</th>
                        <th class="px-3 py-2">Sold Qty</th>
                        <th class="px-3 py-2">Returned Qty</th>
                        <th class="px-3 py-2">Net Qty</th>
                        <th class="px-3 py-2">Net Mass (kg)</th>
                        <th class="px-3 py-2">Net Value (BDT)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($summary['groups'] as $g)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $g['material_type'] }}</td>
                            <td class="px-3 py-2">{{ $g['kg_per_bundle'] === null ? 'kg' : $g['kg_per_bundle'].' kg/bundle' }}</td>
                            <td class="px-3 py-2">{{ $g['sold_quantity'] }}</td>
                            <td class="px-3 py-2">{{ $g['returned_quantity'] }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $g['net_quantity'] }} {{ $g['sale_unit'] }}</td>
                            <td class="px-3 py-2">{{ $g['net_kg'] }} kg</td>
                            <td class="px-3 py-2">BDT {{ $g['net_recovered_value_bdt'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
