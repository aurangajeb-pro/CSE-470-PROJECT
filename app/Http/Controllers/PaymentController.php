<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\StorePaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly FinanceService $financeService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $relations = ['order', 'submittedBy', 'reviewedBy', 'receipt'];
        if ($user->hasRole('admin')) {
            $relations[] = 'supervisedEvidence';
        }

        $payments = Payment::query()
            ->with($relations)
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->whereHas('order', fn ($o) => $o->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id));
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('payments.index', [
            'payments' => $payments,
        ]);
    }

    public function store(StorePaymentRequest $request, Order $order): RedirectResponse
    {
        $this->authorize('manageBuyer', $order);

        try {
            $payment = $this->financeService->submitPayment(
                $order->id,
                $request->user()->id,
                $request->validated()
            );

            return back()->with('success', "Simulated payment #{$payment->id} ({$payment->amount_bdt} BDT) submitted and pending administrator review.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function approve(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize('review', $payment);

        try {
            $this->financeService->approvePayment($payment->id, $request->user()->id);

            return back()->with('success', "Payment #{$payment->id} approved, ledger credited, and receipt issued.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorize('review', $payment);

        try {
            $this->financeService->rejectPayment($payment->id, $request->user()->id);

            return back()->with('success', "Payment #{$payment->id} rejected.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
