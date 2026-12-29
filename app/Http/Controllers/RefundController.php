<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(
        private readonly FinanceService $financeService,
    ) {
    }

    public function complete(Request $request, Refund $refund): RedirectResponse
    {
        $this->authorize('complete', $refund);

        try {
            $this->financeService->completeRefund($refund->id, $request->user()->id);

            return back()->with('success', "Simulated refund #{$refund->id} completed, ledger updated, and receipt issued.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function reject(Request $request, Refund $refund): RedirectResponse
    {
        $this->authorize('complete', $refund);

        try {
            $this->financeService->rejectRefund($refund->id, $request->user()->id);

            return back()->with('success', "Refund #{$refund->id} marked rejected; ledger refund liability retained.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function reissue(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize('review', $payment);

        try {
            $refund = $this->financeService->reissueRefund($payment->id, $request->user()->id);

            return back()->with('success', "New pending refund #{$refund->id} issued for payment #{$payment->id}.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
