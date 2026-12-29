<form method="POST" action="{{ route('rfqs.store') }}" class="mt-4 space-y-3 text-sm">
    @csrf
    <input type="hidden" name="listing_id" value="{{ $listing->id }}">
    @isset($conversationId)
        <input type="hidden" name="conversation_id" value="{{ $conversationId }}">
    @endisset
    <div>
        <label for="rfq-requested_quantity" class="block font-medium text-slate-700">Requested Quantity (kg)</label>
        <input type="number" step="0.001" name="requested_quantity" id="rfq-requested_quantity" value="{{ old('requested_quantity', $listing->min_order_quantity) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-proposed_unit_price_bdt" class="block font-medium text-slate-700">Proposed Unit Price (BDT/kg)</label>
        <input type="number" step="0.01" name="proposed_unit_price_bdt" id="rfq-proposed_unit_price_bdt" value="{{ old('proposed_unit_price_bdt', $listing->unit_price_bdt) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-delivery_charge_bdt" class="block font-medium text-slate-700">Delivery Charge (BDT)</label>
        <input type="number" step="0.01" name="delivery_charge_bdt" id="rfq-delivery_charge_bdt" value="{{ old('delivery_charge_bdt', '0.00') }}" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-planned_shipment_count" class="block font-medium text-slate-700">Planned Shipments</label>
        <input type="number" min="1" max="20" name="planned_shipment_count" id="rfq-planned_shipment_count" value="{{ old('planned_shipment_count', 1) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-payment_terms" class="block font-medium text-slate-700">Payment Terms</label>
        <select name="payment_terms" id="rfq-payment_terms" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
            <option value="full_advance" @selected(old('payment_terms') === 'full_advance')>Full Advance</option>
            <option value="partial_advance" @selected(old('payment_terms') === 'partial_advance')>Partial Advance</option>
            <option value="on_delivery" @selected(old('payment_terms') === 'on_delivery')>Payment on Delivery</option>
        </select>
    </div>
    <div>
        <label for="rfq-advance_amount_bdt" class="block font-medium text-slate-700">Advance Amount (if Partial Advance)</label>
        <input type="number" step="0.01" name="advance_amount_bdt" id="rfq-advance_amount_bdt" value="{{ old('advance_amount_bdt') }}" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-expires_date" class="block font-medium text-slate-700">Expiry Date (Asia/Dhaka end of day)</label>
        <input type="date" name="expires_date" id="rfq-expires_date" value="{{ old('expires_date', now()->setTimezone('Asia/Dhaka')->addDays(7)->format('Y-m-d')) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-delivery_terms" class="block font-medium text-slate-700">Delivery Terms</label>
        <input type="text" name="delivery_terms" id="rfq-delivery_terms" value="{{ old('delivery_terms', 'Buyer transport pickup or agreed courier') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="rfq-delivery_address" class="block font-medium text-slate-700">Delivery Address</label>
        <textarea name="delivery_address" id="rfq-delivery_address" rows="2" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">{{ old('delivery_address', auth()->user()->location) }}</textarea>
    </div>
    <div>
        <label for="rfq-note" class="block font-medium text-slate-700">Note (Optional)</label>
        <textarea name="note" id="rfq-note" rows="2" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">{{ old('note') }}</textarea>
    </div>
    <button type="submit" class="w-full rounded bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">
        Submit RFQ &amp; Initial Offer
    </button>
</form>
