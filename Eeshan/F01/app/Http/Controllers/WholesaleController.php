<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Enums\RecordStatus;
use App\Enums\ReviewModerationStatus;
use App\Models\Listing;
use App\Models\Review;
use Illuminate\View\View;

class WholesaleController extends Controller
{
    public function index(): View
    {
        $listings = Listing::query()
            ->with(['batch.latestQualityInspection.recordedBy', 'supplier.businessVerifications'])
            ->where('channel', Channel::B2b->value)
            ->availableForTrade()
            ->orderByDesc('created_at')
            ->paginate(12);

        return view('marketplace.wholesale', [
            'listings' => $listings,
        ]);
    }

    public function show(Listing $listing): View
    {
        abort_unless($listing->channel === Channel::B2b, 404);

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

        return view('marketplace.wholesale-show', [
            'listing' => $listing,
            'reviews' => $reviews,
        ]);
    }
}
