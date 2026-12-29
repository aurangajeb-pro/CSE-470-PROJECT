# F04 Supplier Batch and Listing Management: integration notes

Owner: Eeshan Ehsanur Rahman (Member 4). Feature files: [`Eeshan/F04/`](../Eeshan/F04/).

To run F04, copy each file into the Laravel app, dropping the `Eeshan/F04/` prefix. For example, `Eeshan/F04/app/Http/Controllers/BatchController.php` goes to `app/Http/Controllers/BatchController.php`. Then add the shared lines below.

Suppliers create textile batches, adjust or archive their stock, and publish B2B or B2C listings from them. They can also change a listing's allocation, change its price, or archive it. Allocations can't exceed a batch's unallocated stock.

## Files that already exist on `main`

| File | Difference from the copy on `main` |
| --- | --- |
| `database/migrations/2026_01_01_000002_create_batches_and_listings_tables.php` | Identical, nothing to change. |
| `app/Models/Batch.php` | F04 adds a `stockMovements()` relation, which needs F09's `StockMovement` model. It also sorts `qualityInspections()` by `created_at`, then `id`. |
| `app/Models/Listing.php` | F04 adds `reservations()`, which needs F09's `Reservation`, and `orderItems()`, which needs F08's `OrderItem`. |

Keep the `main` versions of `Batch.php` and `Listing.php` until F09 and F08 are integrated, then replace them with the F04 versions.

## Routes (`routes/web.php`, inside the `['auth', 'active.user', 'auth.session']` group)

```php
use App\Http\Controllers\BatchController;
use App\Http\Controllers\ListingController;

// F04: Supplier batches and listings
Route::middleware('role:supplier')->group(function (): void {
    Route::get('/supplier/batches', [BatchController::class, 'index'])->name('supplier.batches.index');
    Route::post('/supplier/batches', [BatchController::class, 'store'])->name('supplier.batches.store');
    Route::post('/supplier/batches/{batch}/adjust', [BatchController::class, 'adjustStock'])->name('supplier.batches.adjust');
    Route::post('/supplier/batches/{batch}/archive', [BatchController::class, 'archive'])->name('supplier.batches.archive');

    Route::post('/supplier/listings', [ListingController::class, 'store'])->name('supplier.listings.store');
    Route::post('/supplier/listings/{listing}/allocation', [ListingController::class, 'adjustAllocation'])->name('supplier.listings.adjust');
    Route::post('/supplier/listings/{listing}/price', [ListingController::class, 'reprice'])->name('supplier.listings.reprice');
    Route::post('/supplier/listings/{listing}/archive', [ListingController::class, 'archive'])->name('supplier.listings.archive');
});
```

In the full project this group also holds F09's `/inventory` route; see [F09-integration.md](F09-integration.md).

## Navigation (`resources/views/layouts/app.blade.php`, inside `@auth` in `<nav>`)

```blade
@if(auth()->user()->hasRole('supplier'))
    <a href="{{ route('supplier.batches.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">Batches &amp; Listings</a>
@endif
```

## Dependencies provided by other features

| Used by F04 | Provided by |
| --- | --- |
| `InventoryService`: `BatchController` and `ListingController` call it for every create, adjust and archive | F09 (Eeshan). **F04's controllers won't run until F09 is integrated.** |
| `Channel`, `RecordStatus`, `RoleName`, `SaleUnit`, `UserStatus` enums, `DomainException`, `Decimal` | Shared foundation, already on `main` |
| `User` model | Shared foundation, already on `main` |
| `QualityInspection` model, `quality.show` route (linked from the batches page) | F16 (Abir), already on `main` |
| `Rfq` model (`Listing::rfqs()`) | F06 (Aurangajeb) |

## Tests covering F04 (team-wide, in `tests/Feature/`)

- `DirectCheckoutTest::test_archiving_allocation_preserves_existing_reservations_and_history`
- `ReturnsGovernanceAndB2cTest::test_b2c_bundle_order_and_full_return_restores_unallocated_stock_and_credits_once`
