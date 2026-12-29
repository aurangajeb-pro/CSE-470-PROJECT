<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReviewModerationStatus;
use App\Enums\RoleName;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\QualityInspection;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GovernanceService
{
    /** The shared DemoSeeder records inspections through this service; F16 does the work. */
    public function recordQualityInspection(int $batchId, int $actorId, array $data): QualityInspection
    {
        return app(QualityInspectionService::class)->recordQualityInspection($batchId, $actorId, $data);
    }

    public function canReview(int $orderItemId, int $buyerId): bool
    {
        $item = OrderItem::query()->with('order')->find($orderItemId);
        if ($item === null || $item->order === null) {
            return false;
        }
        if ($item->order->buyer_id !== $buyerId || $item->order->status !== OrderStatus::Completed
            || ! isset($item->order->fulfilledItems()[$orderItemId])) {
            return false;
        }

        return ! Review::query()
            ->where('order_item_id', $orderItemId)
            ->where('buyer_id', $buyerId)
            ->exists();
    }

    public function submitReview(int $orderItemId, int $buyerId, array $data): Review
    {
        return DB::transaction(function () use ($orderItemId, $buyerId, $data) {
            /** @var OrderItem $item */
            $item = OrderItem::query()->with('order')->findOrFail($orderItemId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($item->order_id);

            if ($order->buyer_id !== $buyerId || User::query()->findOrFail($buyerId)->isSuspended()) {
                throw new DomainException('You can only review items from your own orders.');
            }
            if ($order->status !== OrderStatus::Completed || ! isset($order->fulfilledItems()[$orderItemId])) {
                throw new DomainException('Only goods received on a completed order can be reviewed.');
            }
            if (Review::query()->where('order_item_id', $orderItemId)->where('buyer_id', $buyerId)->exists()) {
                throw new DomainException('You have already reviewed this order item.');
            }

            $supplierRating = (int) $data['supplier_rating'];
            $materialRating = (int) $data['material_rating'];
            if ($supplierRating < 1 || $supplierRating > 5 || $materialRating < 1 || $materialRating > 5) {
                throw new DomainException('Ratings must be between 1 and 5.');
            }

            return Review::query()->create([
                'order_item_id' => $item->id,
                'buyer_id' => $buyerId,
                'supplier_id' => $order->supplier_id,
                'supplier_rating' => $supplierRating,
                'material_rating' => $materialRating,
                'body' => trim($data['body']),
                'moderation_status' => ReviewModerationStatus::Visible,
            ]);
        });
    }

    public function moderateReview(int $reviewId, int $adminId, ReviewModerationStatus $status, string $reason): Review
    {
        return DB::transaction(function () use ($reviewId, $adminId, $status, $reason) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators may moderate reviews.');
            }

            /** @var Review $review */
            $review = Review::query()->lockForUpdate()->findOrFail($reviewId);
            DB::table('review_moderation_events')->insert([
                'review_id' => $review->id, 'actor_id' => $adminId, 'status' => $status->value,
                'reason' => trim($reason), 'created_at' => now(),
            ]);
            $review->update([
                'moderation_status' => $status,
                'moderation_reason' => trim($reason),
                'moderated_by_user_id' => $adminId,
                'moderated_at' => now(),
            ]);

            return $review->fresh();
        });
    }
}
