<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\StoreBatchRequest;
use App\Models\Batch;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BatchController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Batch::class);

        $batches = Batch::query()
            ->with(['listings', 'latestQualityInspection'])
            ->where('supplier_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get();

        return view('supplier.batches', [
            'batches' => $batches,
        ]);
    }

    public function store(StoreBatchRequest $request): RedirectResponse
    {
        $this->authorize('create', Batch::class);

        try {
            $batch = $this->inventoryService->createBatch($request->user()->id, $request->validated());

            return redirect()->route('supplier.batches.index')
                ->with('success', "Batch #{$batch->id} recorded ({$batch->on_hand_kg} kg).");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function adjustStock(Request $request, Batch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);

        $data = $request->validate([
            'direction' => ['required', 'in:adjust_in,adjust_out'],
            'quantity_kg' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->inventoryService->adjustBatchStock(
                $batch->id,
                $request->user()->id,
                $data['direction'],
                (string) $data['quantity_kg'],
                $data['reason']
            );

            return back()->with('success', "Batch #{$batch->id} stock adjusted.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function archive(Request $request, Batch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);

        try {
            $this->inventoryService->archiveBatch($batch->id, $request->user()->id);

            return back()->with('success', "Batch #{$batch->id} archived while preserving historical records.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
