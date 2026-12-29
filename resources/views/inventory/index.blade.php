@extends('layouts.app')

@section('title', 'Inventory & Stock Movement Ledger')

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Inventory Control &amp; Stock Movement Ledger</h1>
        <p class="mt-1 text-sm text-slate-600">Append-only physical stock events. Available kg = allocated kg − reserved kg.</p>

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Batch</th>
                        <th class="px-3 py-2">Material</th>
                        <th class="px-3 py-2">On Hand (kg)</th>
                        <th class="px-3 py-2">Allocated (kg)</th>
                        <th class="px-3 py-2">Unallocated (kg)</th>
                        <th class="px-3 py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($batches as $batch)
                        <tr>
                            <td class="px-3 py-2 font-medium">#{{ $batch->id }}</td>
                            <td class="px-3 py-2">{{ $batch->material_type }}</td>
                            <td class="px-3 py-2">{{ $batch->on_hand_kg }}</td>
                            <td class="px-3 py-2">{{ $batch->allocatedKg() }}</td>
                            <td class="px-3 py-2">{{ $batch->unallocatedKg() }}</td>
                            <td class="px-3 py-2"><x-status :value="$batch->status->value" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Recent Reservations</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Reservation</th>
                        <th class="px-3 py-2">Order</th>
                        <th class="px-3 py-2">Listing</th>
                        <th class="px-3 py-2">Reserved (kg)</th>
                        <th class="px-3 py-2">Remaining (kg)</th>
                        <th class="px-3 py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($reservations as $res)
                        <tr>
                            <td class="px-3 py-2">#{{ $res->id }}</td>
                            <td class="px-3 py-2">#{{ $res->orderItem->order_id }}</td>
                            <td class="px-3 py-2">#{{ $res->listing_id }} ({{ $res->listing->batch->material_type }})</td>
                            <td class="px-3 py-2">{{ $res->quantity_kg }}</td>
                            <td class="px-3 py-2">{{ $res->remaining_kg }}</td>
                            <td class="px-3 py-2"><x-status :value="$res->status->value" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Stock Movements</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Time (Dhaka)</th>
                        <th class="px-3 py-2">Batch</th>
                        <th class="px-3 py-2">Listing</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Qty (kg)</th>
                        <th class="px-3 py-2">Actor</th>
                        <th class="px-3 py-2">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($movements as $m)
                        <tr>
                            <td class="px-3 py-2">{{ \App\Support\DhakaTime::format($m->created_at) }}</td>
                            <td class="px-3 py-2">#{{ $m->batch_id }}</td>
                            <td class="px-3 py-2">{{ $m->listing_id ? '#'.$m->listing_id : '—' }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $m->type->value }}</td>
                            <td class="px-3 py-2">{{ $m->quantity_kg }}</td>
                            <td class="px-3 py-2">{{ $m->actor?->name ?? 'System' }}</td>
                            <td class="px-3 py-2">{{ $m->reason }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $movements->links() }}</div>
    </div>
</div>
@endsection
