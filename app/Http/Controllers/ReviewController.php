<?php

namespace App\Http\Controllers;

use App\Enums\ReviewModerationStatus;
use App\Exceptions\DomainException;
use App\Http\Requests\StoreReviewRequest;
use App\Models\Review;
use App\Services\GovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(
        private readonly GovernanceService $governanceService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $reviews = Review::query()
            ->with(['orderItem.order', 'buyer', 'supplier', 'moderatedBy'])
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('moderation_status', ReviewModerationStatus::Visible->value)
                        ->orWhere('buyer_id', $user->id)
                        ->orWhere('supplier_id', $user->id);
                });
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('reviews.index', [
            'reviews' => $reviews,
            'history' => $user->hasRole('admin') ? DB::table('review_moderation_events')
                ->whereIn('review_id', $reviews->pluck('id'))->orderByDesc('id')->get()->groupBy('review_id') : collect(),
        ]);
    }

    public function store(StoreReviewRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->governanceService->submitReview(
                (int) $data['order_item_id'],
                $request->user()->id,
                $data
            );

            return back()->with('success', 'Review submitted.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function moderate(Request $request, Review $review): RedirectResponse
    {
        $this->authorize('moderate', $review);

        $data = $request->validate([
            'moderation_status' => ['required', 'in:visible,hidden'],
            'moderation_reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->governanceService->moderateReview(
                $review->id,
                $request->user()->id,
                ReviewModerationStatus::from($data['moderation_status']),
                $data['moderation_reason']
            );

            return back()->with('success', "Review #{$review->id} moderation updated while retaining original review.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
