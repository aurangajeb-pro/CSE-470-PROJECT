<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use App\Http\Requests\ReportFilterRequest;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {
    }

    public function sales(ReportFilterRequest $request): View|Response
    {
        $filters = $request->safe()->only(['date_from', 'date_to', 'channel', 'supplier_id']);
        $report = $this->reportService->generateSalesReport($request->user(), $filters);

        if ($request->input('export') === 'csv') {
            $csv = $this->reportService->toCsv($report);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="jhutledger-sales-report.csv"',
            ]);
        }

        $chartConfig = [
            'type' => 'bar',
            'data' => [
                'labels' => ['Gross Revenue', 'Returned Revenue', 'Net Revenue', 'Net Gross Profit'],
                'datasets' => [[
                    'label' => 'BDT',
                    'data' => [
                        (float) $report['summary']['gross_revenue_bdt'],
                        (float) $report['summary']['returned_revenue_bdt'],
                        (float) $report['summary']['net_revenue_bdt'],
                        (float) $report['summary']['net_gross_profit_bdt'],
                    ],
                ]],
            ],
        ];

        return view('reports.sales', [
            'report' => $report,
            'filters' => $filters,
            'chartConfig' => $chartConfig,
        ]);
    }
}
