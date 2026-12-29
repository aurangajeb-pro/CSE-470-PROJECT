<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\OrderService;
use App\Services\FinanceService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ShipmentController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly FinanceService $financeService,
    ) {
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load(['items.batch', 'shipments.items.orderItem', 'shipments.shortageSettlement.approver', 'buyer', 'supplier']);

        return view('shipments.show', [
            'order' => $order,
            'deliveryState' => $order->derivedDeliveryState(),
            'advanceApproved' => Decimal::comp($this->financeService->approvedPaidAmount($order->id), $order->advance_amount_bdt, Decimal::MONEY_SCALE) >= 0,
        ]);
    }

    public function plan(Request $request, Order $order): RedirectResponse
    {
        if (! $request->user()->hasRole('admin')) {
            $this->authorize('manageSupplier', $order);
        }

        $data = $request->validate([
            'slots' => ['required', 'array', 'min:1'],
            'plan_reason' => ['nullable', 'string', 'max:1000'],
            'slots.*.delivery_charge_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'min:0'],
            'slots.*.transporter_name' => ['nullable', 'string', 'max:150'],
            'slots.*.transporter_contact' => ['nullable', 'string', 'max:100'],
            'slots.*.vehicle_reference' => ['nullable', 'string', 'max:100'],
            'slots.*.tracking_reference' => ['nullable', 'string', 'max:120'],
            'slots.*.estimated_delivery_at' => ['nullable', 'date'],
            'slots.*.items' => ['required', 'array'],
            'slots.*.items.*' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'min:0'],
        ]);

        try {
            $this->orderService->planShipments($order->id, $request->user()->id, $data['slots'], $data['plan_reason'] ?? null);

            return back()->with('success', 'All agreed shipment slots and item allocations saved.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function dispatch(Request $request, Shipment $shipment): RedirectResponse
    {
        $shipment->load('order');
        if (! $request->user()->hasRole('admin')) {
            $this->authorize('manageSupplier', $shipment->order);
        }

        $data = $request->validate([
            'transporter_name' => ['nullable', 'string', 'max:150'],
            'transporter_contact' => ['nullable', 'string', 'max:100'],
            'vehicle_reference' => ['nullable', 'string', 'max:100'],
            'tracking_reference' => ['nullable', 'string', 'max:120'],
            'dispatch_evidence' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->orderService->dispatchShipment($shipment->id, $request->user()->id, $data);

            return back()->with('success', "Shipment #{$shipment->sequence_no} dispatched and stock deducted.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function markInTransit(Request $request, Shipment $shipment): RedirectResponse
    {
        $shipment->load('order');
        $this->authorize('manageSupplier', $shipment->order);

        try {
            $this->orderService->markShipmentInTransit($shipment->id, $request->user()->id);

            return back()->with('success', "Shipment #{$shipment->sequence_no} marked in transit.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function markDelivered(Request $request, Shipment $shipment): RedirectResponse
    {
        $shipment->load('order');
        $this->authorize('view', $shipment->order);

        $data = $request->validate([
            'received_quantities' => ['required', 'array', 'min:1'],
            'received_quantities.*' => ['required', 'numeric', 'decimal:0,3', 'min:0'],
            'proof_of_delivery' => ['nullable', 'string', 'max:1000'],
            'resolution_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $receipt = $this->orderService->markShipmentDelivered(
                $shipment->id,
                $request->user()->id,
                $data['received_quantities'],
                $data['proof_of_delivery'] ?? null,
                $data['resolution_reason'] ?? null,
            );

            return back()->with('success', $receipt->hasShortReceipt()
                ? 'Actual quantities recorded. An administrator must resolve the shortage.'
                : "Shipment #{$shipment->sequence_no} received in full.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function settleShortage(Request $request, Shipment $shipment): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'delivery_credit_bdt' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'received_quantities' => ['required', 'array', 'min:1'],
            'received_quantities.*' => ['required', 'numeric', 'decimal:0,3', 'min:0'],
        ]);

        $disk = Storage::disk('local');
        $path = $disk->putFile('shipment-shortages', $data['evidence']);
        if ($path === false) {
            return back()->withErrors(['evidence' => 'The evidence could not be stored. Please try again.'])->withInput();
        }

        try {
            $this->orderService->settleShipmentShortage($shipment->id, $request->user()->id, [...$data, 'evidence_path' => $path]);
        } catch (Throwable $error) {
            $disk->delete($path);
            if ($error instanceof DomainException) {
                return back()->withErrors(['domain' => $error->getMessage()])->withInput();
            }

            throw $error;
        }

        return redirect()->route('shipments.show', $shipment->order_id)
            ->with('success', 'Permanent shortage approved. The physical receipt is preserved and the ledger credit is recorded.');
    }

    public function shortageEvidence(Shipment $shipment): StreamedResponse
    {
        $settlement = $shipment->shortageSettlement()->firstOrFail();
        $disk = Storage::disk('local');
        abort_unless($disk->exists($settlement->evidence_path), 404);

        return $disk->download($settlement->evidence_path);
    }
}
