@extends('layouts.app')

@section('title', 'Shipments for Order #' . $order->id)

@section('content')
<div class="space-y-6">
    <div class="panel p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">Delivery &amp; Shipments for Order #{{ $order->id }}</h1>
                <p class="text-sm text-slate-600">
                    Agreed Slots: {{ $order->agreed_shipment_count }} · Delivery State: <strong class="uppercase">{{ str_replace('_', ' ', $deliveryState) }}</strong>
                </p>
            </div>
            <a href="{{ route('orders.show', $order->id) }}" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-medium">Back to Order</a>
        </div>
    </div>

    @php $supervisedDispatch = auth()->user()->hasRole('admin') && auth()->id() !== $order->supplier_id && $order->hasSuspendedParticipant(); @endphp
    @if ((auth()->id() === $order->supplier_id || $supervisedDispatch) && in_array($order->status, [\App\Enums\OrderStatus::Confirmed, \App\Enums\OrderStatus::Processing], true) && $order->shipments->every(fn ($s) => $s->status === \App\Enums\ShipmentStatus::Pending))
        <div class="panel p-6">
            <h2 class="text-lg font-semibold text-slate-900">Plan All {{ $order->agreed_shipment_count }} Shipment Slots</h2>
            <p class="mt-1 text-xs text-slate-600">
                Delivery charges across all slots must sum to <strong>BDT {{ $order->delivery_charge_bdt }}</strong>. Item allocations must sum to ordered quantities.
            </p>
            <form method="POST" action="{{ route('shipments.plan', $order->id) }}" class="mt-4 space-y-4 text-xs">
                @csrf
                @if ($supervisedDispatch)
                    <label>Reason for administrator planning <input name="plan_reason" maxlength="1000" required></label>
                @endif
                @foreach ($order->shipments as $shipment)
                    <div class="rounded border border-slate-200 p-4">
                        <h3 class="font-semibold text-slate-900">Slot #{{ $shipment->sequence_no }}</h3>
                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-5">
                            <input type="number" step="0.01" name="slots[{{ $shipment->id }}][delivery_charge_bdt]" value="{{ $shipment->delivery_charge_bdt }}" placeholder="Delivery Charge BDT" aria-label="Delivery charge (BDT)" required class="rounded border border-slate-300 px-2 py-1">
                            <input type="text" name="slots[{{ $shipment->id }}][transporter_name]" value="{{ $shipment->transporter_name }}" placeholder="Transporter Name" aria-label="Transporter name" class="rounded border border-slate-300 px-2 py-1">
                            <input type="text" name="slots[{{ $shipment->id }}][transporter_contact]" value="{{ $shipment->transporter_contact }}" placeholder="Contact" aria-label="Transporter contact" class="rounded border border-slate-300 px-2 py-1">
                            <input type="text" name="slots[{{ $shipment->id }}][vehicle_reference]" value="{{ $shipment->vehicle_reference }}" placeholder="Vehicle Ref" aria-label="Vehicle reference" class="rounded border border-slate-300 px-2 py-1">
                            <input type="datetime-local" aria-label="Estimated delivery (Dhaka)" name="slots[{{ $shipment->id }}][estimated_delivery_at]" class="rounded border border-slate-300 px-2 py-1">
                        </div>
                        <div class="mt-3 space-y-2">
                            @foreach ($order->items as $item)
                                @php
                                    $existingAlloc = $shipment->items->firstWhere('order_item_id', $item->id)?->allocated_quantity ?? ($shipment->sequence_no === 1 ? $item->quantity : '0.000');
                                @endphp
                                <div class="flex items-center gap-3">
                                    <span class="w-64">{{ $item->material_snapshot['material_type'] ?? 'Item' }} (Ordered: {{ $item->quantity }} {{ $item->sale_unit->value }})</span>
                                    <input type="number" step="{{ $item->sale_unit === \App\Enums\SaleUnit::Bundle ? '1' : '0.001' }}"
                                        name="slots[{{ $shipment->id }}][items][{{ $item->id }}]"
                                        value="{{ $existingAlloc }}" required class="w-32 rounded border border-slate-300 px-2 py-1">
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <button type="submit" class="rounded bg-emerald-700 px-4 py-2 font-semibold text-white">Save Shipment Plan</button>
            </form>
        </div>
    @endif

    <div class="space-y-4">
        @foreach ($order->shipments as $shipment)
            @php
                $shortReceipt = $shipment->hasShortReceipt();
                $settlement = $shipment->shortageSettlement;
            @endphp
            <div class="panel p-6 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold text-slate-900">Shipment #{{ $shipment->sequence_no }} · <x-status :value="$settlement ? 'shortage settled' : $shipment->status->value" /></h3>
                    <span class="text-xs text-slate-500">Charge: BDT {{ $shipment->delivery_charge_bdt }}</span>
                </div>
                <p class="mt-1 text-xs text-slate-600">
                    Transporter: {{ $shipment->transporter_name ?? '—' }} ({{ $shipment->transporter_contact ?? '—' }}) ·
                    Vehicle: {{ $shipment->vehicle_reference ?? '—' }} · Tracking: {{ $shipment->tracking_reference ?? '—' }}
                </p>
                <p class="text-xs text-slate-500">
                    Dispatched: {{ \App\Support\DhakaTime::format($shipment->dispatched_at) }} ·
                    Last receipt: {{ \App\Support\DhakaTime::format($shipment->receipt_recorded_at ?? $shipment->delivered_at) }} ·
                    Received in full: {{ \App\Support\DhakaTime::format($shipment->delivered_at) }}
                    @if ($shipment->proof_of_delivery)
                        · Proof: {{ $shipment->proof_of_delivery }}
                    @endif
                </p>

                <div class="mt-3 overflow-x-auto" tabindex="0" role="region" aria-label="Shipment items">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-left uppercase text-slate-500">
                            <tr>
                                <th scope="col" class="px-2 py-1">Item</th>
                                <th scope="col" class="px-2 py-1">Allocated</th>
                                <th scope="col" class="px-2 py-1">Dispatched</th>
                                <th scope="col" class="px-2 py-1">Received</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($shipment->items as $si)
                                <tr>
                                    <td class="px-2 py-1">{{ $si->orderItem->material_snapshot['material_type'] ?? 'Item' }}</td>
                                    <td class="px-2 py-1">{{ $si->allocated_quantity }} {{ $si->orderItem->sale_unit->value }}</td>
                                    <td class="px-2 py-1">{{ $si->dispatched_quantity }}</td>
                                    <td class="px-2 py-1">{{ $si->received_quantity }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex flex-wrap gap-3 text-xs">
                    @if ($shipment->status === \App\Enums\ShipmentStatus::Pending && (auth()->id() === $order->supplier_id || $supervisedDispatch))
                        @if ($shipment->items->isEmpty() || ! $advanceApproved)
                            <p>{{ $shipment->items->isEmpty() ? 'Save the shipment plan before dispatch.' : 'The required advance must be approved before dispatch.' }}</p>
                        @else
                        <form method="POST" action="{{ route('shipments.dispatch', $shipment->id) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="text" name="tracking_reference" value="{{ $shipment->tracking_reference }}" placeholder="Tracking Ref" aria-label="Tracking reference" class="rounded border border-slate-300 px-2 py-1">
                            @if ($supervisedDispatch)
                                <label>Actual dispatch evidence <input name="dispatch_evidence" required maxlength="1000"></label>
                            @endif
                            <button type="submit" class="btn">{{ $supervisedDispatch ? 'Record Verified Dispatch' : 'Dispatch Shipment' }}</button>
                        </form>
                        @endif
                    @endif
                    @if (! $settlement && ! $shortReceipt && $shipment->status === \App\Enums\ShipmentStatus::Dispatched && auth()->id() === $order->supplier_id)
                        <form method="POST" action="{{ route('shipments.in-transit', $shipment->id) }}">
                            @csrf
                            <button type="submit" class="rounded border border-slate-300 px-3 py-1.5 font-medium">Mark In Transit</button>
                        </form>
                    @endif
                    @if ($settlement)
                        <div>
                            <p>Permanent shortage approved {{ \App\Support\DhakaTime::format($settlement->approved_at) }} by {{ $settlement->approver->name }}.</p>
                            <p>Material credit BDT {{ $settlement->material_credit_bdt }} · Delivery credit BDT {{ $settlement->delivery_credit_bdt }}</p>
                            @if (auth()->user()->hasRole('admin'))
                                <p>{{ $settlement->reason }}</p>
                                <a href="{{ route('shipments.shortage-evidence', $shipment) }}" class="underline">Download settlement evidence</a>
                            @endif
                        </div>
                    @elseif ($shortReceipt)
                        <p>Short receipt recorded. An administrator can record additional goods physically received.</p>
                    @endif
                    @if (! $settlement && (($shortReceipt && auth()->user()->hasRole('admin'))
                        || (! $shortReceipt && in_array($shipment->status, [\App\Enums\ShipmentStatus::Dispatched, \App\Enums\ShipmentStatus::InTransit], true)
                            && (auth()->id() === $order->buyer_id || auth()->user()->hasRole('admin')))))
                        <form method="POST" action="{{ route('shipments.deliver', $shipment->id) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @foreach ($shipment->items as $si)
                                <label class="flex items-center gap-1">
                                    <span>Total physically received ({{ $si->orderItem->sale_unit->value }}):</span>
                                    <input type="number" step="{{ $si->orderItem->sale_unit === \App\Enums\SaleUnit::Bundle ? '1' : '0.001' }}"
                                        name="received_quantities[{{ $si->order_item_id }}]"
                                        min="{{ $si->received_quantity }}" max="{{ $si->dispatched_quantity }}"
                                        value="{{ $shortReceipt ? $si->received_quantity : '' }}" required class="w-24 rounded border border-slate-300 px-2 py-1">
                                </label>
                            @endforeach
                            <input type="text" name="proof_of_delivery" placeholder="Proof of delivery notes" aria-label="Proof of delivery notes" @required(auth()->user()->hasRole('admin')) class="rounded border border-slate-300 px-2 py-1">
                            @if ($shortReceipt)
                                <label>Resolution reason <input type="text" name="resolution_reason" required></label>
                            @endif
                            <button type="submit" class="rounded bg-slate-800 px-3 py-1.5 font-semibold text-white">Record Actual Receipt</button>
                        </form>
                    @endif
                </div>
                @if ($shortReceipt && ! $settlement && auth()->user()->hasRole('admin'))
                    <details class="mt-4 text-sm">
                        <summary>Settle Permanent Shortage</summary>
                        <form method="POST" action="{{ route('shipments.settle-shortage', $shipment) }}" enctype="multipart/form-data" class="mt-2 space-y-2">
                            @csrf
                            <p>Confirm the recorded receipt above. The material credit uses the agreed order price.</p>
                            @foreach ($shipment->items as $si)
                                <input type="hidden" name="received_quantities[{{ $si->order_item_id }}]" value="{{ $si->received_quantity }}">
                            @endforeach
                            <label class="block">Delivery credit in BDT (enter 0 to retain the full charge)
                                <input type="number" name="delivery_credit_bdt" min="0" max="{{ $shipment->delivery_charge_bdt }}" step="0.01" value="{{ old('delivery_credit_bdt') }}" required>
                            </label>
                            <label class="block">Reason for the shortage settlement and delivery credit
                                <textarea name="reason" required maxlength="2000">{{ old('reason') }}</textarea>
                            </label>
                            <label class="block">Supporting evidence (PDF, JPEG, or PNG, up to 5 MB)
                                <input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png" required>
                            </label>
                            <button type="submit" class="rounded bg-slate-800 px-3 py-1.5 font-semibold text-white">Approve Permanent Shortage and Credit</button>
                        </form>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
