<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Reservation;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $supplierId = $request->user()->id;

        $batches = Batch::query()
            ->with('listings')
            ->where('supplier_id', $supplierId)
            ->orderByDesc('created_at')
            ->get();

        $reservations = Reservation::query()
            ->with(['listing.batch', 'orderItem.order'])
            ->whereHas('listing', fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        $movements = StockMovement::query()
            ->with(['batch', 'listing', 'actor'])
            ->whereHas('batch', fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('inventory.index', [
            'batches' => $batches,
            'reservations' => $reservations,
            'movements' => $movements,
        ]);
    }
}
