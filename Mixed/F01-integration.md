# F01 B2B Wholesale Marketplace: integration notes

Owner: Eeshan Ehsanur Rahman (Member 4). Feature files: [`Eeshan/F01/`](../Eeshan/F01/).

To run F01, copy each file into the Laravel app, dropping the `Eeshan/F01/` prefix. For example, `Eeshan/F01/app/Http/Controllers/WholesaleController.php` goes to `app/Http/Controllers/WholesaleController.php`. Then add the shared lines below.

## Routes (`routes/web.php`)

```php
use App\Http\Controllers\WholesaleController;

// Public marketplace browsing (F01)
Route::get('/marketplace/wholesale', [WholesaleController::class, 'index'])->name('wholesale.index');
Route::get('/marketplace/wholesale/{listing}', [WholesaleController::class, 'show'])->name('wholesale.show');
```

## Navigation (`resources/views/layouts/app.blade.php`, inside `<nav>`)

```blade
<a href="{{ route('wholesale.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">B2B Wholesale</a>
```

## Dependencies provided by other features

| Used by F01 | Provided by |
| --- | --- |
| `Listing` (`availableForTrade()`, `availableKg()`, `isAvailableForTrade()`), `Batch` | F04 (Eeshan); the base versions are already on `main` |
| `Channel`, `RecordStatus` enums | Shared foundation, already on `main` |
| `Batch::latestQualityInspection`, `quality.latest` view, `quality.show` route, `QualityInspection` policy | F16 (Abir), already on `main` |
| `User::businessVerifications`, `User::isBusinessVerified()` | F14 (Abir) |
| `Review` model, `ReviewModerationStatus` enum | F19 (Abir) |
| `rfqs.initial-offer` view (the RFQ form on the listing page) | F07 (Aurangajeb) |
| `messages.start-listing` route | F18 (Aurangajeb) |

Acceptance: "a request below the minimum quantity is rejected" is enforced when the RFQ is submitted, in the F06/F07 RFQ flow (Aurangajeb). F01 displays the minimum order quantity and links to that form.
