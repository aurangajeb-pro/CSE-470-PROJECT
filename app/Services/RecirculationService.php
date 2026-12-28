<?php

namespace App\Services;

use App\Enums\SaleUnit;
use App\Models\User;
use App\Support\Decimal;
use App\Support\DhakaTime;

/**
 * F13: Transaction-based Textile Recirculation & Sustainability Analytics.
 * Does NOT add incompatible sale units together and makes NO unsupported carbon-savings claims.
 */
class RecirculationService
{
    public function __construct(private readonly TradeReportEvents $reportEvents) {}

    public function summarize(User $actor, array $filters = []): array
    {
        $groups = [];

        foreach ($this->reportEvents->forPeriod($actor, $filters) as $event) {
            $isReceivedReturn = $event['type'] === 'return';

            foreach ($event['items'] as $line) {
                $item = $line['item'];
                $material = (string) ($item->material_snapshot['material_type'] ?? 'Unknown');
                $unit = $item->sale_unit instanceof SaleUnit ? $item->sale_unit->value : (string) $item->sale_unit;
                $bundleKg = $unit === SaleUnit::Bundle->value ? $item->kg_per_bundle : null;
                $key = "{$material}|{$unit}|{$bundleKg}";

                if (! isset($groups[$key])) {
                    $groups[$key] = [
                        'material_type' => $material,
                        'sale_unit' => $unit,
                        'kg_per_bundle' => $bundleKg,
                        'sold_quantity' => '0.000',
                        'returned_quantity' => '0.000',
                        'net_quantity' => '0.000',
                        'sold_kg' => '0.000',
                        'returned_kg' => '0.000',
                        'net_kg' => '0.000',
                        'recovered_value_bdt' => '0.00',
                        'returned_value_bdt' => '0.00',
                        'net_recovered_value_bdt' => '0.00',
                    ];
                }

                if ($isReceivedReturn) {
                    $groups[$key]['returned_quantity'] = Decimal::add($groups[$key]['returned_quantity'], $line['quantity'], Decimal::QTY_SCALE);
                    $groups[$key]['returned_kg'] = Decimal::add($groups[$key]['returned_kg'], $line['kg'], Decimal::QTY_SCALE);
                    $groups[$key]['returned_value_bdt'] = Decimal::add($groups[$key]['returned_value_bdt'], $line['material_revenue_bdt'], Decimal::MONEY_SCALE);
                } else {
                    $groups[$key]['sold_quantity'] = Decimal::add($groups[$key]['sold_quantity'], $line['quantity'], Decimal::QTY_SCALE);
                    $groups[$key]['sold_kg'] = Decimal::add($groups[$key]['sold_kg'], $line['kg'], Decimal::QTY_SCALE);
                    $groups[$key]['recovered_value_bdt'] = Decimal::add($groups[$key]['recovered_value_bdt'], $line['material_revenue_bdt'], Decimal::MONEY_SCALE);
                }
            }
        }

        $totalNetKg = '0.000';
        $totalNetValue = '0.00';

        foreach ($groups as $key => $row) {
            $netQty = Decimal::sub($row['sold_quantity'], $row['returned_quantity'], Decimal::QTY_SCALE);
            $netKg = Decimal::sub($row['sold_kg'], $row['returned_kg'], Decimal::QTY_SCALE);
            $netValue = Decimal::sub($row['recovered_value_bdt'], $row['returned_value_bdt'], Decimal::MONEY_SCALE);

            $groups[$key]['net_quantity'] = $netQty;
            $groups[$key]['net_kg'] = $netKg;
            $groups[$key]['net_recovered_value_bdt'] = $netValue;

            $totalNetKg = Decimal::add($totalNetKg, $netKg, Decimal::QTY_SCALE);
            $totalNetValue = Decimal::add($totalNetValue, $netValue, Decimal::MONEY_SCALE);
        }

        return [
            'generated_at' => DhakaTime::format(now()),
            'calculation_basis' => 'Sales count goods actually received at order completion. Returns subtract those goods on physical receipt, using Bangladesh dates. Bundle counts are grouped by bundle weight and mass is reported in kg.',
            'total_net_kg' => $totalNetKg,
            'total_net_recovered_value_bdt' => $totalNetValue,
            'groups' => array_values($groups),
        ];
    }
}
