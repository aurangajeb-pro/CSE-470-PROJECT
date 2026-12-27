<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Enums\RecordStatus;
use App\Enums\ReviewModerationStatus;
use App\Exceptions\DomainException;
use App\Http\Requests\DirectOrderRequest;
use App\Models\Listing;
use App\Models\Review;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SmallLotController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {
    }

    public function index(): View
    {
        $listings = Listing::query()
            ->with(['batch.latestQualityInspection.recordedBy', 'supplier.businessVerifications'])
            ->where('channel', Channel::B2c->value)
            ->availableForTrade()
            ->orderByDesc('created_at')
            ->paginate(12);

        return view('marketplace.small-lots', [
            'listings' => $listings,
        ]);
    }

    public function show(Listing $listing): View
    {
        abort_unless($listing->channel === Channel::B2c, 404);

        $listing->load([
            'batch.latestQualityInspection.recordedBy',
            'supplier.businessVerifications',
        ]);

        $reviews = Review::query()
            ->with('buyer')
            ->where('supplier_id', $listing->supplier_id)
            ->where('moderation_status', ReviewModerationStatus::Visible->value)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('marketplace.small-lot-show', [
            'listing' => $listing,
            'reviews' => $reviews,
        ]);
    }

    public function checkout(DirectOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $order = $this->orderService->createDirect(
                (int) $data['listing_id'],
                $request->user()->id,
                (string) $data['quantity'],
                (string) $data['delivery_address'],
                $data['checkout_key'],
                isset($data['expected_price']) ? (string) $data['expected_price'] : null,
            );

            return redirect()->route('orders.show', $order->id)
                ->with('success', "Direct Order #{$order->id} confirmed. Submit full advance payment within 48 hours.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }
}
