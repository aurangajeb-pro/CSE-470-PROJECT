<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReturnController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('manageBuyer', $order);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->orderService->requestReturn($order->id, $request->user()->id, $data['reason']);

            return back()->with('success', "Full-order return requested for Order #{$order->id}.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function review(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $returnRequest->load('order');
        $this->authorize('review', $returnRequest);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
        ]);

        try {
            $this->orderService->reviewReturn($returnRequest->id, $request->user()->id, $data['decision'] === 'approve');

            return back()->with('success', 'Return request decision recorded.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function receive(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $returnRequest->load('order');
        $this->authorize('receive', $returnRequest);
        $data = $request->validate([
            'received_in_full' => ['required', 'accepted'],
            'received_quantities' => ['sometimes', 'array'],
            'received_quantities.*' => ['required', 'numeric', 'decimal:0,3', 'min:0'],
        ]);

        try {
            $this->orderService->receiveReturn($returnRequest->id, $request->user()->id, $data['received_quantities'] ?? []);

            return back()->with('success', 'Physical return confirmed. Received stock was restored and any applicable refund requests were recorded.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
