@php $latestQuote = $rfq->quotations->last(); @endphp
<p class="mt-1 text-xs text-slate-600">Submitting new terms replaces the current pending offer and preserves it in the history.</p>
<form method="POST" action="{{ route('quotations.revise', $rfq->id) }}" class="mt-4 space-y-3 text-sm">
    @csrf
    <div>
        <label for="revision-quantity" class="block font-medium text-slate-700">Quantity (kg)</label>
        <input type="number" step="0.001" name="quantity" id="revision-quantity" value="{{ old('quantity', $latestQuote?->quantity) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="revision-unit_price_bdt" class="block font-medium text-slate-700">Unit Price (BDT/kg)</label>
        <input type="number" step="0.01" name="unit_price_bdt" id="revision-unit_price_bdt" value="{{ old('unit_price_bdt', $latestQuote?->unit_price_bdt) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="revision-delivery_charge_bdt" class="block font-medium text-slate-700">Delivery Charge (BDT)</label>
        <input type="number" step="0.01" name="delivery_charge_bdt" id="revision-delivery_charge_bdt" value="{{ old('delivery_charge_bdt', $latestQuote?->delivery_charge_bdt ?? '0.00') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="revision-planned_shipment_count" class="block font-medium text-slate-700">Planned Shipments</label>
        <input type="number" min="1" max="20" name="planned_shipment_count" id="revision-planned_shipment_count" value="{{ old('planned_shipment_count', $latestQuote?->planned_shipment_count ?? 1) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="revision-payment_terms" class="block font-medium text-slate-700">Payment Terms</label>
        <select name="payment_terms" id="revision-payment_terms" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
            <option value="full_advance" @selected(old('payment_terms', $latestQuote?->payment_terms?->value) === 'full_advance')>Full Advance</option>
            <option value="partial_advance" @selected(old('payment_terms', $latestQuote?->payment_terms?->value) === 'partial_advance')>Partial Advance</option>
            <option value="on_delivery" @selected(old('payment_terms', $latestQuote?->payment_terms?->value) === 'on_delivery')>On Delivery</option>
        </select>
    </div>
    <div>
        <label for="revision-advance_amount_bdt" class="block font-medium text-slate-700">Advance Amount (if Partial Advance)</label>
        <input type="number" step="0.01" name="advance_amount_bdt" id="revision-advance_amount_bdt" value="{{ old('advance_amount_bdt', $latestQuote?->advance_amount_bdt) }}" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="revision-expires_date" class="block font-medium text-slate-700">Offer Expiry Date (Dhaka)</label>
        <input type="date" max="{{ \App\Support\DhakaTime::toDhakaDateInput($rfq->expires_at) }}" name="expires_date" id="revision-expires_date" value="{{ old('expires_date', \App\Support\DhakaTime::toDhakaDateInput($rfq->expires_at)) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label for="revision-delivery_terms" class="block font-medium text-slate-700">Delivery Terms</label>
        <input type="text" name="delivery_terms" id="revision-delivery_terms" value="{{ old('delivery_terms', $latestQuote?->delivery_terms) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
    </div>
    <button type="submit" class="w-full rounded bg-slate-800 px-4 py-2 font-semibold text-white hover:bg-slate-900">
        Submit Offer
    </button>
</form>
