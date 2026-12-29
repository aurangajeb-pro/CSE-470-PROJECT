# F09 Inventory Control and Stock-Movement Ledger: integration notes

Owner: Eeshan Ehsanur Rahman (Member 4). Feature files: [`Eeshan/F09/`](../Eeshan/F09/).

To run F09, copy each file into the Laravel app, dropping the `Eeshan/F09/` prefix. For example, `Eeshan/F09/app/Services/InventoryService.php` goes to `app/Services/InventoryService.php`. Then add the shared lines below.

`InventoryService` is the single place stock changes. It locks the listing and batch rows, and it creates, adjusts and archives batches and listings. It also reserves stock for an order item, releases a reservation, consumes stock when a shipment is dispatched, and restores stock from a return. Every change writes one `stock_movements` row, and the inventory page shows the supplier their reservations and that ledger.

## Routes (`routes/web.php`, inside the `['auth', 'active.user', 'auth.session']` group)

```php
use App\Http\Controllers\InventoryController;

// F09: Supplier inventory ledger
Route::middleware('role:supplier')->group(function (): void {
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
});
```

In the full project this route sits in the same `role:supplier` group as F04's routes; see [F04-integration.md](F04-integration.md).

## Navigation (`resources/views/layouts/app.blade.php`, inside `@auth` in `<nav>`)

```blade
@if(auth()->user()->hasRole('supplier'))
    <a href="{{ route('inventory.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">Inventory</a>
@endif
```

## Migration order

`2026_01_01_000006_create_inventory_tracking_tables.php` creates `reservations` and `stock_movements`, with foreign keys to tables that other features create:

| Table referenced | Created by |
| --- | --- |
| `order_items`, `return_requests` | `2026_01_01_000004_create_orders_tables.php`, F08 (Aurangajeb) |
| `shipment_items` | `2026_01_01_000005_create_shipments_tables.php`, F17 (Aurangajeb) |
| `batches`, `listings` | `2026_01_01_000002`, F04 (Eeshan), already on `main` |
| `users` | `2026_01_01_000001`, Shared foundation, already on `main` |

Migrations 000004 and 000005 must be on `main` before this one will run.

## Dependencies provided by other features

| Used by F09 | Provided by |
| --- | --- |
| `OrderItem` model | F08 (Aurangajeb) |
| `ShipmentItem` model | F17 (Aurangajeb) |
| `Batch`, `Listing` models | F04 (Eeshan); the base versions are already on `main` |
| `Channel`, `RecordStatus`, `SaleUnit` enums, `DomainException`, `Decimal`, `DhakaTime` | Shared foundation, already on `main` |

## Features that call `InventoryService`

- F04 (Eeshan): `BatchController`, `ListingController`
- F07 (Aurangajeb): `QuotationService`
- F08 (Aurangajeb): `OrderService`, including `createDirect()` used by F02

## Tests covering F09 (team-wide, in `tests/Feature/`)

- `TradeConcurrencyTest::test_concurrent_checkout_preserves_stock_and_order_uniqueness`
- `DirectCheckoutTest::test_archiving_allocation_preserves_existing_reservations_and_history`
- `ReturnsGovernanceAndB2cTest::test_b2c_bundle_order_and_full_return_restores_unallocated_stock_and_credits_once`
- `PaymentsTimeoutAndShipmentsTest::test_supervised_remainder_and_payment_preserve_physical_history`
- `ShipmentShortageSettlementTest::test_admin_requires_evidence_and_current_counts_and_preserves_auditable_history`
