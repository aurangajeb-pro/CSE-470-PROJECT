<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Support\Decimal;
use App\Services\FinanceService;
use App\Services\GovernanceService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly FinanceService $financeService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $orders = Order::query()
            ->with(['buyer', 'supplier', 'items'])
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->where(fn ($sub) => $sub->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id));
            })
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);
        $order->load([
            'buyer', 'supplier', 'quotation.rfq', 'items', 'statusHistories.changedBy', 'returnRequests.reviewedBy',
            'payments.receipt', 'refunds.receipt', 'invoice', 'shipments.items', 'shipments.shortageSettlement', 'undispatchedSettlement',
        ]);

        return view('orders.show', [
            'order' => $order,
            'approvedPaid' => $this->financeService->approvedPaidAmount($order->id),
            'reviewableItems' => $order->items->filter(
                fn ($item) => app(GovernanceService::class)->canReview($item->id, (int) auth()->id())
            ),
            'balance' => $this->financeService->balance($order->id),
        ]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('cancel', $order);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->updateOrder(fn () => $this->orderService->cancel(
            $order->id, $request->user()->id, $data['reason'] ?? 'Order cancelled before processing'
        ), 'Order cancelled and reserved stock released.');
    }

    public function startProcessing(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('manageSupplier', $order);

        return $this->updateOrder(fn () => $this->orderService->startProcessing($order->id, $request->user()->id), 'Order processing started.');
    }

    public function markDispatched(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('manageSupplier', $order);

        return $this->updateOrder(fn () => $this->orderService->markDispatched($order->id, $request->user()->id), 'Full order dispatch recorded.');
    }

    public function markDelivered(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('complete', $order);

        return $this->updateOrder(fn () => $this->orderService->markDelivered($order->id, $request->user()->id), 'Full delivery recorded.');
    }

    public function complete(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('complete', $order);

        return $this->updateOrder(fn () => $this->orderService->complete($order->id, $request->user()->id), 'Order marked completed.');
    }

    public function repeat(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('manageBuyer', $order);

        try {
            $listing = $this->orderService->repeatListing($order, $request->user());
            if ($order->channel === Channel::B2b) {
                return redirect()->route('rfqs.index', ['listing_id' => $listing->id])
                    ->with('success', 'Review current listing terms and submit a fresh RFQ.');
            }

            $item = $order->items()->sole();
            $quantity = $item->sale_unit === $listing->sale_unit
                && Decimal::comp($item->quantity, $listing->min_order_quantity, Decimal::QTY_SCALE) >= 0
                && Decimal::comp($item->quantity, $listing->availableSaleQuantity(), Decimal::QTY_SCALE) <= 0
                ? $item->quantity : $listing->min_order_quantity;

            return redirect()->route('small-lots.show', $listing)
                ->withInput(['quantity' => $quantity, 'delivery_address' => $order->delivery_address])
                ->with('success', 'Review the current price and availability before confirming a new purchase.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    private function updateOrder(callable $operation, string $message): RedirectResponse
    {
        try {
            $operation();

            return back()->with('success', $message);
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
