<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Dhansree Sales, GST &amp; P&amp;L Report</title>
<style>
    @page {
        margin: 13mm 11mm 14mm 11mm;
    }
    body {
        font-family: "DejaVu Sans", sans-serif;
        font-size: 9px;
        line-height: 1.38;
        color: #1e293b;
        margin: 0;
        padding: 0;
    }
    .header-box {
        border-bottom: 2px solid #b45309;
        padding-bottom: 8px;
        margin-bottom: 12px;
    }
    .header-table {
        width: 100%;
        border-collapse: collapse;
    }
    .header-table td {
        vertical-align: top;
    }
    .brand {
        font-size: 16px;
        font-weight: bold;
        color: #0f172a;
        letter-spacing: 0.3px;
    }
    .sub-brand {
        font-size: 9px;
        color: #64748b;
        margin-top: 2px;
    }
    .meta-right {
        text-align: right;
        font-size: 8.5px;
        color: #334155;
    }
    .badge {
        display: inline-block;
        padding: 2px 6px;
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #f59e0b;
        border-radius: 3px;
        font-weight: bold;
        font-size: 8px;
    }
    .kpi-grid {
        width: 100%;
        border-collapse: separate;
        border-spacing: 6px 0;
        margin: 0 -6px 12px -6px;
    }
    .kpi-card {
        width: 25%;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        border-radius: 4px;
        padding: 7px 8px;
        vertical-align: top;
    }
    .kpi-card.amber {
        border-color: #fcd34d;
        background: #fffbeb;
    }
    .kpi-card.green {
        border-color: #86efac;
        background: #f0fdf4;
    }
    .kpi-label {
        font-size: 7.5px;
        text-transform: uppercase;
        color: #64748b;
        font-weight: bold;
        margin-bottom: 3px;
    }
    .kpi-val {
        font-size: 13px;
        font-weight: bold;
        color: #0f172a;
    }
    .kpi-sub {
        font-size: 7.5px;
        color: #475569;
        margin-top: 2px;
    }
    .section-title {
        font-size: 10.5px;
        font-weight: bold;
        color: #0f172a;
        background: #f1f5f9;
        border-left: 3px solid #b45309;
        padding: 4px 8px;
        margin: 12px 0 6px 0;
    }
    table.data {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    table.data thead {
        display: table-header-group;
    }
    table.data tr {
        page-break-inside: avoid;
    }
    table.data th {
        background: #1e293b;
        color: #ffffff;
        font-size: 7.5px;
        font-weight: bold;
        text-transform: uppercase;
        padding: 4.5px 5px;
        border: 1px solid #1e293b;
        text-align: left;
    }
    table.data td {
        padding: 4px 5px;
        border: 1px solid #cbd5e1;
        font-size: 8px;
        vertical-align: top;
    }
    table.data tbody tr:nth-child(even) {
        background: #f8fafc;
    }
    table.data tr.highlight-row td {
        background: #fffbeb;
        font-weight: bold;
    }
    table.data tr.total-row td {
        background: #e2e8f0;
        font-weight: bold;
        color: #0f172a;
    }
    table.data tr.profit-row td {
        background: #dcfce7;
        font-weight: bold;
        color: #14532d;
        font-size: 9px;
    }
    table.data tr.loss-row td {
        background: #fee2e2;
        font-weight: bold;
        color: #7f1d1d;
        font-size: 9px;
    }
    .num {
        text-align: right;
        white-space: nowrap;
    }
    .mono {
        font-family: "DejaVu Sans Mono", monospace;
    }
    .text-rose {
        color: #b91c1c;
    }
    .text-green {
        color: #15803d;
    }
    .note-box {
        border: 1px solid #fde68a;
        background: #fffbeb;
        padding: 6px 8px;
        font-size: 8px;
        color: #78350f;
        margin-bottom: 10px;
    }
    .page-break {
        page-break-before: always;
    }
    .footer-sign {
        margin-top: 16px;
        padding-top: 8px;
        border-top: 1px solid #cbd5e1;
        font-size: 8px;
        color: #64748b;
    }
</style>
</head>
<body>
@php
    $money = static fn(int $paise): string => '₹' . number_format($paise / 100, 2);
    $periodText = $filters['from'] ? ($filters['from'] . ' to ' . $filters['to']) : 'All Time';
    $titleMap = [
        'complete' => 'Complete GST Filing (GSTR-1 / 3B), Sales Register & Profit/Loss Report',
        'gst' => 'GSTR-1 & GSTR-3B CS Return Filing Pack',
        'pnl' => 'Profit & Loss (P&L) & SKU Margin Analysis Report',
        'sales_register' => 'Unified Sales & Tax Invoice Register (Retail + Wholesale B2B)',
    ];
    $docTitle = $titleMap[$section] ?? $titleMap['complete'];
@endphp

<div class="header-box">
    <table class="header-table">
        <tr>
            <td style="width: 60%;">
                <div class="brand">{{ $filters['store_legal_name'] }} &trade;</div>
                <div class="sub-brand">{{ $docTitle }}</div>
                <div style="margin-top: 4px;">
                    @if(!empty($filters['store_gstin']))
                        <span class="badge">GSTIN: {{ $filters['store_gstin'] }}</span>
                    @endif
                    <span style="font-size: 8px; color: #334155; margin-left: 6px;">
                        Origin State: <strong>{{ $filters['store_state_code'] }}-{{ $filters['store_state_name'] }}</strong>
                    </span>
                </div>
            </td>
            <td class="meta-right" style="width: 40%;">
                <div><strong>Return / Report Period:</strong> {{ $periodText }}</div>
                <div><strong>Channel:</strong> {{ strtoupper($filters['channel']) }} &bull; <strong>Scope:</strong> {{ ucwords(str_replace('_', ' ', $filters['scope'])) }}</div>
                <div><strong>Generated On:</strong> {{ now()->timezone($filters['tz'] ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}</div>
            </td>
        </tr>
    </table>
</div>

@if($kpi['cost_missing_units'] > 0 && in_array($section, ['complete', 'pnl', 'sales_register'], true))
    <div class="note-box">
        <strong>COGS Note:</strong> Purchase cost is tracked on {{ $kpi['cost_tracked_units'] }} of {{ $kpi['total_sold_units'] }} sold units. {{ $kpi['cost_missing_units'] }} unit(s) currently have ₹0 cost in Variant/Wholesale records.
    </div>
@endif

<!-- Executive KPIs -->
<table class="kpi-grid">
    <tr>
        <td class="kpi-card">
            <div class="kpi-label">Total Invoice Sales (Incl. GST)</div>
            <div class="kpi-val">{{ $money($kpi['total_collectible_paise']) }}</div>
            <div class="kpi-sub">{{ $kpi['total_invoices_count'] }} Invoices ({{ $kpi['retail_count'] }} Retail, {{ $kpi['b2b_count'] }} B2B)</div>
        </td>
        <td class="kpi-card">
            <div class="kpi-label">Taxable Turnover (Excl. GST)</div>
            <div class="kpi-val">{{ $money($kpi['taxable_paise']) }}</div>
            <div class="kpi-sub">Discounts: {{ $money($kpi['discount_paise']) }} &bull; Cancelled: {{ $kpi['cancelled_count'] }}</div>
        </td>
        <td class="kpi-card amber">
            <div class="kpi-label">Total Output GST</div>
            <div class="kpi-val">{{ $money($kpi['total_output_gst_paise']) }}</div>
            <div class="kpi-sub">C: {{ $money($kpi['cgst_paise']) }} | S: {{ $money($kpi['sgst_paise']) }} | I: {{ $money($kpi['igst_paise']) }}</div>
        </td>
        <td class="kpi-card green">
            <div class="kpi-label">Net Operating Profit</div>
            <div class="kpi-val">{{ $money($kpi['net_profit_paise']) }}</div>
            <div class="kpi-sub">Net Margin: {{ $kpi['net_margin_pct'] }}% | Gross: {{ $kpi['gross_margin_pct'] }}%</div>
        </td>
    </tr>
</table>

{{-- SECTION: PROFIT & LOSS --}}
@if(in_array($section, ['complete', 'pnl'], true))
    <div class="section-title">1. Profit &amp; Loss (P&amp;L) Accounting Statement</div>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 58%;">Particulars</th>
                <th class="num" style="width: 20%;">Amount (₹)</th>
                <th style="width: 22%;">Notes</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Gross Order / Item Value (Before Discounts)</td>
                <td class="num">{{ $money($kpi['subtotal_paise']) }}</td>
                <td>Retail + B2B subtotal</td>
            </tr>
            <tr>
                <td class="text-rose">Less: Discounts Allowed</td>
                <td class="num text-rose">-{{ $money($kpi['discount_paise']) }}</td>
                <td>Coupons &amp; invoice discounts</td>
            </tr>
            <tr>
                <td>Plus: Shipping &amp; Packaging Collected</td>
                <td class="num">+{{ $money($kpi['shipping_collected_paise']) }}</td>
                <td>Billed to customers</td>
            </tr>
            <tr class="total-row">
                <td>Total Collectible Invoice Value (Incl. GST)</td>
                <td class="num">{{ $money($kpi['total_collectible_paise']) }}</td>
                <td>{{ $kpi['total_invoices_count'] }} active invoices</td>
            </tr>
            <tr>
                <td>Less: Output GST Collected (CGST + SGST + IGST)</td>
                <td class="num text-rose">-{{ $money($kpi['total_output_gst_paise']) }}</td>
                <td>Payable in GSTR-3B</td>
            </tr>
            <tr class="highlight-row">
                <td>Net Revenue / Taxable Turnover (Excl. GST)</td>
                <td class="num">{{ $money($kpi['taxable_paise']) }}</td>
                <td>Revenue base for P&amp;L &amp; GSTR-1</td>
            </tr>
            <tr>
                <td class="text-rose">Less: Cost of Goods Sold (COGS)</td>
                <td class="num text-rose">-{{ $money($kpi['cogs_paise']) }}</td>
                <td>{{ $kpi['cost_tracked_units'] }}/{{ $kpi['total_sold_units'] }} units cost tracked</td>
            </tr>
            <tr class="total-row">
                <td>Gross Product Profit ({{ $kpi['gross_margin_pct'] }}% Margin)</td>
                <td class="num">{{ $money($kpi['gross_profit_paise']) }}</td>
                <td>Taxable Sales minus COGS</td>
            </tr>
            <tr>
                <td class="text-rose">Less: Actual Courier / Shipping Cost</td>
                <td class="num text-rose">-{{ $money($kpi['courier_cost_paise']) }}</td>
                <td>Carrier &amp; quoted freight</td>
            </tr>
            <tr>
                <td class="text-rose">Less: Processed Customer Refunds</td>
                <td class="num text-rose">-{{ $money($kpi['refunds_paise']) }}</td>
                <td>Settled refunds</td>
            </tr>
            <tr class="{{ $kpi['net_profit_paise'] >= 0 ? 'profit-row' : 'loss-row' }}">
                <td>Net Operating Profit ({{ $kpi['net_margin_pct'] }}% Net Margin)</td>
                <td class="num">{{ $money($kpi['net_profit_paise']) }}</td>
                <td>Before unrecorded overheads</td>
            </tr>
        </tbody>
    </table>

    @if(!empty($report['monthly_breakdown']))
        <div class="section-title">Month-wise Sales, Output GST &amp; Profit Trend</div>
        <table class="data">
            <thead>
                <tr>
                    <th>Month</th>
                    <th class="num">Invoices</th>
                    <th class="num">Taxable</th>
                    <th class="num">CGST</th>
                    <th class="num">SGST</th>
                    <th class="num">IGST</th>
                    <th class="num">Total GST</th>
                    <th class="num">Invoice Total</th>
                    <th class="num">COGS+Courier</th>
                    <th class="num">Net Profit</th>
                    <th class="num">Margin %</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['monthly_breakdown'] as $m)
                    <tr>
                        <td><strong>{{ $m['month_label'] }}</strong></td>
                        <td class="num">{{ $m['orders_count'] }}</td>
                        <td class="num">{{ $money($m['taxable_paise']) }}</td>
                        <td class="num">{{ $money($m['cgst_paise']) }}</td>
                        <td class="num">{{ $money($m['sgst_paise']) }}</td>
                        <td class="num">{{ $money($m['igst_paise']) }}</td>
                        <td class="num">{{ $money($m['tax_paise']) }}</td>
                        <td class="num"><strong>{{ $money($m['total_paise']) }}</strong></td>
                        <td class="num text-rose">{{ $money($m['cogs_paise'] + $m['courier_cost_paise']) }}</td>
                        <td class="num {{ $m['profit_paise'] >= 0 ? 'text-green' : 'text-rose' }}"><strong>{{ $money($m['profit_paise']) }}</strong></td>
                        <td class="num">{{ $m['margin_pct'] }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif

{{-- SECTION: GSTR-1 & GSTR-3B (CS PACK) --}}
@if(in_array($section, ['complete', 'gst'], true))
    @if($section === 'complete')
        <div class="page-break"></div>
    @endif

    <div class="section-title">GSTR-3B Outward Tax Liability Summary &amp; Purchase ITC Reference</div>
    <table class="data">
        <thead>
            <tr>
                <th>Table</th>
                <th>Nature of Supply / Place of Supply</th>
                <th class="num">Taxable Value</th>
                <th class="num">IGST</th>
                <th class="num">CGST</th>
                <th class="num">SGST</th>
                <th class="num">Total GST</th>
            </tr>
        </thead>
        <tbody>
            @php $t31 = $report['gstr3b']['table_3_1_a']; @endphp
            <tr class="highlight-row">
                <td class="mono">3.1(a)</td>
                <td>{{ $t31['description'] }}</td>
                <td class="num">{{ $money($t31['taxable_paise']) }}</td>
                <td class="num">{{ $money($t31['igst_paise']) }}</td>
                <td class="num">{{ $money($t31['cgst_paise']) }}</td>
                <td class="num">{{ $money($t31['sgst_paise']) }}</td>
                <td class="num">{{ $money($kpi['total_output_gst_paise']) }}</td>
            </tr>
            @foreach($report['gstr3b']['table_3_2_unregistered'] as $u)
                <tr>
                    <td class="mono">3.2</td>
                    <td>Inter-state Unregistered Supplies &mdash; {{ $u['place_of_supply'] }}</td>
                    <td class="num">{{ $money($u['taxable_paise']) }}</td>
                    <td class="num">{{ $money($u['igst_paise']) }}</td>
                    <td class="num">₹0.00</td>
                    <td class="num">₹0.00</td>
                    <td class="num">{{ $money($u['igst_paise']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td class="mono">Ref</td>
                <td>Wholesale Purchases Logged (Reference Input GST: {{ $kpi['purchase_count'] }} entries)</td>
                <td class="num">{{ $money($kpi['purchase_cost_paise']) }}</td>
                <td class="num" colspan="3" style="text-align: right; color: #64748b;">Verify against GSTR-2B before offsetting</td>
                <td class="num text-green">{{ $money($kpi['purchase_input_gst_paise']) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">GSTR-1 Table 4A: B2B Invoices (Registered GSTIN Buyers: {{ count($report['gstr1_b2b']) }})</div>
    <table class="data">
        <thead>
            <tr>
                <th>Buyer GSTIN</th>
                <th>Receiver Name</th>
                <th>Invoice #</th>
                <th>Date</th>
                <th>Place of Supply</th>
                <th class="num">Rate %</th>
                <th class="num">Taxable</th>
                <th class="num">IGST</th>
                <th class="num">CGST</th>
                <th class="num">SGST</th>
                <th class="num">Invoice Val</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['gstr1_b2b'] as $r)
                <tr>
                    <td class="mono"><strong>{{ $r['gstin'] }}</strong></td>
                    <td>{{ $r['receiver_name'] }}</td>
                    <td class="mono">{{ $r['invoice_number'] }}</td>
                    <td>{{ $r['invoice_date'] }}</td>
                    <td>{{ $r['place_of_supply'] }}</td>
                    <td class="num">{{ $r['gst_rate_pct'] }}%</td>
                    <td class="num">{{ $money($r['taxable_paise']) }}</td>
                    <td class="num">{{ $money($r['igst_paise']) }}</td>
                    <td class="num">{{ $money($r['cgst_paise']) }}</td>
                    <td class="num">{{ $money($r['sgst_paise']) }}</td>
                    <td class="num"><strong>{{ $money($r['invoice_value_paise']) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align: center; color: #64748b;">No B2B GSTIN invoices in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">GSTR-1 Table 7: B2CS Consolidated Summary (State &amp; Rate-wise)</div>
    <table class="data">
        <thead>
            <tr>
                <th>Place of Supply</th>
                <th>Supply Type</th>
                <th class="num">GST Rate</th>
                <th class="num">Taxable Value</th>
                <th class="num">IGST</th>
                <th class="num">CGST</th>
                <th class="num">SGST</th>
                <th class="num">Total Tax</th>
                <th class="num">Invoice Value</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['gstr1_b2cs'] as $r)
                <tr>
                    <td><strong>{{ $r['place_of_supply'] }}</strong></td>
                    <td>{{ $r['supply_type'] }}</td>
                    <td class="num">{{ $r['gst_rate_pct'] }}%</td>
                    <td class="num">{{ $money($r['taxable_paise']) }}</td>
                    <td class="num">{{ $money($r['igst_paise']) }}</td>
                    <td class="num">{{ $money($r['cgst_paise']) }}</td>
                    <td class="num">{{ $money($r['sgst_paise']) }}</td>
                    <td class="num">{{ $money($r['tax_paise']) }}</td>
                    <td class="num"><strong>{{ $money($r['total_paise']) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align: center; color: #64748b;">No B2CS outward supplies in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">GSTR-1 Table 12: HSN / SAC-wise Summary of Outward Supplies</div>
    <table class="data">
        <thead>
            <tr>
                <th>HSN / SAC</th>
                <th>Description</th>
                <th>UQC</th>
                <th class="num">Qty</th>
                <th class="num">Rate %</th>
                <th class="num">Total Value</th>
                <th class="num">Taxable Value</th>
                <th class="num">IGST</th>
                <th class="num">CGST</th>
                <th class="num">SGST</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['gstr1_hsn'] as $h)
                <tr>
                    <td class="mono"><strong>{{ $h['hsn_code'] }}</strong></td>
                    <td>{{ $h['description'] }}</td>
                    <td class="mono">{{ $h['uqc'] }}</td>
                    <td class="num">{{ $h['total_qty'] }}</td>
                    <td class="num">{{ $h['gst_rate_pct'] }}%</td>
                    <td class="num"><strong>{{ $money($h['total_value_paise']) }}</strong></td>
                    <td class="num">{{ $money($h['taxable_paise']) }}</td>
                    <td class="num">{{ $money($h['igst_paise']) }}</td>
                    <td class="num">{{ $money($h['cgst_paise']) }}</td>
                    <td class="num">{{ $money($h['sgst_paise']) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align: center; color: #64748b;">No HSN rows in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">GSTR-1 Table 13: Documents Issued Summary &amp; Cancelled / Refunds</div>
    <table class="data">
        <thead>
            <tr>
                <th>Nature of Document</th>
                <th>Sr. No. From</th>
                <th>Sr. No. To</th>
                <th class="num">Total Issued</th>
                <th class="num">Cancelled</th>
                <th class="num">Net Issued</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['gstr1_docs'] as $d)
                <tr>
                    <td>{{ $d['nature'] }}</td>
                    <td class="mono">{{ $d['sr_from'] }}</td>
                    <td class="mono">{{ $d['sr_to'] }}</td>
                    <td class="num">{{ $d['total_number'] }}</td>
                    <td class="num text-rose">{{ $d['cancelled'] }}</td>
                    <td class="num text-green"><strong>{{ $d['net_issued'] }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align: center; color: #64748b;">No invoices issued in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if(!empty($report['gstr1_cdn']))
        <table class="data">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Doc / Ref #</th>
                    <th>Original Invoice</th>
                    <th>Date</th>
                    <th class="num">Amount</th>
                    <th>Notes / Reason</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['gstr1_cdn'] as $c)
                    <tr>
                        <td>{{ $c['doc_type'] }}</td>
                        <td class="mono">{{ $c['doc_number'] }}</td>
                        <td class="mono">{{ $c['original_invoice'] }}</td>
                        <td>{{ $c['date_iso'] }}</td>
                        <td class="num">{{ $money($c['total_paise']) }}</td>
                        <td>{{ $c['reason'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif

{{-- SECTION: UNIFIED SALES REGISTER --}}
@if(in_array($section, ['complete', 'sales_register'], true))
    @if($section === 'complete')
        <div class="page-break"></div>
    @endif

    <div class="section-title">Unified Sales &amp; Tax Invoice Register ({{ count($report['sales_register']) }} Invoices)</div>
    <table class="data">
        <thead>
            <tr>
                <th>Date</th>
                <th>Ch</th>
                <th>Invoice #</th>
                <th>Customer / GSTIN</th>
                <th>POS</th>
                <th class="num">Taxable</th>
                <th class="num">CGST</th>
                <th class="num">SGST</th>
                <th class="num">IGST</th>
                <th class="num">Total</th>
                <th class="num">COGS</th>
                <th class="num">Courier</th>
                <th class="num">Net Profit</th>
                <th class="num">Margin</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['sales_register'] as $r)
                <tr>
                    <td>{{ $r['date_iso'] }}</td>
                    <td>{{ $r['channel_key'] === 'b2b' ? 'B2B' : 'D2C' }}</td>
                    <td class="mono">{{ $r['invoice_number'] }}</td>
                    <td>{{ $r['customer_name'] }}{{ $r['customer_gstin'] ? ' (' . $r['customer_gstin'] . ')' : '' }}</td>
                    <td>{{ $r['pos_code'] }}</td>
                    <td class="num">{{ $money($r['taxable_paise']) }}</td>
                    <td class="num">{{ $money($r['cgst_paise']) }}</td>
                    <td class="num">{{ $money($r['sgst_paise']) }}</td>
                    <td class="num">{{ $money($r['igst_paise']) }}</td>
                    <td class="num"><strong>{{ $money($r['total_paise']) }}</strong></td>
                    <td class="num text-rose">{{ $money($r['cogs_paise']) }}</td>
                    <td class="num text-rose">{{ $money($r['courier_cost_paise']) }}</td>
                    <td class="num {{ $r['profit_paise'] >= 0 ? 'text-green' : 'text-rose' }}"><strong>{{ $money($r['profit_paise']) }}</strong></td>
                    <td class="num">{{ $r['margin_pct'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="14" style="text-align: center; color: #64748b;">No invoices in this period.</td></tr>
            @endforelse
            @if(!empty($report['sales_register']))
                <tr class="total-row">
                    <td colspan="5">GRAND TOTAL ({{ $kpi['total_invoices_count'] }} Invoices)</td>
                    <td class="num">{{ $money($kpi['taxable_paise']) }}</td>
                    <td class="num">{{ $money($kpi['cgst_paise']) }}</td>
                    <td class="num">{{ $money($kpi['sgst_paise']) }}</td>
                    <td class="num">{{ $money($kpi['igst_paise']) }}</td>
                    <td class="num">{{ $money($kpi['total_collectible_paise']) }}</td>
                    <td class="num">{{ $money($kpi['cogs_paise']) }}</td>
                    <td class="num">{{ $money($kpi['courier_cost_paise']) }}</td>
                    <td class="num">{{ $money($kpi['net_profit_paise']) }}</td>
                    <td class="num">{{ $kpi['net_margin_pct'] }}%</td>
                </tr>
            @endif
        </tbody>
    </table>
@endif

{{-- SECTION: SKU PROFITABILITY (for pnl & complete) --}}
@if(in_array($section, ['complete', 'pnl'], true) && !empty($report['sku_profitability']))
    <div class="section-title">SKU &amp; Product Profitability ({{ count($report['sku_profitability']) }} SKUs)</div>
    <table class="data">
        <thead>
            <tr>
                <th>SKU</th>
                <th>Product Name</th>
                <th>HSN</th>
                <th class="num">Qty</th>
                <th class="num">Taxable Sales</th>
                <th class="num">Output GST</th>
                <th class="num">Gross Sales</th>
                <th class="num">COGS</th>
                <th class="num">Gross Profit</th>
                <th class="num">Margin %</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['sku_profitability'] as $s)
                <tr>
                    <td class="mono">{{ $s['sku'] }}</td>
                    <td>{{ $s['name'] }}</td>
                    <td class="mono">{{ $s['hsn_code'] }}</td>
                    <td class="num">{{ $s['qty'] }}</td>
                    <td class="num">{{ $money($s['taxable_paise']) }}</td>
                    <td class="num">{{ $money($s['tax_paise']) }}</td>
                    <td class="num">{{ $money($s['total_paise']) }}</td>
                    <td class="num text-rose">{{ $money($s['cogs_paise']) }}</td>
                    <td class="num {{ $s['profit_paise'] >= 0 ? 'text-green' : 'text-rose' }}"><strong>{{ $money($s['profit_paise']) }}</strong></td>
                    <td class="num">{{ $s['margin_pct'] }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="footer-sign">
    System-generated accounting &amp; GST return summary from {{ $filters['store_legal_name'] }} (dhansree.com). Please reconcile Input Tax Credit (ITC) with GSTR-2B before final GSTR-3B filing.
</div>
</body>
</html>
