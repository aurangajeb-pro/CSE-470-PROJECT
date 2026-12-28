<?php

namespace App\Http\Controllers;

use App\Services\RecirculationService;
use App\Http\Requests\ReportFilterRequest;
use Illuminate\View\View;

class RecirculationController extends Controller
{
    public function __construct(
        private readonly RecirculationService $recirculationService,
    ) {
    }

    public function index(ReportFilterRequest $request): View
    {
        $filters = $request->safe()->only(['date_from', 'date_to', 'channel']);
        $summary = $this->recirculationService->summarize($request->user(), $filters);

        $chartConfig = [
            'type' => 'bar',
            'data' => [
                'labels' => array_map(
                    fn (array $g) => $g['material_type'].' ('.($g['kg_per_bundle'] === null ? 'kg' : $g['kg_per_bundle'].' kg/bundle').')',
                    $summary['groups']
                ),
                'datasets' => [[
                    'label' => 'Net Mass (kg)',
                    'data' => array_map(fn (array $g) => (float) $g['net_kg'], $summary['groups']),
                ]],
            ],
        ];

        return view('analytics.recirculation', [
            'summary' => $summary,
            'filters' => $filters,
            'chartConfig' => $chartConfig,
        ]);
    }
}
