<?php

namespace App\Http\Controllers;

use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Exceptions\DomainException;
use App\Http\Requests\ReviseQuotationRequest;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Services\OrderService;
use App\Services\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function __construct(
        private readonly QuotationService $quotationService,
        private readonly OrderService $orderService,
    ) {
    }

    /**
     * F07: Compare accepted, unexpired offers for the current bulk buyer.
     */
    public function compare(Request $request): View
    {
        $buyerId = $request->user()->id;

        $acceptedOffers = Quotation::query()
            ->with(['rfq.listing.batch', 'rfq.listing.supplier', 'rfq.supplier'])
            ->where('status', QuotationStatus::Accepted->value)
            ->where('expires_at', '>', now())
            ->whereHas('rfq', function ($q) use ($buyerId): void {
                $q->where('buyer_id', $buyerId)
                    ->where('status', RfqStatus::Open->value)
                    ->where('expires_at', '>', now());
            })
            ->orderBy('unit_price_bdt')
            ->get();

        return view('quotations.compare', [
            'acceptedOffers' => $acceptedOffers,
        ]);
    }

    public function revise(ReviseQuotationRequest $request, Rfq $rfq): RedirectResponse
    {
        try {
            $quotation = $this->quotationService->reviseOffer(
                $rfq->id,
                $request->user()->id,
                $request->validated()
            );

            return back()
                ->with('success', "Revised offer (Rev {$quotation->revision}) submitted.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $quotation->load('rfq');
        $this->authorize('respond', [$quotation->rfq, $quotation]);

        try {
            $this->quotationService->acceptOffer($quotation->id, $request->user()->id);

            return back()->with('success', "Quotation Rev {$quotation->revision} accepted and terms frozen. Stock remains unreserved until checkout.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function reject(Request $request, Quotation $quotation): RedirectResponse
    {
        $quotation->load('rfq');
        $this->authorize('respond', [$quotation->rfq, $quotation]);

        try {
            $this->quotationService->rejectOffer($quotation->id, $request->user()->id);

            return back()->with('success', "Quotation Rev {$quotation->revision} rejected. Either participant may submit revised terms.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }

    public function checkout(Request $request, Quotation $quotation): RedirectResponse
    {
        abort_unless($quotation->rfq->buyer_id === $request->user()->id, 403);

        try {
            $order = $this->orderService->createFromQuotation($quotation->id, $request->user()->id);

            return redirect()->route('orders.show', $order)->with('success', "Order #{$order->id} confirmed and stock reserved.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
    }

}
