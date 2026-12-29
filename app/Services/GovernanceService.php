<?php

namespace App\Services;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Enums\ReviewModerationStatus;
use App\Enums\RoleName;
use App\Exceptions\DomainException;
use App\Models\Dispute;
use App\Models\DisputeUpdate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\QualityInspection;
use App\Models\Review;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

class GovernanceService
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly FinanceService $financeService,
    ) {
    }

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

    public function openDispute(int $orderId, int $actorId, array $details): Dispute
    {
        return DB::transaction(function () use ($orderId, $actorId, $details) {
            /** @var Order $order */
            $order = Order::query()->findOrFail($orderId);
            if (User::query()->findOrFail($actorId)->isSuspended() || ($order->buyer_id !== $actorId && $order->supplier_id !== $actorId)) {
                throw new DomainException('Only order participants may open a dispute.');
            }

            $dispute = Dispute::query()->create([
                'order_id' => $order->id,
                'opened_by_user_id' => $actorId,
                'category' => trim($details['category']),
                'description' => trim($details['description']),
                'supporting_details' => $details['supporting_details'] ?? null,
                'status' => DisputeStatus::Open,
            ]);

            DisputeUpdate::query()->create([
                'dispute_id' => $dispute->id,
                'actor_id' => $actorId,
                'status' => DisputeStatus::Open,
                'notes' => 'Dispute opened: '.trim($details['description']),
            ]);

            $counterpartId = $actorId === $order->buyer_id ? $order->supplier_id : $order->buyer_id;
            $this->notificationService->notifyUser(
                $counterpartId,
                "dispute.updated:{$dispute->id}:opened",
                'dispute',
                $dispute->id,
                "A dispute (#{$dispute->id}) was opened for Order #{$order->id}.",
                'dispute.updated',
                route('disputes.show', $dispute->id)
            );

            return $dispute;
        });
    }

    public function addDisputeUpdate(int $disputeId, int $actorId, ?DisputeStatus $newStatus, string $notes, ?string $resolution = null): Dispute
    {
        return DB::transaction(function () use ($disputeId, $actorId, $newStatus, $notes, $resolution) {
            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            /** @var Dispute $dispute */
            $dispute = Dispute::query()->with('order')->lockForUpdate()->findOrFail($disputeId);
            $order = $dispute->order;

            $isAdmin = $actor->hasRole(RoleName::Admin);
            $isParticipant = $order->buyer_id === $actorId || $order->supplier_id === $actorId;

            if ($actor->isSuspended() || (! $isAdmin && ! $isParticipant)) {
                throw new DomainException('Only order participants or administrators can update this dispute.');
            }
            if (in_array($dispute->status, [DisputeStatus::Resolved, DisputeStatus::Rejected], true)) {
                throw new DomainException('This dispute is already closed.');
            }

            $newStatus ??= $dispute->status;
            if ($newStatus !== $dispute->status) {
                if (! $isAdmin) {
                    throw new DomainException('Only an administrator can change the dispute status.');
                }
                $allowed = match ($dispute->status) {
                    DisputeStatus::Open => [DisputeStatus::UnderReview],
                    DisputeStatus::UnderReview => [DisputeStatus::Resolved, DisputeStatus::Rejected],
                    default => [],
                };
                if (! in_array($newStatus, $allowed, true)) {
                    throw new DomainException('This dispute transition is not allowed.');
                }
            }

            $isClosing = in_array($newStatus, [DisputeStatus::Resolved, DisputeStatus::Rejected], true);
            if ($isClosing && empty(trim((string) $resolution))) {
                throw new DomainException('Closing a dispute requires a recorded administrator resolution.');
            }

            $dispute->update([
                'status' => $newStatus,
                'resolution' => $isClosing ? trim((string) $resolution) : $dispute->resolution,
                'resolved_by_user_id' => $isClosing ? $actorId : $dispute->resolved_by_user_id,
                'closed_at' => $isClosing ? now() : null,
            ]);

            $update = DisputeUpdate::query()->create([
                'dispute_id' => $dispute->id,
                'actor_id' => $actorId,
                'status' => $newStatus,
                'notes' => trim($notes),
            ]);

            foreach ([$order->buyer_id, $order->supplier_id] as $participantId) {
                if ($participantId !== $actorId) {
                    $this->notificationService->notifyUser(
                        $participantId,
                        "dispute.updated:{$update->id}",
                        'dispute',
                        $dispute->id,
                        "Dispute #{$dispute->id} for Order #{$order->id} updated to {$newStatus->value}.",
                        'dispute.updated',
                        route('disputes.show', $dispute->id)
                    );
                }
            }

            return $dispute->fresh(['updates']);
        });
    }

    /**
     * F14: Operational exceptions monitoring (overdue advance orders, unpaid delivered orders,
     * incomplete shipment receipts, open disputes, pending refunds).
     */
    public function operationalExceptions(): array
    {
        $overdueAdvanceOrders = Order::query()
            ->where('status', OrderStatus::Confirmed->value)
            ->whereNotNull('advance_due_at')
            ->where('advance_due_at', '<=', now())
            ->with(['buyer', 'supplier'])
            ->get()
            ->filter(fn (Order $order) => Decimal::comp(
                $this->financeService->approvedPaidAmount($order->id, $order->advance_due_at),
                $order->advance_amount_bdt,
                Decimal::MONEY_SCALE,
            ) < 0);

        $deliveredOrders = Order::query()
            ->whereIn('status', [OrderStatus::Shipped->value, OrderStatus::Delivered->value])
            ->with(['shipments.items', 'shipments.shortageSettlement', 'buyer', 'supplier'])
            ->get()->filter(fn (Order $order) => $order->allShipmentsAccountedFor());

        $unpaidDelivered = [];
        $incompleteReceipts = Order::query()
            ->whereIn('status', [OrderStatus::Processing->value, OrderStatus::Shipped->value, OrderStatus::Delivered->value])
            ->whereHas('shipments', fn ($query) => $query->where(fn ($receipts) => $receipts
                ->whereNotNull('receipt_recorded_at')->orWhereNotNull('delivered_at')))
            ->get()
            ->filter(fn (Order $order) => $order->hasIncompleteReceipt());

        foreach ($deliveredOrders as $order) {
            $balance = $this->financeService->balance($order->id);
            if (Decimal::isPositive($balance, Decimal::MONEY_SCALE)) {
                $unpaidDelivered[] = [
                    'order' => $order,
                    'balance_bdt' => $balance,
                ];
            }
        }

        $openDisputes = Dispute::query()
            ->whereIn('status', [DisputeStatus::Open->value, DisputeStatus::UnderReview->value])
            ->with(['order', 'openedBy'])
            ->orderBy('created_at')
            ->get();

        $pendingRefunds = \App\Models\Refund::query()
            ->where('status', 'pending')
            ->with(['order', 'payment'])
            ->orderBy('created_at')
            ->get();
        $refundsOwed = Order::query()
            ->whereHas('refunds', fn ($refunds) => $refunds->where('status', 'rejected'))
            ->get()
            ->filter(fn (Order $order) => $this->financeService->derivedPaymentState($order) === 'refund_due');

        return [
            'suspended_participant_orders' => Order::query()
                ->whereIn('status', ['confirmed', 'processing', 'shipped', 'delivered'])
                ->where(fn ($query) => $query->whereHas('buyer', fn ($buyer) => $buyer->where('status', 'suspended'))
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->where('status', 'suspended')))
                ->orderBy('id')->get(),
            'overdue_advance_orders' => $overdueAdvanceOrders,
            'unpaid_delivered_orders' => $unpaidDelivered,
            'incomplete_receipt_orders' => $incompleteReceipts,
            'open_disputes' => $openDisputes,
            'pending_refunds' => $pendingRefunds,
            'refunds_owed' => $refundsOwed,
        ];
    }
}
