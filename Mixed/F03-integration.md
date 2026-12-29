# F03 Catalog, Search and Filters: integration notes

Owner: Eeshan Ehsanur Rahman (Member 4). Feature files: [`Eeshan/F03/`](../Eeshan/F03/).

To run F03, copy each file into the Laravel app, dropping the `Eeshan/F03/` prefix. For example, `Eeshan/F03/app/Http/Controllers/CatalogController.php` goes to `app/Http/Controllers/CatalogController.php`. Then add the shared lines below.

The catalog searches active, tradable listings from both channels. Filters: keyword (`q`), channel, material type, composition, colour, condition, location, quality grade, and a minimum/maximum price range. Invalid filter values are rejected, and listings with no available stock are hidden.

## Routes (`routes/web.php`)

```php
use App\Http\Controllers\CatalogController;

Route::get('/', fn () => redirect()->route('catalog.index'))->name('home');

// Public catalog browsing (F03)
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
```

## Navigation (`resources/views/layouts/app.blade.php`)

```blade
{{-- Site logo/title link --}}
<a href="{{ route('catalog.index') }}" class="text-lg font-bold tracking-tight text-emerald-800">JhutLedgerBD</a>

{{-- Inside <nav> --}}
<a href="{{ route('catalog.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">Catalog</a>
```

## Dependencies provided by other features

| Used by F03 | Provided by |
| --- | --- |
| `Listing` (`availableForTrade()`, `availableKg()`), `Batch` | F04 (Eeshan); the base versions are already on `main` |
| `Channel` enum | Shared foundation, already on `main` |
| `wholesale.show` and `small-lots.show` routes (links from each result) | F01 and F02 (Eeshan), already on `main` |
| Quality grade filter (reads the latest inspection) | F16 (Abir), already on `main` |

## Tests covering F03 (team-wide, in `tests/Feature/`)

- `DirectCheckoutTest::test_catalog_combines_filters_rejects_invalid_values_and_hides_unavailable_stock`
