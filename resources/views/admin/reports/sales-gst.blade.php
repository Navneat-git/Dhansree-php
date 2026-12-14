@extends('layouts.admin')

@section('title', 'Sales, GSTR-1 & Profit/Loss Reports')

@section('content')
@php
    $money = static fn(int $paise): string => '₹' . number_format($paise / 100, 2);
    $baseQuery = [
        'period' => $filters['period'],
        'from' => $filters['from'],
        'to' => $filters['to'],
        'channel' => $filters['channel'],
        'scope' => $filters['scope'],
    ];
    $exportUrl = static fn(string $type): string => route('admin.reports.sales-gst.export', array_merge(['type' => $type], $baseQuery));
    $periodPresets = [
        'this_month' => 'This Month',
        'last_month' => 'Last Month',
        'this_quarter' => 'This Quarter',
        'last_quarter' => 'Last Quarter',
        'fy_current' => 'Current FY',
        'fy_previous' => 'Previous FY',
        'last_30_days' => 'Last 30 Days',
        'all' => 'All Time',
    ];
@endphp

<div class="max-w-7xl mx-auto space-y-6" x-data="{
    activeTab: 'overview',
    registerSearch: '',
    skuSearch: '',
    matchesSearch(haystack, query) {
        if (!query || !query.trim()) return true;
        return String(haystack || '').toLowerCase().includes(query.trim().toLowerCase());
    }
}">
    <!-- Header & Primary CS Download Pack -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                <span>Finance &amp; Compliance</span>
                <span>&rsaquo;</span>
                <span class="text-slate-800 font-semibold">Sales, GSTR-1 &amp; P&amp;L Analytics</span>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Sales, GST Filing (GSTR-1 / 3B) &amp; Profit / Loss</h1>
            <div class="flex flex-wrap items-center gap-2 mt-1.5 text-xs text-slate-600">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 font-medium">
                    Legal Entity: <strong>{{ $filters['store_legal_name'] }}</strong>
                </span>
                @if(!empty($filters['store_gstin']))
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 text-amber-900 border border-amber-200 font-mono font-semibold">
                        GSTIN: {{ $filters['store_gstin'] }}
                    </span>
                @endif
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100">
                    State: <strong>{{ $filters['store_state_code'] }}-{{ $filters['store_state_name'] }}</strong>
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-medium">
                    Period: {{ $filters['from'] ? $filters['from'] . ' to ' . $filters['to'] : 'All Time' }}
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ $exportUrl('ca-gst-pack-zip') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>CA / CS GST Pack (.ZIP)</span>
            </a>

            <a href="{{ $exportUrl('gstr1-gst-pdf') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm transition-all">
                <span>GSTR-1 / 3B PDF</span>
            </a>

            <a href="{{ $exportUrl('complete-report-pdf') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-800 text-xs font-bold shadow-2xs transition-all">
                <span>Complete Audit PDF</span>
            </a>

            <a href="{{ $exportUrl('pnl-pdf') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-800 text-xs font-bold shadow-2xs transition-all">
                <span>P&amp;L PDF</span>
            </a>

            <a href="{{ $exportUrl('gstr1-pack-zip') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs transition-all">
                <span>Owner Full Pack (.ZIP)</span>
            </a>

            <a href="{{ $exportUrl('gstr1-json') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-xs transition-all">
                <span>GSTR-1 JSON</span>
            </a>
        </div>
    </div>

    <!-- Period Presets & Filter Form -->
    <div class="rounded-2xl border border-slate-200/90 bg-white p-4 shadow-xs space-y-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Quick Period:</span>
            @foreach($periodPresets as $pKey => $pLabel)
                @php
                    $isActivePeriod = $filters['period'] === $pKey;
                @endphp
                <a href="{{ route('admin.reports.sales-gst.index', ['period' => $pKey, 'channel' => $filters['channel'], 'scope' => $filters['scope']]) }}"
                   class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors {{ $isActivePeriod ? 'bg-amber-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    {{ $pLabel }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('admin.reports.sales-gst.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end pt-2 border-t border-slate-100">
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">From Date</label>
                <input type="date" name="from" value="{{ $filters['from'] }}"
                       class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">To Date</label>
                <input type="date" name="to" value="{{ $filters['to'] }}"
                       class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Sales Channel</label>
                <select name="channel" class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
                    <option value="all" {{ $filters['channel'] === 'all' ? 'selected' : '' }}>All Channels (Retail + B2B)</option>
                    <option value="retail" {{ $filters['channel'] === 'retail' ? 'selected' : '' }}>Website Retail Only</option>
                    <option value="b2b" {{ $filters['channel'] === 'b2b' ? 'selected' : '' }}>Wholesale / B2B Invoices Only</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Order / Invoice Scope</label>
                <select name="scope" class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
                    <option value="confirmed" {{ $filters['scope'] === 'confirmed' ? 'selected' : '' }}>Confirmed Sales (Excl. Cancelled/Pending Pay)</option>
                    <option value="paid_only" {{ $filters['scope'] === 'paid_only' ? 'selected' : '' }}>Paid Only</option>
                    <option value="delivered_only" {{ $filters['scope'] === 'delivered_only' ? 'selected' : '' }}>Delivered Orders + B2B</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 px-4 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-colors">
                    Apply Filter
                </button>
                <a href="{{ route('admin.reports.sales-gst.index') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Top Executive KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Sales (Incl. GST)</div>
            <div class="text-2xl font-bold text-slate-900 mt-1 font-mono">{{ $money($kpi['total_collectible_paise']) }}</div>
            <div class="text-xs text-slate-500 mt-1.5 flex items-center justify-between">
                <span>{{ $kpi['total_invoices_count'] }} Invoices ({{ $kpi['retail_count'] }} Retail, {{ $kpi['b2b_count'] }} B2B)</span>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Net Taxable Revenue (Excl. GST)</div>
            <div class="text-2xl font-bold text-slate-900 mt-1 font-mono">{{ $money($kpi['taxable_paise']) }}</div>
            <div class="text-xs text-slate-500 mt-1.5">
                Discounts: <strong class="text-slate-700">{{ $money($kpi['discount_paise']) }}</strong>
                &bull; Cancelled: <strong class="text-rose-600">{{ $kpi['cancelled_count'] }}</strong>
            </div>
        </div>

        <div class="rounded-2xl border border-amber-200 bg-amber-50/40 p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Total Output GST Collected</div>
            <div class="text-2xl font-bold text-amber-950 mt-1 font-mono">{{ $money($kpi['total_output_gst_paise']) }}</div>
            <div class="text-[11px] text-amber-900 mt-1.5 space-x-1.5 font-mono">
                <span>CGST: {{ $money($kpi['cgst_paise']) }}</span>
                <span>SGST: {{ $money($kpi['sgst_paise']) }}</span>
                <span>IGST: {{ $money($kpi['igst_paise']) }}</span>
            </div>
        </div>

        <div class="rounded-2xl border {{ $kpi['net_profit_paise'] >= 0 ? 'border-emerald-200 bg-emerald-50/40' : 'border-rose-200 bg-rose-50/40' }} p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider {{ $kpi['net_profit_paise'] >= 0 ? 'text-emerald-800' : 'text-rose-800' }}">Net Operating Profit (After COGS &amp; Courier)</div>
            <div class="text-2xl font-bold {{ $kpi['net_profit_paise'] >= 0 ? 'text-emerald-950' : 'text-rose-950' }} mt-1 font-mono">
                {{ $money($kpi['net_profit_paise']) }}
            </div>
            <div class="text-xs {{ $kpi['net_profit_paise'] >= 0 ? 'text-emerald-800' : 'text-rose-800' }} mt-1.5 font-semibold">
                Net Margin: {{ $kpi['net_margin_pct'] }}% &bull; Gross Margin: {{ $kpi['gross_margin_pct'] }}%
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-900 font-medium flex items-center gap-2">
            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($kpi['cost_missing_units'] > 0)
        @php $missingCostEntries = $report['missing_cost_entries'] ?? []; @endphp
        <div x-data="{ showCostForm: {{ count($missingCostEntries) > 0 && count($missingCostEntries) <= 12 ? 'true' : 'false' }} }" class="rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-xs text-amber-900 space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2.5">
                <div class="flex items-start gap-2.5">
                    <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                    <div>
                        <strong>COGS Tracking Note:</strong> Cost price is tracked on <strong>{{ $kpi['cost_tracked_units'] }}</strong> of <strong>{{ $kpi['total_sold_units'] }}</strong> sold units (via Bulk Invoice Cost, Product Variant Cost, or Wholesale Purchases). <strong>{{ $kpi['cost_missing_units'] }}</strong> unit(s) currently have ₹0 purchase cost recorded, which overstates profit until their wholesale purchase cost is entered.
                    </div>
                </div>
                @if(count($missingCostEntries) > 0)
                    <button type="button" @click="showCostForm = !showCostForm" class="shrink-0 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold shadow-xs transition">
                        <span x-show="!showCostForm">Enter Missing Purchase Costs ({{ count($missingCostEntries) }})</span>
                        <span x-show="showCostForm" x-cloak>Hide Cost Form</span>
                    </button>
                @endif
            </div>

            @if(count($missingCostEntries) > 0)
                <form x-show="showCostForm" x-cloak method="POST" action="{{ route('admin.reports.sales-gst.update-costs') }}" class="bg-white rounded-lg border border-amber-200 overflow-hidden">
                    @csrf
                    <div class="px-3 py-2 bg-amber-100/60 border-b border-amber-200 flex items-center justify-between gap-2">
                        <span class="font-bold text-amber-950">Quick Purchase Cost Entry (Per Unit ₹ Excl. / Landed Cost)</span>
                        <span class="text-[11px] text-amber-800">Updates Product Variant Cost &amp; B2B Invoice Item Cost directly for accurate P&amp;L.</span>
                    </div>
                    <div class="overflow-x-auto max-h-72 overflow-y-auto">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase tracking-wider text-slate-600 sticky top-0">
                                <tr>
                                    <th class="px-3 py-2">Channel</th>
                                    <th class="px-3 py-2">Invoice / SKU</th>
                                    <th class="px-3 py-2">Item Name</th>
                                    <th class="px-3 py-2 text-right">Qty</th>
                                    <th class="px-3 py-2 text-right">Sale Value</th>
                                    <th class="px-3 py-2 text-right w-36">Unit Purchase Cost (₹)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs">
                                @foreach($missingCostEntries as $idx => $mc)
                                    <tr>
                                        <td class="px-3 py-2">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $mc['channel'] === 'B2B' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-700' }}">{{ $mc['channel'] }}</span>
                                        </td>
                                        <td class="px-3 py-2 font-mono text-[11px] text-slate-700">
                                            <div>{{ $mc['invoice_number'] }}</div>
                                            <div class="text-slate-400">{{ $mc['sku'] !== '' ? $mc['sku'] : '—' }}</div>
                                        </td>
                                        <td class="px-3 py-2 text-slate-800 font-medium">{{ $mc['item_name'] }}</td>
                                        <td class="px-3 py-2 text-right font-medium">{{ $mc['qty'] }}</td>
                                        <td class="px-3 py-2 text-right text-slate-700">₹{{ number_format(($mc['taxable_paise'] ?? 0) / 100, 2) }}</td>
                                        <td class="px-3 py-2 text-right">
                                            <input type="hidden" name="costs[{{ $idx }}][bulk_invoice_item_id]" value="{{ $mc['bulk_invoice_item_id'] ?? '' }}">
                                            <input type="hidden" name="costs[{{ $idx }}][variant_id]" value="{{ $mc['variant_id'] ?? '' }}">
                                            <input type="hidden" name="costs[{{ $idx }}][product_id]" value="{{ $mc['product_id'] ?? '' }}">
                                            <input type="number" step="0.01" min="0" name="costs[{{ $idx }}][cost_rupees]" placeholder="e.g. 450" class="w-28 px-2 py-1 text-right text-xs rounded border border-slate-300 focus:border-amber-500 focus:ring-amber-500">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-3 py-2.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs">
                            Save Purchase Costs &amp; Recalculate P&amp;L
                        </button>
                    </div>
                </form>
            @endif
        </div>
    @endif

    <!-- Navigation Tabs -->
    <div class="flex items-center gap-1.5 border-b border-slate-200 overflow-x-auto text-xs font-semibold">
        <button type="button" @click="activeTab = 'overview'"
                :class="activeTab === 'overview' ? 'border-amber-600 text-amber-800 bg-amber-50/70' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-3 border-b-2 whitespace-nowrap rounded-t-lg transition-all">
            Profit &amp; Loss + Overview
        </button>
        <button type="button" @click="activeTab = 'gstr1'"
                :class="activeTab === 'gstr1' ? 'border-amber-600 text-amber-800 bg-amber-50/70' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-3 border-b-2 whitespace-nowrap rounded-t-lg transition-all flex items-center gap-1.5">
            <span>GSTR-1 &amp; GSTR-3B (CS Filing)</span>
            <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">CS Pack</span>
        </button>
        <button type="button" @click="activeTab = 'register'"
                :class="activeTab === 'register' ? 'border-amber-600 text-amber-800 bg-amber-50/70' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-3 border-b-2 whitespace-nowrap rounded-t-lg transition-all">
            Sales &amp; Invoice Register ({{ count($report['sales_register']) }})
        </button>
        <button type="button" @click="activeTab = 'skus'"
                :class="activeTab === 'skus' ? 'border-amber-600 text-amber-800 bg-amber-50/70' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-3 border-b-2 whitespace-nowrap rounded-t-lg transition-all">
            SKU Profitability ({{ count($report['sku_profitability']) }})
        </button>
        <button type="button" @click="activeTab = 'purchases'"
                :class="activeTab === 'purchases' ? 'border-amber-600 text-amber-800 bg-amber-50/70' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-3 border-b-2 whitespace-nowrap rounded-t-lg transition-all">
            Wholesale Purchases &amp; Input GST ({{ $kpi['purchase_count'] }})
        </button>
    </div>

    <!-- TAB 1: OVERVIEW & PROFIT/LOSS -->
    <div x-show="activeTab === 'overview'" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <!-- P&L Statement Table (7 cols) -->
            <div class="lg:col-span-7 rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Profit &amp; Loss (P&amp;L) Summary Statement</h2>
                        <p class="text-[11px] text-slate-500">Tax-exclusive revenue vs COGS, courier expenses &amp; refunds</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="{{ $exportUrl('pnl-pdf') }}" class="text-xs font-bold text-rose-700 hover:underline">Download PDF</a>
                        <a href="{{ $exportUrl('pnl-summary') }}" class="text-xs font-semibold text-amber-700 hover:underline">Export CSV</a>
                    </div>
                </div>
                <table class="w-full text-xs">
                    <tbody class="divide-y divide-slate-100">
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-2.5 text-slate-700 font-medium">Gross Order / Item Value (Before Discounts)</td>
                            <td class="px-5 py-2.5 text-right font-mono font-semibold text-slate-900">{{ $money($kpi['subtotal_paise']) }}</td>
                        </tr>
                        <tr class="hover:bg-slate-50/70 text-rose-700">
                            <td class="px-5 py-2.5">Less: Discounts Given (Coupons / Invoice Discounts)</td>
                            <td class="px-5 py-2.5 text-right font-mono">-{{ $money($kpi['discount_paise']) }}</td>
                        </tr>
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-2.5 text-slate-700">Plus: Shipping &amp; Packaging Collected from Customers</td>
                            <td class="px-5 py-2.5 text-right font-mono text-slate-900">+{{ $money($kpi['shipping_collected_paise']) }}</td>
                        </tr>
                        <tr class="bg-slate-50/80 font-semibold">
                            <td class="px-5 py-2.5 text-slate-900">Total Collectible Invoice Value (Incl. GST)</td>
                            <td class="px-5 py-2.5 text-right font-mono text-slate-900">{{ $money($kpi['total_collectible_paise']) }}</td>
                        </tr>
                        <tr class="hover:bg-slate-50/70 text-amber-800">
                            <td class="px-5 py-2.5">Less: Output GST Payable to Govt (CGST + SGST + IGST)</td>
                            <td class="px-5 py-2.5 text-right font-mono">-{{ $money($kpi['total_output_gst_paise']) }}</td>
                        </tr>
                        <tr class="bg-amber-50/40 font-bold">
                            <td class="px-5 py-3 text-slate-900">Net Revenue / Taxable Turnover (Excl. GST)</td>
                            <td class="px-5 py-3 text-right font-mono text-slate-900">{{ $money($kpi['taxable_paise']) }}</td>
                        </tr>
                        <tr class="hover:bg-slate-50/70 text-rose-700">
                            <td class="px-5 py-2.5">Less: Cost of Goods Sold (COGS) <span class="text-[10px] text-slate-400">({{ $kpi['cost_tracked_units'] }}/{{ $kpi['total_sold_units'] }} units tracked)</span></td>
                            <td class="px-5 py-2.5 text-right font-mono">-{{ $money($kpi['cogs_paise']) }}</td>
                        </tr>
                        <tr class="bg-slate-50 font-bold">
                            <td class="px-5 py-2.5 text-slate-900">Gross Product Profit ({{ $kpi['gross_margin_pct'] }}%)</td>
                            <td class="px-5 py-2.5 text-right font-mono {{ $kpi['gross_profit_paise'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($kpi['gross_profit_paise']) }}</td>
                        </tr>
                        <tr class="hover:bg-slate-50/70 text-rose-700">
                            <td class="px-5 py-2.5">Less: Actual Courier / Shipping Cost</td>
                            <td class="px-5 py-2.5 text-right font-mono">-{{ $money($kpi['courier_cost_paise']) }}</td>
                        </tr>
                        <tr class="hover:bg-slate-50/70 text-rose-700">
                            <td class="px-5 py-2.5">Less: Processed Customer Refunds</td>
                            <td class="px-5 py-2.5 text-right font-mono">-{{ $money($kpi['refunds_paise']) }}</td>
                        </tr>
                        <tr class="{{ $kpi['net_profit_paise'] >= 0 ? 'bg-emerald-50 text-emerald-950' : 'bg-rose-50 text-rose-950' }} font-bold text-sm">
                            <td class="px-5 py-3">Net Operating Profit ({{ $kpi['net_margin_pct'] }}% Margin)</td>
                            <td class="px-5 py-3 text-right font-mono">{{ $money($kpi['net_profit_paise']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- GST Summary Breakdown (5 cols) -->
            <div class="lg:col-span-5 space-y-5">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
                    <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">GSTR-1 Outward Supplies Split</h3>
                    <div class="space-y-2.5 text-xs">
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div>
                                <div class="font-bold text-slate-800">B2B Supplies (Registered GSTIN)</div>
                                <div class="text-[11px] text-slate-500">GSTR-1 Table 4A/4B ({{ count($report['gstr1_b2b']) }} rows)</div>
                            </div>
                            <div class="text-right font-mono">
                                <div class="font-bold text-slate-900">{{ $money($kpi['b2b_taxable_paise']) }}</div>
                                <div class="text-[11px] text-amber-700">GST: {{ $money($kpi['b2b_tax_paise']) }}</div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div>
                                <div class="font-bold text-slate-800">B2CS Supplies (Consumer / Retail)</div>
                                <div class="text-[11px] text-slate-500">GSTR-1 Table 7 ({{ count($report['gstr1_b2cs']) }} state-rate groups)</div>
                            </div>
                            <div class="text-right font-mono">
                                <div class="font-bold text-slate-900">{{ $money($kpi['b2cs_taxable_paise']) }}</div>
                                <div class="text-[11px] text-amber-700">GST: {{ $money($kpi['b2cs_tax_paise']) }}</div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <div>
                                <div class="font-bold text-slate-800">B2CL Large (&gt; ₹2.5L Inter-State)</div>
                                <div class="text-[11px] text-slate-500">GSTR-1 Table 5A ({{ count($report['gstr1_b2cl']) }} invoices)</div>
                            </div>
                            <div class="text-right font-mono">
                                <div class="font-bold text-slate-900">{{ $money($kpi['b2cl_taxable_paise']) }}</div>
                                <div class="text-[11px] text-amber-700">IGST: {{ $money($kpi['b2cl_tax_paise']) }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-2.5 text-xs">
                    <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">GST Liability vs Logged Purchase ITC (Reference)</h3>
                    <div class="flex justify-between py-1">
                        <span class="text-slate-600">Total Output GST Liability:</span>
                        <span class="font-mono font-bold text-slate-900">{{ $money($kpi['total_output_gst_paise']) }}</span>
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-slate-600">Input GST Logged in Wholesale Purchases:</span>
                        <span class="font-mono font-semibold text-emerald-700">-{{ $money($kpi['purchase_input_gst_paise']) }}</span>
                    </div>
                    <div class="flex justify-between py-2 border-t border-slate-200 font-bold text-sm">
                        <span class="text-slate-900">Net Est. GST Liability (Verify vs GSTR-2B):</span>
                        <span class="font-mono text-amber-900">{{ $money($kpi['net_gst_payable_paise']) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Breakdown Table -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50/70">
                <h2 class="text-sm font-bold text-slate-900">Month-by-Month Sales, Output GST &amp; Profit Trend</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-2.5">Month</th>
                            <th class="px-4 py-2.5 text-right">Invoices</th>
                            <th class="px-4 py-2.5 text-right">Taxable Turnover</th>
                            <th class="px-4 py-2.5 text-right">CGST</th>
                            <th class="px-4 py-2.5 text-right">SGST</th>
                            <th class="px-4 py-2.5 text-right">IGST</th>
                            <th class="px-4 py-2.5 text-right">Total GST</th>
                            <th class="px-4 py-2.5 text-right">Invoice Total</th>
                            <th class="px-4 py-2.5 text-right">COGS + Courier</th>
                            <th class="px-4 py-2.5 text-right">Net Profit</th>
                            <th class="px-4 py-2.5 text-right">Margin %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($report['monthly_breakdown'] as $m)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-4 py-2.5 font-bold text-slate-900">{{ $m['month_label'] }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $m['orders_count'] }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-semibold">{{ $money($m['taxable_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($m['cgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($m['sgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($m['igst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono text-amber-800 font-semibold">{{ $money($m['tax_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold text-slate-900">{{ $money($m['total_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono text-rose-700">{{ $money($m['cogs_paise'] + $m['courier_cost_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold {{ $m['profit_paise'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($m['profit_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-semibold">{{ $m['margin_pct'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="px-4 py-8 text-center text-slate-400">No sales found in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: GSTR-1 & GSTR-3B FILING PACK -->
    <div x-show="activeTab === 'gstr1'" x-cloak class="space-y-6">
        <!-- CA / CS Filing Guidance Card -->
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs text-emerald-950 space-y-2">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <h2 class="text-sm font-bold text-emerald-950">What to Send Your CA / CS for GST Return Filing (GSTR-1 &amp; GSTR-3B)</h2>
                <a href="{{ $exportUrl('ca-gst-pack-zip') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs shrink-0">
                    Download CA / CS GST Pack (.ZIP) — Recommended
                </a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[11px] leading-relaxed">
                <div class="bg-white/90 rounded-lg border border-emerald-100 p-3">
                    <div class="font-bold text-emerald-900 mb-1">1. Outward Sales &amp; Tax (100% Covered in CA GST Pack .ZIP)</div>
                    <ul class="list-disc pl-4 space-y-0.5 text-slate-700">
                        <li><strong>GSTR-1 B2B Invoices CSV</strong> &amp; <strong>GSTR-1 B2CS State-wise Summary CSV</strong> (Retail + Marketplace).</li>
                        <li><strong>GSTR-1 B2CL Large CSV</strong>, <strong>HSN-wise Summary CSV</strong>, <strong>Documents Issued CSV</strong> &amp; <strong>Cancelled/Refunds CSV</strong>.</li>
                        <li><strong>GSTR-3B Table 3.1(a) / 3.2 Tax Liability Summary CSV</strong> &amp; <strong>GSTR-1 &amp; 3B CA PDF</strong>.</li>
                        <li><strong>GST Sales Invoice Register CSV</strong> (invoice numbers, GSTIN, taxable value, CGST/SGST/IGST — excludes internal purchase cost &amp; profit) + <strong>GSTR-1 Portal JSON</strong>.</li>
                    </ul>
                </div>
                <div class="bg-white/90 rounded-lg border border-emerald-100 p-3">
                    <div class="font-bold text-emerald-900 mb-1">2. Also Send Your CA Outside Website (If Applicable)</div>
                    <ul class="list-disc pl-4 space-y-0.5 text-slate-700">
                        <li><strong>Purchase Bills / GSTR-2B Invoices</strong> from suppliers &amp; courier/packaging GST bills (for Input Tax Credit claim in GSTR-3B).</li>
                        <li><strong>Meesho / Flipkart / Amazon TCS &amp; Monthly Tax Statements</strong> (if you sold on marketplaces outside this website).</li>
                        <li><em>Note: The CA GST Pack intentionally excludes your private Profit &amp; Loss and Purchase Cost sheets. Use <strong>Owner Full Pack (.ZIP)</strong> for internal accounting.</em></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Quick CS Download Bar -->
        <div class="rounded-2xl border-2 border-amber-200 bg-gradient-to-r from-amber-50/80 via-white to-orange-50/50 p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Ready-to-File CS / CA GST Downloads</h2>
                <p class="text-xs text-slate-600 mt-0.5">All CSV files include UTF-8 encoding and match GST Offline Tool / Tally / ClearTax column conventions.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ $exportUrl('ca-gst-pack-zip') }}" class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs">CA / CS GST Pack (.ZIP)</a>
                <a href="{{ $exportUrl('gstr1-gst-pdf') }}" class="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs">GSTR-1 &amp; 3B PDF</a>
                <a href="{{ $exportUrl('ca-gst-sales-register') }}" class="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-slate-800">GST Sales Register CSV</a>
                <a href="{{ $exportUrl('gstr1-b2b') }}" class="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-slate-800">B2B CSV</a>
                <a href="{{ $exportUrl('gstr1-b2cs') }}" class="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-slate-800">B2CS CSV</a>
                <a href="{{ $exportUrl('gstr1-hsn') }}" class="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-slate-800">HSN Summary CSV</a>
                <a href="{{ $exportUrl('gstr1-docs') }}" class="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-slate-800">Docs Issued CSV</a>
                <a href="{{ $exportUrl('gstr3b') }}" class="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-xs font-semibold text-slate-800">GSTR-3B CSV</a>
                <a href="{{ $exportUrl('gstr1-json') }}" class="px-3 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold">GSTR-1 JSON</a>
                <a href="{{ $exportUrl('gstr1-pack-zip') }}" class="px-3.5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs">Owner Full Pack (.ZIP)</a>
            </div>
        </div>

        <!-- GSTR-3B Summary -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                <h3 class="text-sm font-bold text-slate-900">GSTR-3B Summary (Table 3.1(a) Outward Supplies &amp; Table 3.2 Inter-State Unregistered)</h3>
                <a href="{{ $exportUrl('gstr3b') }}" class="text-xs font-semibold text-amber-700 hover:underline">Download GSTR-3B CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-2.5">Table</th>
                            <th class="px-4 py-2.5">Nature of Supply / Place of Supply</th>
                            <th class="px-4 py-2.5 text-right">Taxable Value</th>
                            <th class="px-4 py-2.5 text-right">IGST</th>
                            <th class="px-4 py-2.5 text-right">CGST</th>
                            <th class="px-4 py-2.5 text-right">SGST</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @php $t31 = $report['gstr3b']['table_3_1_a']; @endphp
                        <tr class="bg-amber-50/30 font-semibold">
                            <td class="px-4 py-2.5 font-mono">3.1(a)</td>
                            <td class="px-4 py-2.5 text-slate-900">{{ $t31['description'] }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $money($t31['taxable_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $money($t31['igst_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $money($t31['cgst_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $money($t31['sgst_paise']) }}</td>
                        </tr>
                        @foreach($report['gstr3b']['table_3_2_unregistered'] as $u)
                            <tr>
                                <td class="px-4 py-2 font-mono text-slate-500">3.2</td>
                                <td class="px-4 py-2 text-slate-700">Inter-state Unregistered Supplies &mdash; {{ $u['place_of_supply'] }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ $money($u['taxable_paise']) }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ $money($u['igst_paise']) }}</td>
                                <td class="px-4 py-2 text-right font-mono">₹0.00</td>
                                <td class="px-4 py-2 text-right font-mono">₹0.00</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- GSTR-1 B2B (Table 4) -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                <h3 class="text-sm font-bold text-slate-900">GSTR-1 B2B Invoices (Table 4A &mdash; With Buyer GSTIN) ({{ count($report['gstr1_b2b']) }})</h3>
                <a href="{{ $exportUrl('gstr1-b2b') }}" class="text-xs font-semibold text-amber-700 hover:underline">Download B2B CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-2.5">Buyer GSTIN</th>
                            <th class="px-4 py-2.5">Receiver Name</th>
                            <th class="px-4 py-2.5">Invoice #</th>
                            <th class="px-4 py-2.5">Date</th>
                            <th class="px-4 py-2.5">Place of Supply</th>
                            <th class="px-4 py-2.5 text-right">Rate %</th>
                            <th class="px-4 py-2.5 text-right">Taxable Value</th>
                            <th class="px-4 py-2.5 text-right">IGST</th>
                            <th class="px-4 py-2.5 text-right">CGST</th>
                            <th class="px-4 py-2.5 text-right">SGST</th>
                            <th class="px-4 py-2.5 text-right">Invoice Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($report['gstr1_b2b'] as $r)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 font-mono font-bold text-slate-800">{{ $r['gstin'] }}</td>
                                <td class="px-4 py-2.5 font-semibold text-slate-900">{{ $r['receiver_name'] }}</td>
                                <td class="px-4 py-2.5 font-mono"><a href="{{ $r['invoice_url'] }}" target="_blank" class="text-amber-700 hover:underline">{{ $r['invoice_number'] }}</a></td>
                                <td class="px-4 py-2.5">{{ $r['invoice_date'] }}</td>
                                <td class="px-4 py-2.5">{{ $r['place_of_supply'] }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $r['gst_rate_pct'] }}%</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['taxable_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['igst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['cgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['sgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold">{{ $money($r['invoice_value_paise']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="px-4 py-6 text-center text-slate-400">No B2B GSTIN invoices in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- GSTR-1 B2CS (Table 7) -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                <h3 class="text-sm font-bold text-slate-900">GSTR-1 B2CS Summary (Table 7 &mdash; State &amp; Rate Consolidated) ({{ count($report['gstr1_b2cs']) }})</h3>
                <a href="{{ $exportUrl('gstr1-b2cs') }}" class="text-xs font-semibold text-amber-700 hover:underline">Download B2CS CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-2.5">Place Of Supply</th>
                            <th class="px-4 py-2.5">Supply Type</th>
                            <th class="px-4 py-2.5 text-right">GST Rate</th>
                            <th class="px-4 py-2.5 text-right">Taxable Value</th>
                            <th class="px-4 py-2.5 text-right">IGST</th>
                            <th class="px-4 py-2.5 text-right">CGST</th>
                            <th class="px-4 py-2.5 text-right">SGST</th>
                            <th class="px-4 py-2.5 text-right">Total Tax</th>
                            <th class="px-4 py-2.5 text-right">Total Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($report['gstr1_b2cs'] as $r)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 font-semibold text-slate-900">{{ $r['place_of_supply'] }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $r['supply_type'] === 'Inter-State' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800' }}">
                                        {{ $r['supply_type'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $r['gst_rate_pct'] }}%</td>
                                <td class="px-4 py-2.5 text-right font-mono font-semibold">{{ $money($r['taxable_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['igst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['cgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($r['sgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono text-amber-800 font-semibold">{{ $money($r['tax_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold">{{ $money($r['total_paise']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-6 text-center text-slate-400">No B2CS outward supplies in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- GSTR-1 HSN Summary (Table 12) -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                <h3 class="text-sm font-bold text-slate-900">GSTR-1 HSN / SAC Summary (Table 12 &mdash; Includes Shipping SAC 996812) ({{ count($report['gstr1_hsn']) }})</h3>
                <a href="{{ $exportUrl('gstr1-hsn') }}" class="text-xs font-semibold text-amber-700 hover:underline">Download HSN CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                        <tr>
                            <th class="px-4 py-2.5">HSN / SAC</th>
                            <th class="px-4 py-2.5">Description</th>
                            <th class="px-4 py-2.5">UQC</th>
                            <th class="px-4 py-2.5 text-right">Qty</th>
                            <th class="px-4 py-2.5 text-right">Rate %</th>
                            <th class="px-4 py-2.5 text-right">Total Value</th>
                            <th class="px-4 py-2.5 text-right">Taxable Value</th>
                            <th class="px-4 py-2.5 text-right">IGST</th>
                            <th class="px-4 py-2.5 text-right">CGST</th>
                            <th class="px-4 py-2.5 text-right">SGST</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($report['gstr1_hsn'] as $h)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 font-mono font-bold text-slate-900">{{ $h['hsn_code'] }}</td>
                                <td class="px-4 py-2.5 text-slate-700">{{ $h['description'] }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-500">{{ $h['uqc'] }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-semibold">{{ $h['total_qty'] }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $h['gst_rate_pct'] }}%</td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold">{{ $money($h['total_value_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($h['taxable_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($h['igst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($h['cgst_paise']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ $money($h['sgst_paise']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-4 py-6 text-center text-slate-400">No HSN data in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Table 13 Docs + Cancelled/Refunds -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
                <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                    <h3 class="text-sm font-bold text-slate-900">GSTR-1 Documents Issued (Table 13)</h3>
                    <a href="{{ $exportUrl('gstr1-docs') }}" class="text-xs font-semibold text-amber-700 hover:underline">Download CSV</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                            <tr>
                                <th class="px-4 py-2.5">Nature of Document</th>
                                <th class="px-4 py-2.5">Sr. From</th>
                                <th class="px-4 py-2.5">Sr. To</th>
                                <th class="px-4 py-2.5 text-right">Total</th>
                                <th class="px-4 py-2.5 text-right">Cancelled</th>
                                <th class="px-4 py-2.5 text-right">Net Issued</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($report['gstr1_docs'] as $d)
                                <tr>
                                    <td class="px-4 py-2.5 font-medium text-slate-800">{{ $d['nature'] }}</td>
                                    <td class="px-4 py-2.5 font-mono text-[11px]">{{ $d['sr_from'] }}</td>
                                    <td class="px-4 py-2.5 font-mono text-[11px]">{{ $d['sr_to'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono">{{ $d['total_number'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-rose-600">{{ $d['cancelled'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-emerald-700">{{ $d['net_issued'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No invoices issued in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
                <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
                    <h3 class="text-sm font-bold text-slate-900">Cancelled Orders &amp; Processed Refunds ({{ count($report['gstr1_cdn']) }})</h3>
                    <a href="{{ $exportUrl('gstr1-cdn') }}" class="text-xs font-semibold text-amber-700 hover:underline">Download CSV</a>
                </div>
                <div class="overflow-x-auto max-h-64">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                            <tr>
                                <th class="px-4 py-2.5">Type</th>
                                <th class="px-4 py-2.5">Ref #</th>
                                <th class="px-4 py-2.5">Date</th>
                                <th class="px-4 py-2.5 text-right">Amount</th>
                                <th class="px-4 py-2.5">Reason</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($report['gstr1_cdn'] as $c)
                                <tr>
                                    <td class="px-4 py-2"><span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold">{{ $c['doc_type'] }}</span></td>
                                    <td class="px-4 py-2 font-mono">{{ $c['doc_number'] }}</td>
                                    <td class="px-4 py-2">{{ $c['date_iso'] }}</td>
                                    <td class="px-4 py-2 text-right font-mono font-semibold">{{ $money($c['total_paise']) }}</td>
                                    <td class="px-4 py-2 text-slate-600">{{ $c['reason'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No cancelled orders or refunds in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: SALES & INVOICE REGISTER -->
    <div x-show="activeTab === 'register'" x-cloak class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50/70">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Unified Sales &amp; Tax Invoice Register (Retail + B2B)</h2>
                <p class="text-[11px] text-slate-500">Per-invoice GST split, COGS, courier cost &amp; net margin</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" x-model="registerSearch" placeholder="Search invoice #, order #, customer, GSTIN..."
                       class="px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white w-64">
                <a href="{{ $exportUrl('sales-register-pdf') }}" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">Register PDF</a>
                <a href="{{ $exportUrl('sales-register') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">Invoice CSV</a>
                <a href="{{ $exportUrl('item-sales-register') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold">Line-Item CSV</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                    <tr>
                        <th class="px-3 py-2.5">Date</th>
                        <th class="px-3 py-2.5">Channel</th>
                        <th class="px-3 py-2.5">Invoice #</th>
                        <th class="px-3 py-2.5">Customer / GSTIN</th>
                        <th class="px-3 py-2.5">POS</th>
                        <th class="px-3 py-2.5 text-right">Taxable</th>
                        <th class="px-3 py-2.5 text-right">CGST</th>
                        <th class="px-3 py-2.5 text-right">SGST</th>
                        <th class="px-3 py-2.5 text-right">IGST</th>
                        <th class="px-3 py-2.5 text-right">Total</th>
                        <th class="px-3 py-2.5 text-right">COGS</th>
                        <th class="px-3 py-2.5 text-right">Courier</th>
                        <th class="px-3 py-2.5 text-right">Profit</th>
                        <th class="px-3 py-2.5 text-right">Margin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($report['sales_register'] as $r)
                        @php
                            $searchStr = strtolower($r['invoice_number'] . ' ' . $r['order_number'] . ' ' . $r['customer_name'] . ' ' . $r['customer_gstin'] . ' ' . $r['place_of_supply']);
                        @endphp
                        <tr x-show="matchesSearch(@js($searchStr), registerSearch)" class="hover:bg-slate-50/80">
                            <td class="px-3 py-2.5 text-slate-600">{{ $r['date_display'] }}</td>
                            <td class="px-3 py-2.5">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $r['channel_key'] === 'b2b' ? 'bg-amber-100 text-amber-900' : 'bg-blue-100 text-blue-800' }}">
                                    {{ $r['channel_key'] === 'b2b' ? 'B2B' : 'Retail' }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 font-mono">
                                <a href="{{ $r['invoice_url'] }}" target="_blank" class="font-bold text-amber-700 hover:underline">{{ $r['invoice_number'] }}</a>
                                @if($r['order_number'] !== $r['invoice_number'])
                                    <div class="text-[10px] text-slate-400"><a href="{{ $r['detail_url'] }}" class="hover:underline">{{ $r['order_number'] }}</a></div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-semibold text-slate-800 max-w-[200px] truncate">{{ $r['customer_name'] }}</div>
                                @if($r['customer_gstin'])
                                    <div class="text-[10px] font-mono text-emerald-700">{{ $r['customer_gstin'] }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-slate-600">{{ $r['place_of_supply'] }}</td>
                            <td class="px-3 py-2.5 text-right font-mono">{{ $money($r['taxable_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono">{{ $money($r['cgst_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono">{{ $money($r['sgst_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono">{{ $money($r['igst_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono font-bold text-slate-900">{{ $money($r['total_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono text-rose-700">
                                {{ $money($r['cogs_paise']) }}
                                @if($r['cost_missing_units'] > 0)
                                    <span title="Some items lack cost price" class="text-[10px] text-amber-600 font-bold">*</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right font-mono text-rose-700">{{ $money($r['courier_cost_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono font-bold {{ $r['profit_paise'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($r['profit_paise']) }}</td>
                            <td class="px-3 py-2.5 text-right font-mono font-semibold">{{ $r['margin_pct'] }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="14" class="px-4 py-8 text-center text-slate-400">No invoices match your filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 4: SKU PROFITABILITY -->
    <div x-show="activeTab === 'skus'" x-cloak class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50/70">
            <div>
                <h2 class="text-sm font-bold text-slate-900">SKU &amp; Product Profitability</h2>
                <p class="text-[11px] text-slate-500">Top performing SKUs by taxable turnover, COGS &amp; gross product margin</p>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" x-model="skuSearch" placeholder="Search SKU, product name, HSN..."
                       class="px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white w-60">
                <a href="{{ $exportUrl('sku-profitability') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">Download SKU CSV</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-2.5">SKU</th>
                        <th class="px-4 py-2.5">Product Name</th>
                        <th class="px-4 py-2.5">HSN</th>
                        <th class="px-4 py-2.5 text-right">Units</th>
                        <th class="px-4 py-2.5 text-right">Taxable Sales</th>
                        <th class="px-4 py-2.5 text-right">Output GST</th>
                        <th class="px-4 py-2.5 text-right">Gross Sales</th>
                        <th class="px-4 py-2.5 text-right">COGS</th>
                        <th class="px-4 py-2.5 text-right">Gross Profit</th>
                        <th class="px-4 py-2.5 text-right">Margin %</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($report['sku_profitability'] as $s)
                        @php $skuSearchText = strtolower($s['sku'] . ' ' . $s['name'] . ' ' . $s['hsn_code']); @endphp
                        <tr x-show="matchesSearch(@js($skuSearchText), skuSearch)" class="hover:bg-slate-50/80">
                            <td class="px-4 py-2.5 font-mono font-bold text-slate-800">{{ $s['sku'] }}</td>
                            <td class="px-4 py-2.5 font-medium text-slate-900 max-w-xs truncate">{{ $s['name'] }}</td>
                            <td class="px-4 py-2.5 font-mono text-slate-500">{{ $s['hsn_code'] }}</td>
                            <td class="px-4 py-2.5 text-right font-mono font-semibold">{{ $s['qty'] }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $money($s['taxable_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono text-amber-800">{{ $money($s['tax_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono font-semibold">{{ $money($s['total_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono text-rose-700">
                                {{ $money($s['cogs_paise']) }}
                                @if($s['cost_tracked_qty'] < $s['qty'])
                                    <span class="text-[10px] text-amber-600 font-bold" title="Missing cost on {{ $s['qty'] - $s['cost_tracked_qty'] }} unit(s)">*</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold {{ $s['profit_paise'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($s['profit_paise']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold">{{ $s['margin_pct'] }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">No SKU sales in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 5: WHOLESALE PURCHASES & INPUT GST -->
    <div x-show="activeTab === 'purchases'" x-cloak class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50/70">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Wholesale Stock Purchases &amp; Input GST Log</h2>
                <p class="text-[11px] text-slate-500">Logged purchases in this period (Reference for Input GST credit reconciliation against GSTR-2B)</p>
            </div>
            <a href="{{ $exportUrl('wholesale-purchases') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">Download Purchases CSV</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-2.5">Date</th>
                        <th class="px-4 py-2.5">SKU</th>
                        <th class="px-4 py-2.5">Product</th>
                        <th class="px-4 py-2.5">Supplier / Brand</th>
                        <th class="px-4 py-2.5 text-right">Qty</th>
                        <th class="px-4 py-2.5 text-right">Cost (Excl. GST)</th>
                        <th class="px-4 py-2.5 text-right">GST %</th>
                        <th class="px-4 py-2.5 text-right">Input GST</th>
                        <th class="px-4 py-2.5 text-right">Total Cost</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($report['purchases'] as $p)
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-4 py-2.5 text-slate-600">{{ $p['date'] }}</td>
                            <td class="px-4 py-2.5 font-mono font-bold text-slate-800">{{ $p['sku'] }}</td>
                            <td class="px-4 py-2.5 text-slate-900 max-w-xs truncate">{{ $p['product_name'] }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $p['supplier'] }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $p['qty'] }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">₹{{ number_format($p['cost_rupees'], 2) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ $p['gst_percent'] }}%</td>
                            <td class="px-4 py-2.5 text-right font-mono text-emerald-700 font-semibold">₹{{ number_format($p['gst_amount_rupees'], 2) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold text-slate-900">₹{{ number_format($p['total_cost_rupees'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">No wholesale purchase entries recorded in this date range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
