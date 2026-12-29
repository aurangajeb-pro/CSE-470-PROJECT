<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\FinanceService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SupervisedSettlementController extends Controller
{
    public function close(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        return $this->withEvidence($request, [
            'delivery_credit_bdt' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
        ], fn (array $data) => $orders->closeUndispatchedRemainder($order->id, $request->user()->id, $data),
            'Undispatched shipments cancelled and the approved credit recorded.');
    }

    public function payment(Request $request, Order $order, FinanceService $finance): RedirectResponse
    {
        return $this->withEvidence($request, (new \App\Http\Requests\StorePaymentRequest)->rules(),
            fn (array $data) => $finance->recordVerifiedPayment($order->id, $request->user()->id, $data),
            'Verified payment recorded and a receipt issued.');
    }

    public function closureEvidence(Order $order): StreamedResponse
    {
        return Storage::disk('local')->download($order->undispatchedSettlement()->firstOrFail()->evidence_path);
    }

    public function paymentEvidence(Payment $payment): StreamedResponse
    {
        $record = DB::table('supervised_payment_evidence')->where('payment_id', $payment->id)->first();
        abort_if($record === null, 404);

        return Storage::disk('local')->download($record->evidence_path);
    }

    private function withEvidence(Request $request, array $rules, callable $record, string $message): RedirectResponse
    {
        $data = $request->validate($rules + [
            'reason' => ['required', 'string', 'max:2000'],
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $disk = Storage::disk('local');
        $path = $disk->putFile('supervised-settlements', $data['evidence']);
        if ($path === false) {
            return back()->withErrors(['evidence' => 'Could not store the supporting evidence.'])->withInput();
        }

        try {
            $record($data + ['evidence_path' => $path]);
        } catch (Throwable $error) {
            $disk->delete($path);
            if ($error instanceof DomainException) {
                return back()->withErrors(['domain' => $error->getMessage()])->withInput();
            }
            throw $error;
        }

        return back()->with('success', $message);
    }
}
