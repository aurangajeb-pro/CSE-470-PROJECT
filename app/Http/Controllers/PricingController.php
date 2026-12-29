<?php

namespace App\Http\Controllers;

use App\Enums\SaleUnit;
use App\Exceptions\DomainException;
use App\Http\Requests\ReportFilterRequest;
use App\Models\Batch;
use App\Services\PricingService;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __construct(
        private readonly PricingService $pricingService,
    ) {
    }

    public function index(ReportFilterRequest $request): View
    {
        $user = $request->user();
        $batches = $user->hasRole('supplier')
            ? Batch::query()->where('supplier_id', $user->id)->orderByDesc('created_at')->get()
            : collect();

        $suggestion = null;
        $calcError = null;

        $calculator = $request->validate([
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'kg_per_bundle' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0'],
            'target_margin' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'lt:1'],
        ]);
        if ($request->filled(['batch_id', 'sale_unit', 'target_margin'])) {
            $batch = Batch::query()->where('supplier_id', $user->id)->find($calculator['batch_id']);
            if ($batch === null) {
                $calcError = 'Selected batch not found for your account.';
            } else {
                try {
                    $suggestion = $this->pricingService->calculateSuggestedPrice(
                        $batch,
                        (string) $request->input('sale_unit'),
                        $calculator['kg_per_bundle'] ?? null,
                        (string) $calculator['target_margin']
                    );
                } catch (DomainException|\InvalidArgumentException $e) {
                    $calcError = $e->getMessage();
                }
            }
        }

        $filters = $request->safe()->only(['material_type', 'condition', 'sale_unit', 'date_from', 'date_to']);
        $trends = $this->pricingService->priceTrends($filters);

        return view('pricing.index', [
            'batches' => $batches,
            'suggestion' => $suggestion,
            'calcError' => $calcError,
            'trends' => $trends,
            'filters' => $filters,
            'saleUnits' => SaleUnit::values(),
        ]);
    }
}
