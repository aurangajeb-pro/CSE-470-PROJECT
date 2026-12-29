<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Exceptions\DomainException;
use App\Http\Requests\StoreRfqRequest;
use App\Models\Listing;
use App\Models\Rfq;
use App\Services\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RfqController extends Controller
{
    public function __construct(
        private readonly QuotationService $quotationService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $rfqs = Rfq::query()
            ->with(['listing.batch', 'buyer', 'supplier', 'activeQuotation'])
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->where(fn ($sub) => $sub->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id));
            })
            ->orderByDesc('created_at')
            ->paginate(15);

        $listings = collect();
        $listing = null;
        if ($user->can('create', Rfq::class)) {
            $listings = Listing::query()
                ->with(['batch', 'supplier'])
                ->where('channel', Channel::B2b->value)
                ->where('supplier_id', '<>', $user->id)
                ->availableForTrade()
                ->orderByDesc('created_at')
                ->get();
            $listingId = filter_var($request->query('listing_id'), FILTER_VALIDATE_INT);
            $listing = $listingId === false ? null : $listings->find($listingId);
        }

        return view('rfqs.index', [
            'rfqs' => $rfqs,
            'listings' => $listings,
            'listing' => $listing,
        ]);
    }

    public function show(Rfq $rfq): View
    {
        $this->authorize('view', $rfq);

        $rfq->load([
            'listing.batch',
            'buyer',
            'supplier',
            'quotations.offeredBy',
            'quotations.order',
            'conversation',
        ]);

        return view('rfqs.show', [
            'rfq' => $rfq,
        ]);
    }

    public function store(StoreRfqRequest $request): RedirectResponse
    {
        $this->authorize('create', Rfq::class);
        $data = $request->validated();

        try {
            $result = $this->quotationService->submitRfq(
                (int) $data['listing_id'],
                $request->user()->id,
                $data
            );

            return redirect()->route(
                isset($data['conversation_id']) ? 'messages.show' : 'rfqs.show',
                isset($data['conversation_id']) ? $result['conversation']->id : $result['rfq']->id
            )->with('success', "RFQ #{$result['rfq']->id} and its initial offer were recorded in the conversation.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function cancel(Request $request, Rfq $rfq): RedirectResponse
    {
        $this->authorize('cancel', $rfq);

        try {
            $this->quotationService->cancelRfq($rfq->id, $request->user()->id);

            return back()->with('success', "RFQ #{$rfq->id} cancelled.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
