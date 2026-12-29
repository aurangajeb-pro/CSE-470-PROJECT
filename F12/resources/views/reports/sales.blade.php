@extends('layouts.app')

@section('title', 'Sales, Revenue & Profit Report')

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">Sales, Revenue &amp; Gross Profit Report (F12)</h1>
                <p class="text-xs text-slate-500">Generated on demand: {{ $report['generated_at'] }}. Bangladesh dates apply to sale completion and physical return receipt. Net totals include only fulfilled material and subtract physical returns. Gross profit uses the cost of fulfilled goods and excludes delivery charges.</p>
            </div>
            <a href="{{ route('reports.sales', array_merge($filters, ['export' => 'csv'])) }}"
                class="rounded bg-slate-800 px-3 py-2 text-xs font-semibold text-white">Export CSV</a>
        </div>

        <form method="GET" action="{{ route('reports.sales') }}" class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-4">
            <select name="channel" class="rounded border border-slate-300 px-3 py-1.5">
                <option value="">All Channels</option>
                <option value="b2b" @selected(($filters['channel'] ?? '') === 'b2b')>B2B</option>
                <option value="b2c" @selected(($filters['channel'] ?? '') === 'b2c')>B2C</option>
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="rounded border border-slate-300 px-3 py-1.5">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="rounded border border-slate-300 px-3 py-1.5">
            <button type="submit" class="rounded bg-emerald-700 px-4 py-1.5 font-semibold text-white">Generate</button>
        </form>

        <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Completed / Returned</p><p class="text-lg font-bold">{{ $report['summary']['completed_orders'] }} / {{ $report['summary']['returned_orders'] }}</p></div>
            <div class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Net Revenue (BDT)</p><p class="text-lg font-bold">{{ $report['summary']['net_revenue_bdt'] }}</p></div>
            <div class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Net Gross Profit (BDT)</p><p class="text-lg font-bold text-emerald-800">{{ $report['summary']['net_gross_profit_bdt'] }}</p></div>
            <div class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Net Quantity (kg)</p><p class="text-lg font-bold">{{ $report['summary']['net_kg'] }}</p></div>
        </div>

        <div class="mt-6 max-w-2xl">
            <canvas data-chart-config='@json($chartConfig)'></canvas>
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left uppercase text-slate-500">
                    <tr>
                        <th class="px-2 py-2">Order</th>
                        <th class="px-2 py-2">Event (Bangladesh time)</th>
                        <th class="px-2 py-2">Channel</th>
                        <th class="px-2 py-2">Status</th>
                        <th class="px-2 py-2">Payment State</th>
                        <th class="px-2 py-2">Qty (kg)</th>
                        <th class="px-2 py-2">Revenue (BDT)</th>
                        <th class="px-2 py-2">Cost (BDT)</th>
                        <th class="px-2 py-2">Gross Profit (BDT)</th>
                        <th class="px-2 py-2">Shortage Credits (BDT)</th>
                        <th class="px-2 py-2">Undispatched Credits (BDT)</th>
                        <th class="px-2 py-2">Balance (BDT)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($report['rows'] as $row)
                        <tr>
                            <td class="px-2 py-2 font-medium"><a href="{{ route('orders.show', $row['order_id']) }}" class="text-emerald-700 hover:underline">#{{ $row['order_id'] }}</a></td>
                            <td class="px-2 py-2">{{ ucfirst($row['event_type']) }}{{ $row['return_id'] ? ' #'.$row['return_id'] : '' }}<br>{{ $row['event_at_dhaka'] }}</td>
                            <td class="px-2 py-2 uppercase">{{ $row['channel'] }}</td>
                            <td class="px-2 py-2">{{ $row['status'] }}</td>
                            <td class="px-2 py-2">{{ $row['payment_state'] }}</td>
                            <td class="px-2 py-2">{{ $row['quantity_kg'] }}</td>
                            <td class="px-2 py-2">{{ $row['item_revenue_bdt'] }}</td>
                            <td class="px-2 py-2">{{ $row['item_cost_bdt'] }}</td>
                            <td class="px-2 py-2 font-semibold">{{ $row['gross_profit_bdt'] }}</td>
                            <td class="px-2 py-2">
                                @if ($row['material_shortage_credit_bdt'] !== '0.00' || $row['delivery_shortage_credit_bdt'] !== '0.00')
                                    Shortage: Material {{ $row['material_shortage_credit_bdt'] }} · Delivery {{ $row['delivery_shortage_credit_bdt'] }}
                                @endif
                            </td>
                            <td class="px-2 py-2">Material {{ $row['material_undispatched_credit_bdt'] }} · Delivery {{ $row['delivery_undispatched_credit_bdt'] }}</td>
                            <td class="px-2 py-2">{{ $row['balance_bdt'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
