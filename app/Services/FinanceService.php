<?php

namespace App\Services;

use App\Enums\LedgerEntryType;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\ShipmentShortageSettlement;
use App\Models\UndispatchedSettlement;
use App\Support\Decimal;
use Carbon\CarbonInterface;

class FinanceService
{
    public function __construct(private readonly NotificationService $notificationService)
    {
    }

    public function recordCharge(int $orderId): LedgerEntry
    {
        $opKey = "charge:order:{$orderId}";
        $existing = LedgerEntry::query()->where('operation_key', $opKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        /** @var Order $order */
        $order = Order::query()->findOrFail($orderId);

        return LedgerEntry::query()->create([
            'order_id' => $order->id,
            'type' => LedgerEntryType::Charge,
            'amount_bdt' => Decimal::money($order->total_bdt),
            'source_type' => Order::class,
            'source_id' => $order->id,
            'operation_key' => $opKey,
        ]);
    }

    public function approvedPaidAmount(int $orderId, ?CarbonInterface $reviewedBeforeOrAt = null): string
    {
        $query = Payment::query()
            ->where('order_id', $orderId)
            ->where('status', PaymentStatus::Approved->value);

        if ($reviewedBeforeOrAt !== null) {
            $query->where('reviewed_at', '<=', $reviewedBeforeOrAt);
        }

        $total = '0.00';
        foreach ($query->pluck('amount_bdt') as $amt) {
            $total = Decimal::add($total, $amt, Decimal::MONEY_SCALE);
        }

        return $total;
    }

    public function balance(int $orderId): string
    {
        $entries = LedgerEntry::query()->where('order_id', $orderId)->get();
        $balance = '0.00';

        foreach ($entries as $entry) {
            $balance = match ($entry->type) {
                LedgerEntryType::Charge, LedgerEntryType::Refund => Decimal::add($balance, $entry->amount_bdt, Decimal::MONEY_SCALE),
                LedgerEntryType::Credit, LedgerEntryType::Payment => Decimal::sub($balance, $entry->amount_bdt, Decimal::MONEY_SCALE),
            };
        }

        return $balance;
    }

    public function creditAndRequestRefund(int $orderId, ?int $returnRequestId = null): array
    {
        /** @var Order $order */
        $order = Order::query()->lockForUpdate()->findOrFail($orderId);

        $creditOpKey = "credit:order:{$order->id}";
        $creditEntry = LedgerEntry::query()->where('operation_key', $creditOpKey)->first();

        $remainingCharge = Decimal::sub($order->total_bdt, $order->ledgerEntries()->where('type', LedgerEntryType::Credit->value)->sum('amount_bdt'));
        if ($creditEntry === null && Decimal::isPositive($remainingCharge, Decimal::MONEY_SCALE)) {
            $creditEntry = LedgerEntry::query()->create([
                'order_id' => $order->id,
                'type' => LedgerEntryType::Credit,
                'amount_bdt' => $remainingCharge,
                'source_type' => $returnRequestId !== null ? ReturnRequest::class : Order::class,
                'source_id' => $returnRequestId ?? $order->id,
                'operation_key' => $creditOpKey,
            ]);
        }

        return [
            'credit_entry' => $creditEntry,
            'refunds' => $this->allocateRefunds($order, $creditOpKey, $returnRequestId),
        ];
    }

    public function recordShortageCredit(Order $order, ShipmentShortageSettlement $settlement): void
    {
        $this->recordFulfillmentCredit($order, $settlement, "credit:shipment_shortage:{$settlement->id}");
    }

    public function recordUndispatchedCredit(Order $order, UndispatchedSettlement $settlement): void
    {
        $this->recordFulfillmentCredit($order, $settlement, "credit:undispatched:{$settlement->id}");
    }

    private function recordFulfillmentCredit(Order $order, ShipmentShortageSettlement|UndispatchedSettlement $settlement, string $key): void
    {
        $amount = Decimal::add($settlement->material_credit_bdt, $settlement->delivery_credit_bdt);
        if (! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
            return;
        }

        LedgerEntry::query()->firstOrCreate(['operation_key' => $key], [
            'order_id' => $order->id, 'type' => LedgerEntryType::Credit, 'amount_bdt' => $amount,
            'source_type' => $settlement::class, 'source_id' => $settlement->id,
        ]);
        $this->allocateRefunds($order, $key);
    }

    private function allocateRefunds(Order $order, string $creditKey, ?int $returnRequestId = null): array
    {
        $remaining = $this->unallocatedRefundLiability($order);
        if (! Decimal::isPositive($remaining, Decimal::MONEY_SCALE)) {
            return [];
        }

        $createdRefunds = [];
        $approvedPayments = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Approved->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($approvedPayments as $payment) {
            $opKey = "refund_req:{$creditKey}:payment:{$payment->id}";
            if (Refund::query()->where('operation_key', $opKey)->exists()) {
                continue;
            }

            $available = $this->refundablePaymentAmount($payment);
            $refundable = Decimal::comp($available, $remaining) < 0 ? $available : $remaining;
            if (! Decimal::isPositive($refundable, Decimal::MONEY_SCALE)) {
                continue;
            }

            $refund = Refund::query()->create([
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'return_request_id' => $returnRequestId,
                'amount_bdt' => $refundable,
                'status' => RefundStatus::Pending,
                'operation_key' => $opKey,
            ]);

            $createdRefunds[] = $refund;
            $remaining = Decimal::sub($remaining, $refundable);
            if (Decimal::isZero($remaining, Decimal::MONEY_SCALE)) {
                break;
            }
        }

        if ($createdRefunds !== []) {
            $this->notificationService->notifyUser(
                $order->buyer_id,
                "refund.updated:{$creditKey}:requested",
                'order',
                $order->id,
                "Refund request(s) created for Order #{$order->id}.",
                'refund.updated',
                route('orders.show', $order->id)
            );
        }

        return $createdRefunds;
    }

    private function unallocatedRefundLiability(Order $order): string
    {
        $pending = $order->refunds()->where('status', RefundStatus::Pending->value)->sum('amount_bdt');

        return Decimal::sub(Decimal::sub(0, $this->balance($order->id)), $pending);
    }

    private function refundablePaymentAmount(Payment $payment): string
    {
        $used = Refund::query()->where('payment_id', $payment->id)
            ->whereIn('status', [RefundStatus::Pending->value, RefundStatus::Completed->value])->sum('amount_bdt');

        return Decimal::sub($payment->amount_bdt, $used);
    }
}
