<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function show(Request $request, Receipt $receipt): View
    {
        $receipt->load(['payment.order', 'refund.order']);
        $order = $receipt->payment?->order ?? $receipt->refund?->order;
        abort_if($order === null, 404);

        $user = $request->user();
        abort_unless(
            $order->buyer_id === $user->id
            || $order->supplier_id === $user->id
            || $user->hasRole(RoleName::Admin),
            403
        );

        return view('documents.receipt', [
            'receipt' => $receipt,
            'order' => $order,
        ]);
    }
}
