<?php

namespace App\Services;

use App\Models\User;
use App\Support\Decimal;
use App\Support\DhakaTime;

/**
 * F12: Non-persistent Sales, Revenue, and Gross Profit Report service.
 */
class ReportService
{
    public function __construct(
        private readonly FinanceService $financeService,
        private readonly TradeReportEvents $reportEvents,
    ) {
    }

    public function generateSalesReport(User $actor, array $filters = []): array
    {
        $completedCount = 0;
        $returnedCount = 0;
        $grossRevenue = '0.00';
        $returnedRevenue = '0.00';
        $grossProfit = '0.00';
        $returnedProfit = '0.00';
        $totalKgSold = '0.000';
        $totalKgReturned = '0.000';

        $rows = [];

        foreach ($this->reportEvents->forPeriod($actor, $filters) as $event) {
            $order = $event['order'];
            $isReturned = $event['type'] === 'return';

            $orderItemRevenue = '0.00';
            $orderItemCost = '0.00';
            $orderKg = '0.000';

            foreach ($event['items'] as $line) {
                $orderItemRevenue = Decimal::add($orderItemRevenue, $line['material_revenue_bdt'], Decimal::MONEY_SCALE);
                $itemCost = Decimal::mul($line['quantity'], $line['item']->unit_cost_bdt, Decimal::MONEY_SCALE);
                $orderItemCost = Decimal::add($orderItemCost, $itemCost, Decimal::MONEY_SCALE);
                $orderKg = Decimal::add($orderKg, $line['kg'], Decimal::QTY_SCALE);
            }

            $orderProfit = Decimal::sub($orderItemRevenue, $orderItemCost, Decimal::MONEY_SCALE);

            if ($isReturned) {
                $returnedCount++;
                $returnedRevenue = Decimal::add($returnedRevenue, $orderItemRevenue, Decimal::MONEY_SCALE);
                $returnedProfit = Decimal::add($returnedProfit, $orderProfit, Decimal::MONEY_SCALE);
                $totalKgReturned = Decimal::add($totalKgReturned, $orderKg, Decimal::QTY_SCALE);
            } else {
                $completedCount++;
                $grossRevenue = Decimal::add($grossRevenue, $orderItemRevenue, Decimal::MONEY_SCALE);
                $grossProfit = Decimal::add($grossProfit, $orderProfit, Decimal::MONEY_SCALE);
                $totalKgSold = Decimal::add($totalKgSold, $orderKg, Decimal::QTY_SCALE);
            }

            $shortage = $order->shortageAdjustments();
            $materialShortageCredit = '0.00';
            if (! $isReturned) {
                foreach ($shortage['items'] as $item) {
                    $materialShortageCredit = Decimal::add($materialShortageCredit, $item['material_credit_bdt']);
                }
            }

            $rows[] = [
                'order_id' => $order->id,
                'event_type' => $event['type'],
                'return_id' => $event['return_id'],
                'channel' => $order->channel->value,
                'status' => $order->status->value,
                'payment_state' => $this->financeService->derivedPaymentState($order),
                'buyer_name' => $order->buyer_snapshot['name'] ?? $order->buyer?->name ?? 'N/A',
                'supplier_name' => $order->supplier_snapshot['name'] ?? $order->supplier?->name ?? 'N/A',
                'quantity_kg' => $isReturned ? Decimal::sub(0, $orderKg, Decimal::QTY_SCALE) : $orderKg,
                'item_revenue_bdt' => $isReturned ? Decimal::sub(0, $orderItemRevenue) : $orderItemRevenue,
                'item_cost_bdt' => $isReturned ? Decimal::sub(0, $orderItemCost) : $orderItemCost,
                'gross_profit_bdt' => $isReturned ? Decimal::sub(0, $orderProfit) : $orderProfit,
                'delivery_charge_bdt' => $order->delivery_charge_bdt,
                'material_shortage_credit_bdt' => $materialShortageCredit,
                'delivery_shortage_credit_bdt' => $isReturned ? '0.00' : $shortage['delivery_credit_bdt'],
                'material_undispatched_credit_bdt' => $isReturned ? '0.00' : ($order->undispatchedSettlement?->material_credit_bdt ?? '0.00'),
                'delivery_undispatched_credit_bdt' => $isReturned ? '0.00' : ($order->undispatchedSettlement?->delivery_credit_bdt ?? '0.00'),
                'approved_paid_bdt' => $this->financeService->approvedPaidAmount($order->id),
                'balance_bdt' => $this->financeService->balance($order->id),
                'event_at_dhaka' => DhakaTime::format($event['at']),
            ];
        }

        return [
            'generated_at' => DhakaTime::format(now()),
            'filters' => $filters,
            'summary' => [
                'completed_orders' => $completedCount,
                'returned_orders' => $returnedCount,
                'gross_revenue_bdt' => $grossRevenue,
                'returned_revenue_bdt' => $returnedRevenue,
                'net_revenue_bdt' => Decimal::sub($grossRevenue, $returnedRevenue, Decimal::MONEY_SCALE),
                'gross_profit_bdt' => $grossProfit,
                'returned_profit_bdt' => $returnedProfit,
                'net_gross_profit_bdt' => Decimal::sub($grossProfit, $returnedProfit, Decimal::MONEY_SCALE),
                'gross_kg' => $totalKgSold,
                'returned_kg' => $totalKgReturned,
                'net_kg' => Decimal::sub($totalKgSold, $totalKgReturned, Decimal::QTY_SCALE),
            ],
            'rows' => $rows,
        ];
    }

    public function toCsv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [
            'Order ID',
            'Event',
            'Return ID',
            'Channel',
            'Order Status',
            'Payment State',
            'Buyer',
            'Supplier',
            'Quantity (kg)',
            'Item Revenue (BDT)',
            'Item Cost (BDT)',
            'Gross Profit (BDT)',
            'Original Delivery Charge (BDT)',
            'Material Shortage Credit at Completion (BDT)',
            'Delivery Shortage Credit at Completion (BDT)',
            'Undispatched Material Credit at Completion (BDT)',
            'Undispatched Delivery Credit at Completion (BDT)',
            'Current Approved Paid (BDT)',
            'Current Ledger Balance (BDT)',
            'Event time (Asia/Dhaka)',
        ], escape: '');

        foreach ($report['rows'] as $row) {
            fputcsv($handle, [
                $row['order_id'],
                $row['event_type'],
                $row['return_id'],
                $row['channel'],
                $row['status'],
                $row['payment_state'],
                $this->spreadsheetText($row['buyer_name']),
                $this->spreadsheetText($row['supplier_name']),
                $row['quantity_kg'],
                $row['item_revenue_bdt'],
                $row['item_cost_bdt'],
                $row['gross_profit_bdt'],
                $row['delivery_charge_bdt'],
                $row['material_shortage_credit_bdt'],
                $row['delivery_shortage_credit_bdt'],
                $row['material_undispatched_credit_bdt'],
                $row['delivery_undispatched_credit_bdt'],
                $row['approved_paid_bdt'],
                $row['balance_bdt'],
                $row['event_at_dhaka'],
            ], escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function spreadsheetText(string $value): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value;
    }
}
