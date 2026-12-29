<?php

namespace App\Http\Controllers;

use App\Models\LedgerEntry;
use App\Models\Order;
use App\Services\FinanceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LedgerController extends Controller
{
    public function __construct(
        private readonly FinanceService $financeService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $request->validate(['order_id' => ['nullable', 'integer', 'min:1']]);

        $orders = Order::query()
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->where(fn ($sub) => $sub->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id));
            })
            ->when($request->filled('order_id'), fn ($q) => $q->where('id', $request->integer('order_id')))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $balances = [];
        $approvedPaid = [];
        foreach ($orders as $order) {
            $balances[$order->id] = $this->financeService->balance($order->id);
            $approvedPaid[$order->id] = $this->financeService->approvedPaidAmount($order->id);
        }

        $entries = LedgerEntry::query()
            ->with('order')
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->whereHas('order', fn ($o) => $o->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id));
            })
            ->when($request->filled('order_id'), fn ($q) => $q->where('order_id', $request->integer('order_id')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'entry_page')->withQueryString();

        return view('ledger.index', [
            'orders' => $orders,
            'balances' => $balances,
            'approvedPaid' => $approvedPaid,
            'entries' => $entries,
        ]);
    }
}
