<?php

namespace App\Services;

use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptType;
use App\Enums\RefundStatus;
use App\Enums\RoleName;
use App\Exceptions\DomainException;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\ShipmentShortageSettlement;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class FinanceService
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {
    }

    /**
     * Must be called inside checkout's active transaction.
     */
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

    /**
     * Must be called inside checkout's active transaction.
     */
    public function issueInvoice(int $orderId): Invoice
    {
        $existing = Invoice::query()->where('order_id', $orderId)->first();
        if ($existing !== null) {
            return $existing;
        }

        /** @var Order $order */
        $order = Order::query()->findOrFail($orderId);
        $now = now();
        $number = sprintf('INV-%s-%06d', $now->format('Y'), $order->id);

        return Invoice::query()->create([
            'order_id' => $order->id,
            'invoice_number' => $number,
            'issued_at' => $now,
            'total_bdt' => Decimal::money($order->total_bdt),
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

    /**
     * Ledger balance = charges - credits - approved payments + completed refunds.
     * Positive = buyer owes; negative = refund owed; zero = settled.
     */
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

    public function derivedPaymentState(Order $order): string
    {
        $balance = $this->balance($order->id);
        if (Decimal::comp($balance, 0) < 0) {
            return Decimal::isPositive($this->unallocatedRefundLiability($order), Decimal::MONEY_SCALE)
                ? 'refund_due' : 'refund_pending';
        }
        if (Decimal::isZero($balance, Decimal::MONEY_SCALE)) {
            return $order->ledgerEntries()->where('type', LedgerEntryType::Credit->value)->exists()
                ? 'settled_after_credit' : 'paid';
        }

        if (Decimal::isPositive($this->approvedPaidAmount($order->id), Decimal::MONEY_SCALE)) {
            return 'partially_paid';
        }

        return 'unpaid';
    }

    public function submitPayment(int $orderId, int $buyerId, array $details): Payment
    {
        $result = DB::transaction(function () use ($orderId, $buyerId, $details) {
            /** @var User $buyer */
            $buyer = User::query()->findOrFail($buyerId);
            if ($buyer->isSuspended()) {
                throw new DomainException('Suspended accounts cannot submit payments.');
            }

            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->buyer_id !== $buyerId) {
                throw new DomainException('Only the order buyer may submit a simulated payment.');
            }
            if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned, OrderStatus::Completed], true)) {
                throw new DomainException('Cannot submit payment for a cancelled, returned, or completed order.');
            }
            if (app(OrderService::class)->expireUnpaidInCurrentTransaction($order) !== null) {
                return new DomainException('The 48-hour advance deadline expired and this order has been cancelled.');
            }

            $amount = Decimal::money($details['amount_bdt']);
            if (! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
                throw new DomainException('Payment amount must be positive.');
            }

            $remainingOrderTotal = $this->balance($order->id);
            if (Decimal::comp($amount, $remainingOrderTotal, Decimal::MONEY_SCALE) > 0) {
                throw new DomainException('Payment amount exceeds the remaining payable ledger balance.');
            }

            return Payment::query()->create([
                'order_id' => $order->id,
                'submitted_by_user_id' => $buyerId,
                'amount_bdt' => $amount,
                'payment_method' => trim($details['payment_method']),
                'reference' => trim($details['reference']),
                'status' => PaymentStatus::Pending,
            ]);
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    /**
     * Admin approves a pending simulated payment.
     * Serializes against Order lock; if 48h advance deadline passed without meeting advance,
     * commits auto-cancellation first via OrderService before throwing DomainException.
     */
    public function recordVerifiedPayment(int $orderId, int $adminId, array $details): Payment
    {
        $result = DB::transaction(function () use ($orderId, $adminId, $details) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $admin = User::query()->findOrFail($adminId);
            if (! $admin->isActive() || ! $admin->hasRole(RoleName::Admin) || ! $order->buyer->isSuspended()) {
                throw new DomainException('An active administrator and a suspended buyer are required.');
            }
            if (app(OrderService::class)->expireUnpaidInCurrentTransaction($order) !== null) {
                return new DomainException('The 48-hour advance deadline expired and the order was cancelled.');
            }
            $reason = trim($details['reason']);
            $reference = trim($details['reference']);
            $method = trim($details['payment_method']);
            $amount = Decimal::money($details['amount_bdt']);
            if ($reason === '' || $reference === '' || $method === '' || trim($details['evidence_path']) === ''
                || ! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
                throw new DomainException('Enter a positive amount, a payment method, a transaction reference, a reason and genuine evidence.');
            }
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(lower(?), 0))', [$reference]);
            if (Payment::query()->whereRaw('lower(trim(reference)) = lower(?)', [$reference])
                ->where('status', '!=', PaymentStatus::Rejected->value)->exists()) {
                throw new DomainException('This payment reference is already recorded. Review the existing payment instead.');
            }
            $payment = $order->payments()->create([
                'submitted_by_user_id' => $adminId, 'amount_bdt' => $amount, 'reference' => $reference,
                'payment_method' => $method, 'status' => PaymentStatus::Pending,
            ]);
            DB::table('supervised_payment_evidence')->insert([
                'payment_id' => $payment->id, 'administrator_id' => $adminId, 'recorded_at' => now(),
                'reason' => $reason, 'evidence_path' => $details['evidence_path'],
            ]);

            return $this->approvePayment($payment->id, $adminId);
        });
        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    public function approvePayment(int $paymentId, int $adminId): Payment
    {
        $result = DB::transaction(function () use ($paymentId, $adminId) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators may approve payments.');
            }

            /** @var Payment $paymentLookup */
            $paymentLookup = Payment::query()->findOrFail($paymentId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($paymentLookup->order_id);
            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::Pending) {
                throw new DomainException('Only pending payments can be approved.');
            }

            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(lower(?), 0))', [trim($payment->reference)]);
            if (Payment::query()->whereKeyNot($payment->id)->where('status', PaymentStatus::Approved->value)
                ->whereRaw('lower(trim(reference)) = lower(?)', [trim($payment->reference)])
                ->whereHas('supervisedEvidence')->exists()) {
                throw new DomainException('This transaction reference was already credited as a verified payment.');
            }

            if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned, OrderStatus::Completed], true)) {
                throw new DomainException('Cannot approve payment on a cancelled, returned, or completed order.');
            }

            if ($order->status === OrderStatus::Confirmed && $order->advance_due_at !== null && now()->greaterThanOrEqualTo($order->advance_due_at)) {
                $paidByDeadline = $this->approvedPaidAmount($order->id, $order->advance_due_at);
                if (Decimal::comp($paidByDeadline, $order->advance_amount_bdt, Decimal::MONEY_SCALE) < 0) {
                    app(OrderService::class)->expireUnpaidInCurrentTransaction($order, null);

                    return ['expired' => true, 'payment' => null];
                }
            }

            if (Decimal::comp($payment->amount_bdt, $this->balance($order->id), Decimal::MONEY_SCALE) > 0) {
                throw new DomainException('Approving this payment would exceed the remaining payable ledger balance.');
            }

            $now = now();
            $payment->update([
                'status' => PaymentStatus::Approved,
                'reviewed_by_user_id' => $adminId,
                'reviewed_at' => $now,
            ]);

            $opKey = "payment:{$payment->id}";
            if (! LedgerEntry::query()->where('operation_key', $opKey)->exists()) {
                LedgerEntry::query()->create([
                    'order_id' => $order->id,
                    'type' => LedgerEntryType::Payment,
                    'amount_bdt' => Decimal::money($payment->amount_bdt),
                    'source_type' => Payment::class,
                    'source_id' => $payment->id,
                    'operation_key' => $opKey,
                ]);
            }

            if (! Receipt::query()->where('payment_id', $payment->id)->exists()) {
                Receipt::query()->create([
                    'receipt_number' => sprintf('RCPT-P-%s-%06d', $now->format('Y'), $payment->id),
                    'payment_id' => $payment->id,
                    'refund_id' => null,
                    'receipt_type' => ReceiptType::Payment,
                    'amount_bdt' => Decimal::money($payment->amount_bdt),
                    'issued_at' => $now,
                ]);
            }

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "payment.reviewed:{$payment->id}:approved",
                'order',
                $order->id,
                "Payment #{$payment->id} ({$payment->amount_bdt} BDT) for Order #{$order->id} was approved.",
                'payment.reviewed',
                route('orders.show', $order->id)
            );
            $this->notificationService->notifyUser(
                $order->supplier_id,
                "payment.reviewed:supplier:{$payment->id}:approved",
                'order',
                $order->id,
                "A payment of {$payment->amount_bdt} BDT was approved for Order #{$order->id}.",
                'payment.reviewed',
                route('orders.show', $order->id)
            );

            return ['expired' => false, 'payment' => $payment->fresh()];
        });

        if ($result['expired']) {
            throw new DomainException('The 48-hour advance payment deadline expired; the order has been automatically cancelled and the payment cannot be approved.');
        }

        return $result['payment'];
    }

    public function rejectPayment(int $paymentId, int $adminId): Payment
    {
        return DB::transaction(function () use ($paymentId, $adminId) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators may reject payments.');
            }

            /** @var Payment $paymentLookup */
            $paymentLookup = Payment::query()->findOrFail($paymentId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($paymentLookup->order_id);
            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::Pending) {
                throw new DomainException('Only pending payments can be rejected.');
            }

            $payment->update([
                'status' => PaymentStatus::Rejected,
                'reviewed_by_user_id' => $adminId,
                'reviewed_at' => now(),
            ]);

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "payment.reviewed:{$payment->id}:rejected",
                'order',
                $order->id,
                "Your simulated payment #{$payment->id} ({$payment->amount_bdt} BDT) for Order #{$order->id} was rejected.",
                'payment.reviewed',
                route('orders.show', $order->id)
            );

            return $payment->fresh();
        });
    }

    /**
     * Credit the remaining original charge after any shortage credits.
     * Must be called inside caller's active transaction with Order locked.
     */
    public function creditAndRequestRefund(int $orderId, string $reason, ?int $returnRequestId = null): array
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
            'refunds' => $this->allocateRefunds($order, $creditOpKey, $reason, $returnRequestId),
        ];
    }

    /** The caller holds the order lock until the settlement, credit and refund requests commit. */
    public function recordShortageCredit(Order $order, ShipmentShortageSettlement $settlement): void
    {
        $this->recordFulfillmentCredit($order, $settlement, "credit:shipment_shortage:{$settlement->id}", 'permanent shipment shortage');
    }

    public function recordUndispatchedCredit(Order $order, \App\Models\UndispatchedSettlement $settlement): void
    {
        $this->recordFulfillmentCredit($order, $settlement, "credit:undispatched:{$settlement->id}", 'permanently undispatched remainder');
    }

    private function recordFulfillmentCredit(Order $order, ShipmentShortageSettlement|\App\Models\UndispatchedSettlement $settlement, string $key, string $reason): void
    {
        $amount = Decimal::add($settlement->material_credit_bdt, $settlement->delivery_credit_bdt);
        if (! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
            return;
        }

        LedgerEntry::query()->firstOrCreate(['operation_key' => $key], [
            'order_id' => $order->id, 'type' => LedgerEntryType::Credit, 'amount_bdt' => $amount,
            'source_type' => $settlement::class, 'source_id' => $settlement->id,
        ]);
        $this->allocateRefunds($order, $key, $reason);
    }

    private function allocateRefunds(Order $order, string $creditKey, string $reason, ?int $returnRequestId = null): array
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
                "Refund request(s) created for Order #{$order->id} ({$reason}).",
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

    public function completeRefund(int $refundId, int $adminId): Refund
    {
        return DB::transaction(function () use ($refundId, $adminId) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators may complete simulated refunds.');
            }

            /** @var Refund $refundLookup */
            $refundLookup = Refund::query()->findOrFail($refundId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($refundLookup->order_id);
            /** @var Refund $refund */
            $refund = Refund::query()->lockForUpdate()->findOrFail($refundId);
            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);

            if ($refund->status !== RefundStatus::Pending) {
                throw new DomainException('Only pending refunds can be completed.');
            }
            if ($payment->status !== PaymentStatus::Approved || $payment->order_id !== $order->id) {
                throw new DomainException('Refund must reference an approved payment on the same order.');
            }
            if (Decimal::comp($refund->amount_bdt, Decimal::sub(0, $this->balance($order->id))) > 0) {
                throw new DomainException('Refund amount exceeds the outstanding ledger liability.');
            }

            $completedSumForPayment = '0.00';
            foreach (
                Refund::query()
                    ->where('payment_id', $payment->id)
                    ->where('status', RefundStatus::Completed->value)
                    ->pluck('amount_bdt') as $amt
            ) {
                $completedSumForPayment = Decimal::add($completedSumForPayment, $amt, Decimal::MONEY_SCALE);
            }

            if (Decimal::comp(Decimal::add($completedSumForPayment, $refund->amount_bdt, Decimal::MONEY_SCALE), $payment->amount_bdt, Decimal::MONEY_SCALE) > 0) {
                throw new DomainException('Refund total cannot exceed approved payment amount.');
            }

            $now = now();
            $refund->update([
                'status' => RefundStatus::Completed,
                'reviewed_by_user_id' => $adminId,
                'completed_at' => $now,
            ]);

            $opKey = "refund:complete:{$refund->id}";
            if (! LedgerEntry::query()->where('operation_key', $opKey)->exists()) {
                LedgerEntry::query()->create([
                    'order_id' => $order->id,
                    'type' => LedgerEntryType::Refund,
                    'amount_bdt' => Decimal::money($refund->amount_bdt),
                    'source_type' => Refund::class,
                    'source_id' => $refund->id,
                    'operation_key' => $opKey,
                ]);
            }

            if (! Receipt::query()->where('refund_id', $refund->id)->exists()) {
                Receipt::query()->create([
                    'receipt_number' => sprintf('RCPT-R-%s-%06d', $now->format('Y'), $refund->id),
                    'payment_id' => null,
                    'refund_id' => $refund->id,
                    'receipt_type' => ReceiptType::Refund,
                    'amount_bdt' => Decimal::money($refund->amount_bdt),
                    'issued_at' => $now,
                ]);
            }

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "refund.updated:{$refund->id}:completed",
                'order',
                $order->id,
                "Simulated refund #{$refund->id} ({$refund->amount_bdt} BDT) for Order #{$order->id} has been completed.",
                'refund.updated',
                route('orders.show', $order->id)
            );

            return $refund->fresh();
        });
    }

    public function rejectRefund(int $refundId, int $adminId): Refund
    {
        return DB::transaction(function () use ($refundId, $adminId) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators may reject refunds.');
            }

            /** @var Refund $refundLookup */
            $refundLookup = Refund::query()->findOrFail($refundId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($refundLookup->order_id);
            /** @var Refund $refund */
            $refund = Refund::query()->lockForUpdate()->findOrFail($refundId);

            if ($refund->status !== RefundStatus::Pending) {
                throw new DomainException('Only pending refunds can be rejected.');
            }

            $refund->update([
                'status' => RefundStatus::Rejected,
                'reviewed_by_user_id' => $adminId,
            ]);

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "refund.updated:{$refund->id}:rejected",
                'order',
                $order->id,
                "Refund request #{$refund->id} for Order #{$order->id} was marked rejected by administration; refund liability remains in the ledger until resolved.",
                'refund.updated',
                route('orders.show', $order->id)
            );

            return $refund->fresh();
        });
    }

    /**
     * Re-issue a pending refund for an order that still has negative ledger balance (refund liability)
     * after a previous refund attempt was rejected.
     */
    public function reissueRefund(int $paymentId, int $adminId): Refund
    {
        return DB::transaction(function () use ($paymentId, $adminId) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators may reissue refunds.');
            }

            /** @var Payment $paymentLookup */
            $paymentLookup = Payment::query()->findOrFail($paymentId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($paymentLookup->order_id);
            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::Approved || ! $order->refunds()->where('payment_id', $payment->id)
                ->where('status', RefundStatus::Rejected->value)->exists()) {
                throw new DomainException('A rejected refund against an approved payment is required for reissue.');
            }

            $liability = $this->unallocatedRefundLiability($order);
            $available = $this->refundablePaymentAmount($payment);
            $refundable = Decimal::comp($available, $liability) < 0 ? $available : $liability;
            if (! Decimal::isPositive($refundable, Decimal::MONEY_SCALE)) {
                throw new DomainException('No remaining refundable amount on this payment.');
            }

            return Refund::query()->create([
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'return_request_id' => $order->returnRequests()->where('status', 'received')->value('id'),
                'amount_bdt' => $refundable,
                'status' => RefundStatus::Pending,
                'operation_key' => 'refund_reissue:order:'.$order->id.':payment:'.$payment->id.':'.uniqid('', true),
            ]);
        });
    }
}
