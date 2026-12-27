# F02 B2C / Small-Lot Marketplace: integration notes

Owner: Eeshan Ehsanur Rahman (Member 4). Feature files: [`Eeshan/F02/`](../Eeshan/F02/) and [`Eeshan/Shared/`](../Eeshan/Shared/).

To run F02, copy each file into the Laravel app, dropping the `Eeshan/F02/` or `Eeshan/Shared/` prefix. For example, `Eeshan/F02/app/Http/Controllers/SmallLotController.php` goes to `app/Http/Controllers/SmallLotController.php`. `Eeshan/Shared/app/Enums/SaleUnit.php` is identical to the `app/Enums/SaleUnit.php` already on `main`. Then add the shared lines below.

## Routes (`routes/web.php`)

```php
use App\Http\Controllers\SmallLotController;

// Public marketplace browsing (F02)
Route::get('/marketplace/small-lots', [SmallLotController::class, 'index'])->name('small-lots.index');
Route::get('/marketplace/small-lots/{listing}', [SmallLotController::class, 'show'])->name('small-lots.show');

// Inside the ['auth', 'active.user', 'auth.session'] group:
// F02: Direct small-lot B2C checkout
Route::post('/marketplace/small-lots/checkout', [SmallLotController::class, 'checkout'])
    ->middleware('role:small_lot_buyer')
    ->name('small-lots.checkout');
```

Register the checkout `POST` route before any `/marketplace/small-lots/{listing}` route that could capture `checkout`. Using `POST` here already prevents a clash with the `GET` show route.

## Navigation (`resources/views/layouts/app.blade.php`, inside `<nav>`)

```blade
<a href="{{ route('small-lots.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">B2C Small Lots</a>
```

## Dependencies provided by other features

| Used by F02 | Provided by |
| --- | --- |
| `OrderService::createDirect()`: creates the direct order, checks minimum quantity, whole bundles, stock and price, reserves stock | F08 (Aurangajeb), `app/Services/OrderService.php` |
| `DirectOrderRequest`: validates the checkout form | F08 (Aurangajeb), `app/Http/Requests/DirectOrderRequest.php` |
| `orders.show` route (redirect after checkout) | F08 (Aurangajeb) |
| `Listing` (`availableForTrade()`, `availableKg()`, `availableSaleQuantity()`, `isAvailableForTrade()`), `Batch` | F04 (Eeshan); the base versions are already on `main` |
| Stock reservation used by `createDirect()` | F09 (Eeshan), `InventoryService` |
| `Channel`, `RecordStatus`, `SaleUnit` enums, `DomainException` | Shared foundation, already on `main` |
| `Batch::latestQualityInspection`, `quality.latest` view | F16 (Abir), already on `main` |
| `User::businessVerifications`, `User::isBusinessVerified()` | F14 (Abir) |
| `Review` model, `ReviewModerationStatus` enum | F19 (Abir) |
| `jhutledger.b2c_default_delivery_charge_bdt` config | Shared foundation, already in `config/jhutledger.php` |

## Tests covering F02 (team-wide, in `tests/Feature/`)

- `DirectCheckoutTest::test_checkout_retries_are_idempotent_and_new_requests_can_purchase_again`
- `TradeConcurrencyTest::test_concurrent_checkout_preserves_stock_and_order_uniqueness`
- `ReturnsGovernanceAndB2cTest::test_b2c_bundle_order_and_full_return_restores_unallocated_stock_and_credits_once`
