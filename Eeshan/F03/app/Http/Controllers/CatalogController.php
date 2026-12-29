<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Models\Listing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'channel' => ['nullable', Rule::enum(Channel::class)],
            'material_type' => ['nullable', 'string', 'max:255'],
            'composition' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:255'],
            'condition' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'min_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'max_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99', Rule::when($request->filled('min_price'), 'gte:min_price')],
            'quality_grade' => ['nullable', 'string', 'max:255'],
        ]);

        $query = Listing::query()
            ->with(['batch.latestQualityInspection', 'supplier.businessVerifications'])
            ->availableForTrade();

        if (! empty($filters['q'])) {
            $term = '%'.trim((string) $filters['q']).'%';
            $query->whereHas('batch', function ($q) use ($term): void {
                $q->where('material_type', 'ILIKE', $term)
                    ->orWhere('composition', 'ILIKE', $term)
                    ->orWhere('color', 'ILIKE', $term)
                    ->orWhere('condition', 'ILIKE', $term);
            });
        }

        if (! empty($filters['channel'])) {
            $query->where('channel', $filters['channel']);
        }
        if (! empty($filters['material_type'])) {
            $query->whereHas('batch', fn ($q) => $q->where('material_type', 'ILIKE', '%'.trim((string) $filters['material_type']).'%'));
        }
        if (! empty($filters['composition'])) {
            $query->whereHas('batch', fn ($q) => $q->where('composition', 'ILIKE', '%'.trim((string) $filters['composition']).'%'));
        }
        if (! empty($filters['color'])) {
            $query->whereHas('batch', fn ($q) => $q->where('color', 'ILIKE', '%'.trim((string) $filters['color']).'%'));
        }
        if (! empty($filters['condition'])) {
            $query->whereHas('batch', fn ($q) => $q->where('condition', 'ILIKE', '%'.trim((string) $filters['condition']).'%'));
        }
        if (! empty($filters['location'])) {
            $query->whereHas('supplier', fn ($q) => $q->where('location', 'ILIKE', '%'.trim((string) $filters['location']).'%'));
        }
        if (isset($filters['min_price']) && $filters['min_price'] !== '') {
            $query->where('unit_price_bdt', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== '') {
            $query->where('unit_price_bdt', '<=', $filters['max_price']);
        }
        if (! empty($filters['quality_grade'])) {
            $grade = trim((string) $filters['quality_grade']);
            $query->whereHas('batch.latestQualityInspection', fn ($q) => $q->where('grade', 'ILIKE', "%{$grade}%"));
        }

        $listings = $query->orderByDesc('created_at')->paginate(12)->withQueryString();

        return view('catalog.index', [
            'listings' => $listings,
            'filters' => $filters,
        ]);
    }
}
