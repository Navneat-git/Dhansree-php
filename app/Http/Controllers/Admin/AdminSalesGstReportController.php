<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\SalesGstReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class AdminSalesGstReportController extends Controller
{
    private const ALLOWED_EXPORTS = [
        'complete-report-pdf',
        'gstr1-gst-pdf',
        'pnl-pdf',
        'sales-register-pdf',
        'gstr1-pack-zip',
        'gstr1-b2b',
        'gstr1-b2cs',
        'gstr1-b2cl',
        'gstr1-hsn',
        'gstr1-docs',
        'gstr1-cdn',
        'gstr3b',
        'gstr1-json',
        'sales-register',
        'item-sales-register',
        'pnl-summary',
        'sku-profitability',
        'wholesale-purchases',
    ];

    public function __construct(
        private readonly SalesGstReportService $reportService
    ) {}

    /**
     * Render interactive Sales, GSTR-1 / GSTR-3B & Profit/Loss Reports dashboard.
     */
    public function index(Request $request): View
    {
        $report = $this->reportService->buildReport($request->query());

        return view('admin.reports.sales-gst', [
            'report' => $report,
            'filters' => $report['filters'],
            'kpi' => $report['kpi'],
        ]);
    }

    /**
     * Export CSV, GSTR-1 JSON, or complete CS ZIP pack.
     */
    public function export(Request $request, string $type): Response
    {
        if (!in_array($type, self::ALLOWED_EXPORTS, true)) {
            abort(404, 'Requested GST/Sales report format not found.');
        }

        $report = $this->reportService->buildReport($request->query());
        $file = $this->reportService->buildExport($type, $report);

        return response($file['content'], 200, [
            'Content-Type' => $file['content_type'],
            'Content-Disposition' => 'attachment; filename="' . $file['filename'] . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }
}
