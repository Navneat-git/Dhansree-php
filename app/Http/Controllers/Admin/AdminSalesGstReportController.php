<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkInvoiceItem;
use App\Models\ProductVariant;
use App\Services\Reports\SalesGstReportService;
use Illuminate\Http\RedirectResponse;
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
        'ca-gst-pack-zip',
        'ca-gst-sales-register',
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
     * Save missing per-unit purchase costs (COGS) directly onto B2B invoice items & Product variants.
     */
    public function updateCosts(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'costs' => 'required|array',
            'costs.*.cost_rupees' => 'nullable|numeric|min:0',
            'costs.*.bulk_invoice_item_id' => 'nullable|integer',
            'costs.*.variant_id' => 'nullable|integer',
            'costs.*.product_id' => 'nullable|integer',
        ]);

        $updatedCount = 0;
        foreach ($validated['costs'] as $row) {
            if (!isset($row['cost_rupees']) || $row['cost_rupees'] === '' || $row['cost_rupees'] === null) {
                continue;
            }
            $costPaise = (int) round(((float) $row['cost_rupees']) * 100);
            if ($costPaise <= 0) {
                continue;
            }

            if (!empty($row['bulk_invoice_item_id'])) {
                $bItem = BulkInvoiceItem::find((int) $row['bulk_invoice_item_id']);
                if ($bItem) {
                    $bItem->update(['cost_price_paise' => $costPaise]);
                    $updatedCount++;
                }
            }

            if (!empty($row['variant_id'])) {
                $variant = ProductVariant::find((int) $row['variant_id']);
                if ($variant && ($variant->cost_paise === null || $variant->cost_paise === 0)) {
                    $variant->update(['cost_paise' => $costPaise]);
                    $updatedCount++;
                }
            } elseif (!empty($row['product_id']) && empty($row['bulk_invoice_item_id'])) {
                ProductVariant::where('product_id', (int) $row['product_id'])
                    ->where(fn($q) => $q->whereNull('cost_paise')->orWhere('cost_paise', 0))
                    ->update(['cost_paise' => $costPaise]);
                $updatedCount++;
            }
        }

        return back()->with('success', $updatedCount > 0
            ? "Updated purchase cost on {$updatedCount} item(s). P&L profit has been recalculated."
            : 'No purchase costs entered to update.');
    }

    /**
     * Export CSV, GSTR-1 JSON, PDF, or CA/Owner ZIP pack.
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
