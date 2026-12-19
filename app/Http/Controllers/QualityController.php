<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\StoreQualityInspectionRequest;
use App\Models\Batch;
use App\Models\QualityInspection;
use App\Services\QualityInspectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class QualityController extends Controller
{
    public function __construct(
        private readonly QualityInspectionService $qualityInspectionService,
    ) {
    }

    public function show(Batch $batch): View
    {
        $this->authorize('viewHistory', [QualityInspection::class, $batch]);
        $batch->load(['supplier', 'qualityInspections.recordedBy']);

        return view('quality.show', [
            'batch' => $batch,
        ]);
    }

    public function store(StoreQualityInspectionRequest $request, Batch $batch): RedirectResponse
    {
        $this->authorize('createForBatch', [QualityInspection::class, $batch]);

        try {
            $this->qualityInspectionService->recordQualityInspection(
                $batch->id,
                $request->user()->id,
                $request->validated()
            );

            return back()->with('success', 'Quality inspection record appended.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }
}
