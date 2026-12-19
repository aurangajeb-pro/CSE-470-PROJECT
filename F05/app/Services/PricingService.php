<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\SaleUnit;
use App\Exceptions\DomainException;
use App\Models\Batch;
use App\Models\Order;
use App\Support\Decimal;
use App\Support\DhakaTime;

class PricingService
{
    /**
     * Calculate break-even and suggested price: price = cost / (1 - m), where 0 <= m < 1.
     */
    public function calculateSuggestedPrice(
        Batch $batch,
        string $saleUnit,
        ?string $kgPerBundle,
        string $targetMarginRatio
    ): array {
        $unit = SaleUnit::tryFrom($saleUnit) ?? throw new DomainException('Choose kg or bundle for pricing.');
        $costPerKg = Decimal::money($batch->cost_per_kg_bdt);

        if ($unit === SaleUnit::Bundle) {
            $bundleKg = Decimal::qty($kgPerBundle ?? '0');
            if (! Decimal::isPositive($bundleKg, Decimal::QTY_SCALE)) {
                throw new DomainException('Bundle pricing requires a positive kg per bundle conversion.');
            }
            $breakEven = Decimal::mul($costPerKg, $bundleKg, Decimal::MONEY_SCALE);
        } else {
            $breakEven = $costPerKg;
        }

        $margin = Decimal::normalize($targetMarginRatio, 4);
        if (Decimal::comp($margin, '0', 4) < 0 || Decimal::comp($margin, '1', 4) >= 0) {
            throw new DomainException('Target gross margin must satisfy 0 <= m < 1 (e.g. 0.20 for 20%).');
        }

        $denominator = Decimal::sub('1', $margin, 4);
        $suggestedPrice = Decimal::div($breakEven, $denominator, Decimal::MONEY_SCALE);

        return [
            'sale_unit' => $unit->value,
            'break_even_bdt' => $breakEven,
            'target_margin' => $margin,
            'suggested_price_bdt' => $suggestedPrice,
        ];
    }

    /**
     * Historical platform price trends from completed order items.
     */
    public function priceTrends(array $filters = []): array
    {
        $query = Order::query()->with(['items', 'shipments.shortageSettlement'])
            ->whereIn('status', [OrderStatus::Completed->value, OrderStatus::Returned->value])
            ->whereNotNull('completed_at');

        [$from, $until] = DhakaTime::reportingBounds($filters);
        if ($from !== null) {
            $query->where('orders.completed_at', '>=', $from);
        }
        if ($until !== null) {
            $query->where('orders.completed_at', '<', $until);
        }

        $rows = $query->orderBy('completed_at')->get()->flatMap(fn (Order $order) => array_values(array_map(
            fn (array $line) => ['item' => $line['item'], 'completed_at' => $order->completed_at],
            $order->fulfilledItems(),
        )));

        $grouped = [];
        foreach ($rows as $sale) {
            $row = $sale['item'];
            $snapshot = $row->material_snapshot;

            $material = (string) ($snapshot['material_type'] ?? 'Unknown');
            $condition = (string) ($snapshot['condition'] ?? 'Unknown');
            $saleUnit = $row->sale_unit instanceof SaleUnit ? $row->sale_unit->value : (string) $row->sale_unit;

            if (! empty($filters['material_type']) && stripos($material, (string) $filters['material_type']) === false) {
                continue;
            }
            if (! empty($filters['condition']) && stripos($condition, (string) $filters['condition']) === false) {
                continue;
            }
            if (! empty($filters['sale_unit']) && $saleUnit !== $filters['sale_unit']) {
                continue;
            }

            $bundleKg = $saleUnit === SaleUnit::Bundle->value ? $row->kg_per_bundle : null;
            $period = $sale['completed_at']->setTimezone(DhakaTime::timezone())->format('Y-m');
            $key = "{$material}|{$condition}|{$saleUnit}|{$bundleKg}|{$period}";

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'material_type' => $material,
                    'condition' => $condition,
                    'sale_unit' => $saleUnit,
                    'kg_per_bundle' => $bundleKg,
                    'period' => $period,
                    'sample_size' => 0,
                    'price_sum' => '0.00',
                    'min_price_bdt' => $row->unit_price_bdt,
                    'max_price_bdt' => $row->unit_price_bdt,
                ];
            }

            $grouped[$key]['sample_size']++;
            $grouped[$key]['price_sum'] = Decimal::add($grouped[$key]['price_sum'], $row->unit_price_bdt, Decimal::MONEY_SCALE);
            if (Decimal::comp($row->unit_price_bdt, $grouped[$key]['min_price_bdt'], Decimal::MONEY_SCALE) < 0) {
                $grouped[$key]['min_price_bdt'] = Decimal::money($row->unit_price_bdt);
            }
            if (Decimal::comp($row->unit_price_bdt, $grouped[$key]['max_price_bdt'], Decimal::MONEY_SCALE) > 0) {
                $grouped[$key]['max_price_bdt'] = Decimal::money($row->unit_price_bdt);
            }
        }

        return collect($grouped)->map(function (array $group): array {
            $group['avg_price_bdt'] = Decimal::div($group['price_sum'], (string) $group['sample_size'], Decimal::MONEY_SCALE);
            unset($group['price_sum']);

            return $group;
        })->values()->all();
    }
}
