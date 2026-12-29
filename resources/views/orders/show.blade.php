@extends('layouts.app')

@section('title', 'Order #' . $order->id)

@section('content')
@use('App\Enums\OrderStatus')
@use('App\Enums\ReturnRequestStatus')
@use('App\Support\DhakaTime')
@use('App\Support\Decimal')
<div class="space-y-6">
    <a href="{{ route('orders.index') }}" class="text-sm font-medium text-emerald-700 hover:underline">Back to Orders</a>
    <a href="{{ route('ledger.index', ['order_id' => $order->id]) }}" class="ml-3 text-sm font-medium text-emerald-700 hover:underline">Order Ledger</a>
    @if ($order->invoice)
        <a href="{{ route('invoices.show', $order) }}" class="ml-3 text-sm font-medium text-emerald-700 hover:underline">Invoice</a>
    @endif
    @php
        $trackedShipments = $order->shipments->isNotEmpty();
        $shipmentReceiptsResolved = $trackedShipments && $order->allShipmentsAccountedFor();
        $shortageReturn = $trackedShipments && $order->shortageAdjustments()['items'] !== [];
    @endphp
    <section class="panel p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Order #{{ $order->id }} ({{ strtoupper($order->channel->value) }})</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Buyer: {{ $order->buyer_snapshot['name'] ?? $order->buyer->name }} · Supplier: {{ $order->supplier_snapshot['name'] ?? $order->supplier->name }}
                </p>
                <p class="mt-1 text-sm">Status: <x-status :value="$order->status->value" /></p>
            </div>
            @if (in_array(auth()->id(), [$order->buyer_id, $order->supplier_id], true))
                <form method="POST" action="{{ route('messages.start-order', $order) }}">
                    @csrf
                    <button class="rounded border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-50">Open Order Chat</button>
                </form>
            @endif
            @can('manageBuyer', $order)
                <form method="POST" action="{{ route('orders.repeat', $order) }}">
                    @csrf
                    <button class="btn btn-quiet">Repeat Purchase</button>
                </form>
            @endcan
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-4">
            <div><dt class="text-slate-500">Subtotal</dt><dd>BDT {{ $order->subtotal_bdt }}</dd></div>
            <div><dt class="text-slate-500">Delivery Charge</dt><dd>BDT {{ $order->delivery_charge_bdt }}</dd></div>
            <div><dt class="text-slate-500">Order Total</dt><dd class="font-bold">BDT {{ $order->total_bdt }}</dd></div>
            <div><dt class="text-slate-500">Approved Paid / Ledger Balance</dt><dd>BDT {{ $approvedPaid }} / BDT {{ $balance }}</dd></div>
            <div><dt class="text-slate-500">Payment Terms</dt><dd>{{ $order->payment_terms->value }}</dd></div>
            <div><dt class="text-slate-500">Required Advance</dt><dd>BDT {{ $order->advance_amount_bdt }}</dd></div>
            <div><dt class="text-slate-500">Advance Due (Dhaka)</dt><dd>{{ DhakaTime::format($order->advance_due_at) }}</dd></div>
            <div><dt class="text-slate-500">Delivery Address</dt><dd>{{ $order->delivery_address }}</dd></div>
            <div><dt class="text-slate-500">Agreed Shipments</dt><dd>{{ $order->agreed_shipment_count }}</dd></div>
            @if ($trackedShipments)
                <div><dt class="text-slate-500">Delivery State</dt><dd>{{ ucfirst(str_replace('_', ' ', $order->derivedDeliveryState())) }}
                    <a href="{{ route('shipments.show', $order) }}" class="text-emerald-700 underline">View Shipments</a></dd></div>
            @endif
            @if ($order->quotation)
                <div><dt class="text-slate-500">Accepted Quotation</dt><dd><a href="{{ route('rfqs.show', $order->quotation->rfq_id) }}" class="text-emerald-700 hover:underline">RFQ #{{ $order->quotation->rfq_id }} · Rev {{ $order->quotation->revision }}</a></dd></div>
            @endif
        </dl>

        <div class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4 text-sm">
            @if ($order->status === OrderStatus::Confirmed)
                @can('manageSupplier', $order)
                    <form method="POST" action="{{ route('orders.start-processing', $order) }}">
                        @csrf
                        <button class="btn">Start Processing</button>
                    </form>
                @endcan
                @can('cancel', $order)
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input aria-label="Cancellation reason" name="reason" maxlength="1000" placeholder="Cancellation reason" class="rounded border border-slate-300 px-2 py-1">
                        <button class="rounded border border-rose-300 bg-rose-50 px-3 py-1.5 font-semibold text-rose-800">Cancel Order</button>
                    </form>
                @endcan
            @elseif ($order->status === OrderStatus::Processing && ! $trackedShipments)
                @can('manageSupplier', $order)
                    <form method="POST" action="{{ route('orders.dispatch', $order) }}">
                        @csrf
                        <button class="btn">Confirm Full Dispatch</button>
                    </form>
                @endcan
            @elseif ($order->status === OrderStatus::Shipped && ! $trackedShipments)
                @can('complete', $order)
                    <form method="POST" action="{{ route('orders.deliver', $order) }}">
                        @csrf
                        <button class="btn">Confirm Full Delivery</button>
                    </form>
                @endcan
            @elseif (($order->status === OrderStatus::Delivered || ($order->status === OrderStatus::Shipped && $shipmentReceiptsResolved))
                && (! $trackedShipments || $shipmentReceiptsResolved) && Decimal::isZero($balance, Decimal::MONEY_SCALE))
                @can('complete', $order)
                    <form method="POST" action="{{ route('orders.complete', $order) }}">
                        @csrf
                        <button class="btn">Confirm Order Completion</button>
                    </form>
                @endcan
            @endif
        </div>
        @if ($order->undispatchedSettlement)
            <p class="mt-4 text-sm">Undispatched remainder closed. Material credit BDT {{ $order->undispatchedSettlement->material_credit_bdt }}.
                Delivery credit BDT {{ $order->undispatchedSettlement->delivery_credit_bdt }}.
                @if (auth()->user()->hasRole('admin'))
                    <a class="underline" href="{{ route('orders.remainder-evidence', $order) }}">Download closure evidence</a>
                @endif
            </p>
        @elseif ($trackedShipments && auth()->user()->hasRole('admin') && $order->hasSuspendedParticipant()
            && $order->status === OrderStatus::Processing && $order->derivedDeliveryState() !== 'pending')
            <form method="POST" enctype="multipart/form-data" action="{{ route('orders.close-remainder', $order) }}" class="mt-4 space-y-2 rounded border p-4 text-sm">
                @csrf
                <h2 class="font-semibold">Close Undispatched Remainder</h2>
                <label class="block">Delivery credit (BDT) <input type="number" name="delivery_credit_bdt" min="0" step="0.01" required></label>
                <label class="block">Audit reason <textarea name="reason" maxlength="2000" required></textarea></label>
                <label class="block">Supporting evidence <input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png" required></label>
                <button class="rounded border px-3 py-1">Close Pending Shipments and Record Credit</button>
            </form>
        @endif
    </section>

    <section class="panel p-6">
        <h2 class="text-lg font-semibold text-slate-900">Payments</h2>
        @forelse ($order->payments as $payment)
            <p class="mt-2 text-sm">BDT {{ $payment->amount_bdt }} · <x-status :value="$payment->status->value" />
                @if ($payment->receipt)
                    · <a href="{{ route('receipts.show', $payment->receipt) }}">Receipt</a>
                @endif
            </p>
        @empty
            <p class="mt-2 text-sm text-slate-600">No payments recorded.</p>
        @endforelse
        @if (Decimal::isPositive($balance) && ! in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned, OrderStatus::Completed], true))
            @can('manageBuyer', $order)
                <form method="POST" action="{{ route('payments.store', $order) }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm">
                    @csrf
                    <label>Amount (BDT) <input type="number" name="amount_bdt" min="0.01" max="{{ $balance }}" step="0.01" required></label>
                    <label>Payment method <input name="payment_method" maxlength="100" required></label>
                    <label>Reference <input name="reference" maxlength="150" required></label>
                    <button class="btn">Submit Simulated Payment</button>
                </form>
            @endcan
            @if (auth()->user()->hasRole('admin') && $order->buyer->isSuspended())
                <form method="POST" enctype="multipart/form-data" action="{{ route('orders.verified-payment', $order) }}" class="mt-4 space-y-2 border-t border-slate-200 pt-4 text-sm">
                    @csrf
                    <h3 class="font-semibold">Record Verified Payment for Suspended Buyer</h3>
                    <label class="block">Amount (BDT) <input type="number" name="amount_bdt" min="0.01" max="{{ $balance }}" step="0.01" required></label>
                    <label class="block">Payment method <input name="payment_method" maxlength="100" required></label>
                    <label class="block">Reference <input name="reference" maxlength="150" required></label>
                    <label class="block">Verification notes <textarea name="reason" maxlength="2000" required></textarea></label>
                    <label class="block">Payment evidence <input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png" required></label>
                    <button class="btn">Record Verified Payment</button>
                </form>
            @endif
        @endif
    </section>

    <section class="panel p-6">
        <h2 class="text-lg font-semibold text-slate-900">Order Items</h2>
        <div class="mt-3 overflow-x-auto" tabindex="0" role="region" aria-label="Order items">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-600"><tr>
                    <th scope="col" class="px-3 py-2">Material</th><th scope="col" class="px-3 py-2">Quantity</th><th scope="col" class="px-3 py-2">Weight</th><th scope="col" class="px-3 py-2">Unit Price</th><th scope="col" class="px-3 py-2">Line Total</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($order->items as $item)
                        <tr>
                            <td class="px-3 py-2">{{ $item->material_snapshot['material_type'] }}</td>
                            <td class="px-3 py-2">{{ $item->quantity }} {{ $item->sale_unit->value }}</td>
                            <td class="px-3 py-2">{{ $item->quantity_kg }} kg</td>
                            <td class="px-3 py-2">BDT {{ $item->unit_price_bdt }}</td>
                            <td class="px-3 py-2">BDT {{ $item->line_total_bdt }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if ($reviewableItems->isNotEmpty())
        <section class="panel p-6">
            <h2 class="text-lg font-semibold text-slate-900">Write a Review</h2>
            @foreach ($reviewableItems as $item)
                <form method="POST" action="{{ route('reviews.store') }}" class="mt-4 space-y-2 text-sm">
                    @csrf
                    <input type="hidden" name="order_item_id" value="{{ $item->id }}">
                    <h3 class="font-semibold">{{ $item->material_snapshot['material_type'] }}</h3>
                    <label class="block">Supplier rating (1 to 5) <input type="number" name="supplier_rating" min="1" max="5" required></label>
                    <label class="block">Material rating (1 to 5) <input type="number" name="material_rating" min="1" max="5" required></label>
                    <label class="block">Review <textarea name="body" maxlength="2000" required></textarea></label>
                    <button class="btn">Submit Review</button>
                </form>
            @endforeach
        </section>
    @endif

    @if (in_array(auth()->id(), [$order->buyer_id, $order->supplier_id], true))
        <section class="panel p-6">
            <h2 class="text-lg font-semibold text-slate-900">Open a Dispute</h2>
            <form method="POST" action="{{ route('disputes.store') }}" class="mt-4 space-y-2 text-sm">
                @csrf
                <input type="hidden" name="order_id" value="{{ $order->id }}">
                <label class="block">Category <input name="category" maxlength="120" value="{{ old('category') }}" placeholder="Quality, quantity or delivery" required></label>
                <label class="block">What went wrong? <textarea name="description" maxlength="2000" required>{{ old('description') }}</textarea></label>
                <label class="block">Supporting details (optional) <textarea name="supporting_details" maxlength="2000">{{ old('supporting_details') }}</textarea></label>
                <button class="btn">Open Dispute</button>
            </form>
        </section>
    @endif

    <section class="panel p-6">
        <h2 class="text-lg font-semibold text-slate-900">Order History</h2>
        <ol class="mt-3 space-y-2 text-sm">
            @foreach ($order->statusHistories as $history)
                <li><x-status :value="$history->new_status->value" /> · {{ DhakaTime::format($history->created_at) }}
                    · {{ $history->changedBy?->name ?? 'System' }}
                    @if ($history->note)<span class="block text-slate-600">{{ $history->note }}</span>@endif
                </li>
            @endforeach
        </ol>
    </section>

    <section class="panel p-6">
        <h2 class="text-lg font-semibold text-slate-900">Full-Order Returns</h2>
        <div class="mt-3 space-y-3 text-sm">
            @forelse ($order->returnRequests as $returnRequest)
                <div class="rounded border border-slate-200 p-3">
                    <p><x-status :value="$returnRequest->status->value" /> · {{ DhakaTime::format($returnRequest->created_at) }}</p>
                    <p class="mt-1">{{ $returnRequest->reason }}</p>
                    @if ($returnRequest->reviewed_at)
                        <p class="text-slate-600">Reviewed by {{ $returnRequest->reviewedBy?->name }} · {{ DhakaTime::format($returnRequest->reviewed_at) }}</p>
                    @endif
                    @if ($returnRequest->received_at)
                        <p class="text-slate-600">Received {{ DhakaTime::format($returnRequest->received_at) }}</p>
                    @endif
                    @if ($returnRequest->status === ReturnRequestStatus::Requested)
                        @can('review', $returnRequest)
                            <form method="POST" action="{{ route('returns.review', $returnRequest) }}" class="mt-2 flex gap-2">
                                @csrf
                                <button name="decision" value="approve" class="rounded bg-emerald-700 px-3 py-1.5 text-white">Approve Return</button>
                                <button name="decision" value="reject" class="rounded border border-rose-300 px-3 py-1.5 text-rose-800">Reject Return</button>
                            </form>
                        @endcan
                    @elseif ($returnRequest->status === ReturnRequestStatus::Approved)
                        @can('receive', $returnRequest)
                            <form method="POST" action="{{ route('returns.receive', $returnRequest) }}" class="mt-2 flex flex-wrap gap-3">
                                @csrf
                                @if ($shortageReturn)
                                    @foreach ($order->fulfilledItems() as $itemId => $line)
                                        <label>{{ $line['item']->material_snapshot['material_type'] }}
                                            <input aria-label="Received return quantity" name="received_quantities[{{ $itemId }}]" type="number" step="0.001" min="0" max="{{ $line['quantity'] }}" required>
                                            {{ $line['item']->sale_unit->value }} (expected {{ $line['quantity'] }})
                                        </label>
                                    @endforeach
                                @endif
                                <label class="inline-flex items-center gap-2"><input name="received_in_full" type="checkbox" value="1" required> All goods previously received by the buyer were physically returned</label>
                                <button class="rounded bg-emerald-700 px-3 py-1.5 text-white">Confirm Return Receipt</button>
                            </form>
                        @endcan
                    @endif
                </div>
            @empty
                <p class="text-slate-600">No return requests yet.</p>
            @endforelse
            @if ((in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true)
                || ($order->status === OrderStatus::Shipped && $shipmentReceiptsResolved))
                && (! $trackedShipments || ($shipmentReceiptsResolved && $order->fulfilledItems() !== []))
                && ! $order->returnRequests->contains(fn ($return) => $return->status !== ReturnRequestStatus::Rejected))
                @can('manageBuyer', $order)
                    <form method="POST" action="{{ route('returns.store', $order) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <label>Return reason <input name="reason" maxlength="1000" required class="rounded border border-slate-300 px-2 py-1"></label>
                        <button class="rounded border border-slate-300 px-3 py-1.5 font-medium">Request Full Return</button>
                    </form>
                @endcan
            @endif
        </div>
        @if ($order->refunds->isNotEmpty())
            <h3 class="mt-4 font-semibold">Refund Requests</h3>
            <ul class="mt-2 list-disc pl-5 text-sm">
                @foreach ($order->refunds as $refund)
                    <li class="mt-2 flex flex-wrap items-center gap-2">
                        BDT {{ $refund->amount_bdt }} · <x-status :value="$refund->status->value" />
                        @if ($refund->receipt)
                            <a href="{{ route('receipts.show', $refund->receipt) }}">Receipt</a>
                        @endif
                        @can('complete', $refund)
                            @if ($refund->status === \App\Enums\RefundStatus::Pending)
                                <form method="POST" action="{{ route('refunds.complete', $refund) }}">@csrf <button class="btn">Complete Refund</button></form>
                                <form method="POST" action="{{ route('refunds.reject', $refund) }}">@csrf <button class="btn btn-quiet">Reject Refund</button></form>
                            @elseif ($refund->status === \App\Enums\RefundStatus::Rejected)
                                <form method="POST" action="{{ route('refunds.reissue', $refund->payment_id) }}">@csrf <button class="btn btn-quiet">Reissue Refund</button></form>
                            @endif
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
