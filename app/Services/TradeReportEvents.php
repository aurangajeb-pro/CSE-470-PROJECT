<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReturnRequestStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\DhakaTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class TradeReportEvents
{
    public function forPeriod(User $actor, array $filters): array
    {
        [$from, $until] = DhakaTime::reportingBounds($filters);
        $orderQuery = Order::query()
            ->with(['items', 'shipments.shortageSettlement', 'buyer', 'supplier', 'payments', 'returnRequests' => fn ($query) => $query
                ->where('status', ReturnRequestStatus::Received->value)])
            ->whereNotNull('completed_at')
            ->whereIn('status', [OrderStatus::Completed->value, OrderStatus::Returned->value]);

        if (! $actor->hasRole('admin')) {
            $orderQuery->where('supplier_id', $actor->id);
        } elseif (! empty($filters['supplier_id'])) {
            $orderQuery->where('supplier_id', $filters['supplier_id']);
        }
        if (! empty($filters['channel'])) {
            $orderQuery->where('channel', $filters['channel']);
        }

        if ($from !== null || $until !== null) {
            $orderQuery->where(function ($query) use ($from, $until): void {
                $query->where(function ($sale) use ($from, $until): void {
                    $this->limitToPeriod($sale, 'completed_at', $from, $until);
                })->orWhereHas('returnRequests', function ($return) use ($from, $until): void {
                    $return->where('status', ReturnRequestStatus::Received->value)->whereNotNull('received_at');
                    $this->limitToPeriod($return, 'received_at', $from, $until);
                });
            });
        }

        $events = [];
        foreach ($orderQuery->get() as $order) {
            $fulfilled = $order->fulfilledItems();
            if ($fulfilled === []) {
                continue;
            }
            if ($this->isInPeriod($order->completed_at, $from, $until)) {
                $events[] = ['type' => 'sale', 'at' => $order->completed_at, 'order' => $order, 'return_id' => null, 'items' => $fulfilled];
            }
            $return = $order->returnRequests->first();
            if ($return?->received_at !== null && $this->isInPeriod($return->received_at, $from, $until)) {
                $events[] = ['type' => 'return', 'at' => $return->received_at, 'order' => $order, 'return_id' => $return->id, 'items' => $fulfilled];
            }
        }

        usort($events, fn (array $a, array $b) => ($b['at'] <=> $a['at'])
            ?: ($b['order']->id <=> $a['order']->id)
            ?: ($b['type'] <=> $a['type']));

        return $events;
    }

    private function limitToPeriod(Builder $query, string $column, ?CarbonInterface $from, ?CarbonInterface $until): void
    {
        if ($from !== null) {
            $query->where($column, '>=', $from);
        }
        if ($until !== null) {
            $query->where($column, '<', $until);
        }
    }

    private function isInPeriod(CarbonInterface $date, ?CarbonInterface $from, ?CarbonInterface $until): bool
    {
        return ($from === null || $date->gte($from)) && ($until === null || $date->lt($until));
    }
}
