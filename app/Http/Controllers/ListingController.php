<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\StoreListingRequest;
use App\Models\Listing;
use App\Enums\RecordStatus;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ListingController extends Controller
{
    public function reprice(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('update', $listing);
        $data = $request->validate(['unit_price_bdt' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99']]);

        DB::transaction(function () use ($listing, $request, $data): void {
            $current = Listing::query()->lockForUpdate()->findOrFail($listing->id);
            abort_unless($current->supplier_id === $request->user()->id && $current->status === RecordStatus::Active, 403);
            $current->update(['unit_price_bdt' => Decimal::money((string) $data['unit_price_bdt'])]);
        });

        return back()->with('success', 'Listing price updated for new purchases.');
    }

    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {
    }

    public function store(StoreListingRequest $request): RedirectResponse
    {
        $this->authorize('create', Listing::class);
        $data = $request->validated();

        try {
            $listing = $this->inventoryService->createListing(
                (int) $data['batch_id'],
                $request->user()->id,
                $data
            );

            return redirect()->route('supplier.batches.index')
                ->with('success', "Listing #{$listing->id} ({$listing->channel->value}) published.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function adjustAllocation(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('update', $listing);

        $data = $request->validate([
            'delta_kg' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'not_in:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->inventoryService->adjustListingAllocation(
                $listing->id,
                $request->user()->id,
                (string) $data['delta_kg'],
                $data['reason']
            );

            return back()->with('success', "Listing #{$listing->id} allocation updated.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function archive(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('update', $listing);

        try {
            $this->inventoryService->archiveListing($listing->id, $request->user()->id);

            return back()->with('success', "Listing #{$listing->id} archived and unreserved stock returned to unallocated batch stock.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }
}
