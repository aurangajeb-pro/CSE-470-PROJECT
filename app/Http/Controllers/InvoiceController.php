<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\FinanceService;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly FinanceService $financeService,
    ) {
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load(['items', 'invoice']);
        abort_unless($order->invoice, 404, 'No invoice has been issued for this order.');

        return view('documents.invoice', [
            'order' => $order,
            'invoice' => $order->invoice,
            'approvedPaid' => $this->financeService->approvedPaidAmount($order->id),
            'balance' => $this->financeService->balance($order->id),
        ]);
    }
}
