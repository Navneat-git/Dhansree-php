<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\BulkInvoice;
use App\Models\Order;
use App\Models\PaymentRefund;
use App\Models\StoreSettings;
use App\Models\WholesalePurchase;
use App\Support\Commerce\IndianStates;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

class SalesGstReportService
{
    public const VALID_PERIODS = [
        'this_month',
        'last_month',
        'this_quarter',
        'last_quarter',
        'fy_current',
        'fy_previous',
        'last_30_days',
        'all',
        'custom',
    ];

    public const VALID_CHANNELS = ['all', 'retail', 'b2b'];
    public const VALID_SCOPES = ['confirmed', 'paid_only', 'delivered_only'];

    /**
     * Build complete Sales, GSTR-1 / GSTR-3B & Profit/Loss report payload for a date range and filters.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function buildReport(array $input = []): array
    {
        $store = StoreSettings::current();
        $tz = $store->time_zone ?: 'Asia/Kolkata';
        $storeStateCode = $store->state_code ?: '08';

        $filters = $this->resolveFilters($input, $tz);
        $filters['store_gstin'] = trim((string) ($store->gstin ?? ''));
        $filters['store_legal_name'] = trim((string) ($store->legal_name ?: $store->store_name ?: 'Dhansree'));
        $filters['store_state_code'] = $storeStateCode;
        $filters['store_state_name'] = IndianStates::getName($storeStateCode) ?? 'Rajasthan';

        $wholesaleLookup = $this->buildWholesaleCostLookup();

        // Fetch Retail Orders (valid vs cancelled/expired)
        $retailAll = $this->queryRetailOrders($filters);
        $b2bAll = $this->queryB2bInvoices($filters);
        $refunds = $this->queryRefunds($filters);
        $purchases = $this->queryPurchases($filters);

        $salesRegister = [];
        $itemRegister = [];
        $gstr1B2b = [];
        $gstr1B2cl = [];
        $b2csBuckets = [];
        $hsnBuckets = [];
        $cancelledDocs = [];
        $skuBuckets = [];
        $monthlyBuckets = [];
        $missingCostBuckets = [];

        $retailActive = collect();
        $b2bActive = collect();
        $cancelledCount = 0;
        $pendingPaymentCount = 0;

        // Track document serial ranges for GSTR-1 Table 13
        $retailInvNums = [];
        $retailCancelledCount = 0;
        $b2bInvNums = [];
        $b2bCancelledCount = 0;

        foreach ($retailAll as $order) {
            $statusVal = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;
            $payStatusVal = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status;
            $invNumber = $order->invoice_number ?: ('INV-' . substr((string) $order->order_number, 3));
            $placedLocal = $order->placed_at ? $order->placed_at->copy()->setTimezone($tz) : Carbon::now($tz);

            if ($statusVal === OrderStatus::PENDING_PAYMENT->value || $statusVal === OrderStatus::EXPIRED->value) {
                $pendingPaymentCount++;
                continue;
            }

            if ($statusVal === OrderStatus::CANCELLED->value) {
                $cancelledCount++;
                if (!empty($order->invoice_number)) {
                    $retailInvNums[] = $order->invoice_number;
                    $retailCancelledCount++;
                }
                $cancelledDocs[] = $this->formatCancelledRetailDoc($order, $invNumber, $placedLocal, $storeStateCode);
                continue;
            }

            if (!$this->matchesRetailScope($order, $filters['scope'])) {
                continue;
            }

            $retailActive->push($order);
            $retailInvNums[] = $invNumber;

            $posCode = $order->place_of_supply_state_code
                ?: ($order->shippingAddress?->state_code ?: $storeStateCode);
            $posName = IndianStates::getName($posCode) ?? 'Other';
            $posDisplay = "{$posCode}-{$posName}";
            $supplyType = $this->resolveSupplyTypeLabel($order->supply_type?->value ?? null, $posCode, $storeStateCode, (int) $order->igst_paise);

            // Compute COGS & Item rows for this order
            $orderCogsPaise = 0;
            $orderCostTracked = 0;
            $orderCostMissing = 0;
            $orderRateTaxBuckets = [];

            foreach ($order->items as $item) {
                $qty = max(1, (int) $item->quantity);
                [$unitCostPaise, $costSource] = $this->resolveItemUnitCost($item, $wholesaleLookup);
                $lineCogs = $unitCostPaise !== null ? ($unitCostPaise * $qty) : 0;
                if ($unitCostPaise !== null) {
                    $orderCostTracked += $qty;
                    $orderCogsPaise += $lineCogs;
                } else {
                    $orderCostMissing += $qty;
                    $missKey = 'retail_' . ($item->variant_id ?: ($item->sku ?: $item->id));
                    $missingCostBuckets[$missKey] ??= [
                        'key' => $missKey,
                        'channel' => 'Retail',
                        'invoice_number' => $invNumber,
                        'item_name' => $item->product_name,
                        'sku' => $item->sku ?: '-',
                        'qty' => 0,
                        'taxable_paise' => 0,
                        'product_id' => $item->product_id,
                        'variant_id' => $item->variant_id,
                        'bulk_invoice_item_id' => null,
                    ];
                    $missingCostBuckets[$missKey]['qty'] += $qty;
                    $missingCostBuckets[$missKey]['taxable_paise'] += (int) ($item->taxable_paise ?? 0);
                }

                $gstPct = round(((int) ($item->gst_rate_bps ?? 0)) / 100, 2);
                $hsn = trim((string) ($item->hsn_code ?: '6204'));
                $itemTaxable = (int) ($item->taxable_paise ?? 0);
                $itemCgst = (int) ($item->cgst_paise ?? 0);
                $itemSgst = (int) ($item->sgst_paise ?? 0);
                $itemIgst = (int) ($item->igst_paise ?? 0);
                $itemTax = (int) ($item->tax_paise ?? ($itemCgst + $itemSgst + $itemIgst));
                $itemTotal = (int) ($item->line_total_paise ?? ($itemTaxable + $itemTax));

                $this->accumulateRateBucket($orderRateTaxBuckets, $gstPct, $itemTaxable, $itemCgst, $itemSgst, $itemIgst, $itemTax, $itemTotal);
                $this->accumulateHsnBucket($hsnBuckets, $hsn, $item->product_name, 'PCS', $gstPct, $qty, $itemTotal, $itemTaxable, $itemIgst, $itemCgst, $itemSgst);
                $this->accumulateSkuBucket($skuBuckets, $item, $qty, $itemTaxable, $itemTax, $itemTotal, $lineCogs, $unitCostPaise !== null);

                $itemRegister[] = [
                    'channel' => 'Website Retail',
                    'date' => $placedLocal->format('Y-m-d'),
                    'invoice_number' => $invNumber,
                    'order_number' => $order->order_number,
                    'sku' => $item->sku ?: '-',
                    'product_name' => $item->product_name,
                    'hsn_code' => $hsn,
                    'qty' => $qty,
                    'gst_rate_pct' => $gstPct,
                    'taxable_paise' => $itemTaxable,
                    'cgst_paise' => $itemCgst,
                    'sgst_paise' => $itemSgst,
                    'igst_paise' => $itemIgst,
                    'tax_paise' => $itemTax,
                    'total_paise' => $itemTotal,
                    'cogs_paise' => $lineCogs,
                    'cost_tracked' => $unitCostPaise !== null,
                    'cost_source' => $costSource,
                    'profit_paise' => $itemTaxable - $lineCogs,
                ];
            }

            // Include Retail Shipping Tax in HSN 996812 & Rate Buckets
            if ((int) $order->shipping_paise > 0) {
                $shipTotal = (int) $order->shipping_paise;
                $shipTaxable = (int) ($order->shipping_taxable_paise ?: $shipTotal);
                $shipTax = (int) ($order->shipping_tax_paise ?? 0);
                $shipGstPct = round(((int) ($order->shipping_gst_rate_bps ?? 0)) / 100, 2);
                [$shipCgst, $shipSgst, $shipIgst] = $this->splitTaxBySupply($shipTax, $supplyType);

                $this->accumulateRateBucket($orderRateTaxBuckets, $shipGstPct, $shipTaxable, $shipCgst, $shipSgst, $shipIgst, $shipTax, $shipTotal);
                $this->accumulateHsnBucket($hsnBuckets, '996812', 'Freight & Courier Charges', 'OTH', $shipGstPct, 1, $shipTotal, $shipTaxable, $shipIgst, $shipCgst, $shipSgst);
            }

            // B2CL (> ₹2,50,000 Inter-state unregistered) vs B2CS
            $isB2cl = ($supplyType === 'INTER_STATE' && (int) $order->total_paise > 25000000);
            foreach ($orderRateTaxBuckets as $rateStr => $bucket) {
                if ($isB2cl) {
                    $gstr1B2cl[] = [
                        'invoice_number' => $invNumber,
                        'invoice_date' => $placedLocal->format('d-M-Y'),
                        'invoice_date_iso' => $placedLocal->format('Y-m-d'),
                        'invoice_value_paise' => (int) $order->total_paise,
                        'place_of_supply' => $posDisplay,
                        'pos_code' => $posCode,
                        'gst_rate_pct' => (float) $rateStr,
                        'taxable_paise' => $bucket['taxable_paise'],
                        'igst_paise' => $bucket['igst_paise'],
                        'cess_paise' => 0,
                        'channel' => 'Website Retail',
                    ];
                } else {
                    $this->accumulateB2csBucket(
                        $b2csBuckets,
                        $posCode,
                        $posName,
                        $supplyType,
                        (float) $rateStr,
                        $bucket['taxable_paise'],
                        $bucket['cgst_paise'],
                        $bucket['sgst_paise'],
                        $bucket['igst_paise'],
                        $bucket['tax_paise'],
                        $bucket['total_paise']
                    );
                }
            }

            $courierCostPaise = $this->resolveRetailCourierCost($order);
            $taxablePaise = (int) ($order->taxable_paise ?? 0);
            $profitPaise = $taxablePaise - $orderCogsPaise - $courierCostPaise;

            $row = [
                'channel' => 'Website Retail',
                'channel_key' => 'retail',
                'id' => $order->id,
                'invoice_url' => route('admin.orders.invoice', $order),
                'detail_url' => route('admin.orders.show', $order),
                'date_iso' => $placedLocal->format('Y-m-d'),
                'date_display' => $placedLocal->format('d M Y'),
                'month_key' => $placedLocal->format('Y-m'),
                'month_label' => $placedLocal->format('M Y'),
                'order_number' => $order->order_number,
                'invoice_number' => $invNumber,
                'status' => $statusVal,
                'payment_method' => $order->payment_method?->value ?? (string) $order->payment_method,
                'payment_status' => $payStatusVal,
                'customer_name' => $order->customer_name ?: 'Walk-in / Customer',
                'customer_gstin' => '',
                'place_of_supply' => $posDisplay,
                'pos_code' => $posCode,
                'supply_type' => $supplyType,
                'subtotal_paise' => (int) ($order->subtotal_paise ?? 0),
                'discount_paise' => (int) ($order->discount_paise ?? 0),
                'shipping_collected_paise' => (int) ($order->shipping_paise ?? 0),
                'taxable_paise' => $taxablePaise,
                'cgst_paise' => (int) ($order->cgst_paise ?? 0),
                'sgst_paise' => (int) ($order->sgst_paise ?? 0),
                'igst_paise' => (int) ($order->igst_paise ?? 0),
                'tax_paise' => (int) ($order->tax_paise ?? 0),
                'total_paise' => (int) ($order->total_paise ?? 0),
                'cogs_paise' => $orderCogsPaise,
                'courier_cost_paise' => $courierCostPaise,
                'profit_paise' => $profitPaise,
                'margin_pct' => $taxablePaise > 0 ? round(($profitPaise / $taxablePaise) * 100, 2) : 0.0,
                'cost_tracked_units' => $orderCostTracked,
                'cost_missing_units' => $orderCostMissing,
            ];
            $salesRegister[] = $row;
            $this->accumulateMonthlyBucket($monthlyBuckets, $row);
        }

        // Process Bulk / B2B Invoices
        foreach ($b2bAll as $inv) {
            $invStatus = strtoupper((string) ($inv->payment_status ?: 'UNPAID'));
            $invDate = $inv->invoice_date ? $inv->invoice_date->copy() : Carbon::now($tz);

            if ($invStatus === 'CANCELLED') {
                $cancelledCount++;
                $b2bInvNums[] = $inv->invoice_number;
                $b2bCancelledCount++;
                $cancelledDocs[] = $this->formatCancelledB2bDoc($inv, $invDate);
                continue;
            }

            if ($filters['scope'] === 'paid_only' && $invStatus !== 'PAID') {
                continue;
            }

            $b2bActive->push($inv);
            $b2bInvNums[] = $inv->invoice_number;

            $posCode = $inv->place_of_supply_state_code ?: ($inv->billing_state_code ?: $storeStateCode);
            $posName = $inv->place_of_supply_state_name ?: (IndianStates::getName($posCode) ?? 'Other');
            $posDisplay = "{$posCode}-{$posName}";
            $supplyType = $this->resolveSupplyTypeLabel($inv->supply_type, $posCode, $storeStateCode, (int) $inv->igst_paise);
            $customerGstin = strtoupper(trim((string) ($inv->customer_gstin ?? '')));

            $invCogsPaise = 0;
            $invCostTracked = 0;
            $invCostMissing = 0;
            $invRateTaxBuckets = [];

            foreach ($inv->items as $item) {
                $qty = max(1, (int) $item->quantity);
                [$unitCostPaise, $costSource] = $this->resolveB2bItemUnitCost($item, $wholesaleLookup);
                $lineCogs = $unitCostPaise !== null ? ($unitCostPaise * $qty) : 0;
                if ($unitCostPaise !== null) {
                    $invCostTracked += $qty;
                    $invCogsPaise += $lineCogs;
                } else {
                    $invCostMissing += $qty;
                    $missKey = 'b2b_item_' . $item->id;
                    $missingCostBuckets[$missKey] = [
                        'key' => $missKey,
                        'channel' => 'B2B (' . $inv->invoice_number . ')',
                        'invoice_number' => $inv->invoice_number,
                        'item_name' => $item->item_name,
                        'sku' => $item->variant?->sku ?: ('PROD-' . ($item->product_id ?? $item->id)),
                        'qty' => $qty,
                        'taxable_paise' => (int) ($item->taxable_amount_paise ?? 0),
                        'product_id' => $item->product_id,
                        'variant_id' => $item->product_variant_id,
                        'bulk_invoice_item_id' => $item->id,
                    ];
                }

                $gstPct = round(((int) ($item->gst_rate_bps ?? 0)) / 100, 2);
                $hsn = trim((string) ($item->hsn_code ?: '6204'));
                $itemTaxable = (int) ($item->taxable_amount_paise ?? 0);
                $itemCgst = (int) ($item->cgst_amount_paise ?? 0);
                $itemSgst = (int) ($item->sgst_amount_paise ?? 0);
                $itemIgst = (int) ($item->igst_amount_paise ?? 0);
                $itemTax = (int) ($item->total_tax_paise ?? ($itemCgst + $itemSgst + $itemIgst));
                $itemTotal = (int) ($item->line_total_paise ?? ($itemTaxable + $itemTax));

                $this->accumulateRateBucket($invRateTaxBuckets, $gstPct, $itemTaxable, $itemCgst, $itemSgst, $itemIgst, $itemTax, $itemTotal);
                $this->accumulateHsnBucket($hsnBuckets, $hsn, $item->item_name, $item->unit ?: 'PCS', $gstPct, $qty, $itemTotal, $itemTaxable, $itemIgst, $itemCgst, $itemSgst);
                $this->accumulateSkuBucket($skuBuckets, $item, $qty, $itemTaxable, $itemTax, $itemTotal, $lineCogs, $unitCostPaise !== null, true);

                $itemRegister[] = [
                    'channel' => 'Wholesale B2B',
                    'date' => $invDate->format('Y-m-d'),
                    'invoice_number' => $inv->invoice_number,
                    'order_number' => $inv->invoice_number,
                    'sku' => $item->variant?->sku ?: ('B2B-' . ($item->product_id ?? $item->id)),
                    'product_name' => $item->item_name,
                    'hsn_code' => $hsn,
                    'qty' => $qty,
                    'gst_rate_pct' => $gstPct,
                    'taxable_paise' => $itemTaxable,
                    'cgst_paise' => $itemCgst,
                    'sgst_paise' => $itemSgst,
                    'igst_paise' => $itemIgst,
                    'tax_paise' => $itemTax,
                    'total_paise' => $itemTotal,
                    'cogs_paise' => $lineCogs,
                    'cost_tracked' => $unitCostPaise !== null,
                    'cost_source' => $costSource,
                    'profit_paise' => $itemTaxable - $lineCogs,
                ];
            }

            if ($customerGstin !== '') {
                foreach ($invRateTaxBuckets as $rateStr => $bucket) {
                    $gstr1B2b[] = [
                        'gstin' => $customerGstin,
                        'receiver_name' => $inv->business_name ?: $inv->customer_name,
                        'invoice_number' => $inv->invoice_number,
                        'invoice_date' => $invDate->format('d-M-Y'),
                        'invoice_date_iso' => $invDate->format('Y-m-d'),
                        'invoice_value_paise' => (int) $inv->grand_total_paise,
                        'place_of_supply' => $posDisplay,
                        'pos_code' => $posCode,
                        'reverse_charge' => $inv->reverse_charge ? 'Y' : 'N',
                        'invoice_type' => 'Regular B2B',
                        'gst_rate_pct' => (float) $rateStr,
                        'taxable_paise' => $bucket['taxable_paise'],
                        'cgst_paise' => $bucket['cgst_paise'],
                        'sgst_paise' => $bucket['sgst_paise'],
                        'igst_paise' => $bucket['igst_paise'],
                        'tax_paise' => $bucket['tax_paise'],
                        'cess_paise' => 0,
                        'invoice_url' => route('admin.bulk-invoices.invoice', $inv),
                    ];
                }
            } else {
                $isB2cl = ($supplyType === 'INTER_STATE' && (int) $inv->grand_total_paise > 25000000);
                foreach ($invRateTaxBuckets as $rateStr => $bucket) {
                    if ($isB2cl) {
                        $gstr1B2cl[] = [
                            'invoice_number' => $inv->invoice_number,
                            'invoice_date' => $invDate->format('d-M-Y'),
                            'invoice_date_iso' => $invDate->format('Y-m-d'),
                            'invoice_value_paise' => (int) $inv->grand_total_paise,
                            'place_of_supply' => $posDisplay,
                            'pos_code' => $posCode,
                            'gst_rate_pct' => (float) $rateStr,
                            'taxable_paise' => $bucket['taxable_paise'],
                            'igst_paise' => $bucket['igst_paise'],
                            'cess_paise' => 0,
                            'channel' => 'Wholesale B2B',
                        ];
                    } else {
                        $this->accumulateB2csBucket(
                            $b2csBuckets,
                            $posCode,
                            $posName,
                            $supplyType,
                            (float) $rateStr,
                            $bucket['taxable_paise'],
                            $bucket['cgst_paise'],
                            $bucket['sgst_paise'],
                            $bucket['igst_paise'],
                            $bucket['tax_paise'],
                            $bucket['total_paise']
                        );
                    }
                }
            }

            $taxablePaise = (int) ($inv->subtotal_taxable_paise ?? 0);
            $profitPaise = $taxablePaise - $invCogsPaise;

            $row = [
                'channel' => 'Wholesale B2B',
                'channel_key' => 'b2b',
                'id' => $inv->id,
                'invoice_url' => route('admin.bulk-invoices.invoice', $inv),
                'detail_url' => route('admin.bulk-invoices.show', $inv),
                'date_iso' => $invDate->format('Y-m-d'),
                'date_display' => $invDate->format('d M Y'),
                'month_key' => $invDate->format('Y-m'),
                'month_label' => $invDate->format('M Y'),
                'order_number' => $inv->invoice_number,
                'invoice_number' => $inv->invoice_number,
                'status' => $invStatus,
                'payment_method' => $inv->payment_method ?: 'B2B_TERMS',
                'payment_status' => $invStatus,
                'customer_name' => trim(($inv->business_name ? $inv->business_name . ' (' . $inv->customer_name . ')' : $inv->customer_name)),
                'customer_gstin' => $customerGstin,
                'place_of_supply' => $posDisplay,
                'pos_code' => $posCode,
                'supply_type' => $supplyType,
                'subtotal_paise' => $taxablePaise + (int) ($inv->total_discount_paise ?? 0),
                'discount_paise' => (int) ($inv->total_discount_paise ?? 0),
                'shipping_collected_paise' => (int) ($inv->shipping_charges_paise ?? 0) + (int) ($inv->packaging_charges_paise ?? 0),
                'taxable_paise' => $taxablePaise,
                'cgst_paise' => (int) ($inv->cgst_paise ?? 0),
                'sgst_paise' => (int) ($inv->sgst_paise ?? 0),
                'igst_paise' => (int) ($inv->igst_paise ?? 0),
                'tax_paise' => (int) ($inv->total_tax_paise ?? 0),
                'total_paise' => (int) ($inv->grand_total_paise ?? 0),
                'cogs_paise' => $invCogsPaise,
                'courier_cost_paise' => 0,
                'profit_paise' => $profitPaise,
                'margin_pct' => $taxablePaise > 0 ? round(($profitPaise / $taxablePaise) * 100, 2) : 0.0,
                'cost_tracked_units' => $invCostTracked,
                'cost_missing_units' => $invCostMissing,
            ];
            $salesRegister[] = $row;
            $this->accumulateMonthlyBucket($monthlyBuckets, $row);
        }

        // Add processed refunds to CDNR/CDNUR audit list & monthly deductions
        foreach ($refunds as $refund) {
            $order = $refund->payment?->order;
            $refLocal = ($refund->processed_at ?? $refund->created_at ?? Carbon::now($tz))->copy()->setTimezone($tz);
            $cancelledDocs[] = [
                'doc_type' => 'Refund',
                'doc_number' => 'REF-' . $refund->id,
                'original_invoice' => $order ? ($order->invoice_number ?: ('INV-' . substr((string) $order->order_number, 3))) : '-',
                'order_number' => $order?->order_number ?? '-',
                'date_iso' => $refLocal->format('Y-m-d'),
                'customer_name' => $order?->customer_name ?? 'Customer',
                'place_of_supply' => $order ? (($order->place_of_supply_state_code ?? $storeStateCode) . '-' . (IndianStates::getName($order->place_of_supply_state_code ?? $storeStateCode) ?? 'Other')) : '-',
                'taxable_paise' => 0,
                'cgst_paise' => 0,
                'sgst_paise' => 0,
                'igst_paise' => 0,
                'total_paise' => (int) $refund->amount_paise,
                'reason' => $refund->reason ?: 'Payment Refund (' . ($refund->origin?->value ?? 'ADMIN') . ')',
            ];
        }

        // Sort registers cleanly
        usort($salesRegister, fn($a, $b) => strcmp($b['date_iso'] . $b['invoice_number'], $a['date_iso'] . $a['invoice_number']));
        usort($itemRegister, fn($a, $b) => strcmp($b['date'] . $b['invoice_number'], $a['date'] . $a['invoice_number']));
        $gstr1B2cs = array_values($b2csBuckets);
        usort($gstr1B2cs, fn($a, $b) => strcmp($a['place_of_supply'], $b['place_of_supply']) ?: ($a['gst_rate_pct'] <=> $b['gst_rate_pct']));
        $gstr1Hsn = array_values($hsnBuckets);
        usort($gstr1Hsn, fn($a, $b) => strcmp($a['hsn_code'], $b['hsn_code']) ?: ($a['gst_rate_pct'] <=> $b['gst_rate_pct']));
        $skuProfitability = array_values($skuBuckets);
        usort($skuProfitability, fn($a, $b) => $b['taxable_paise'] <=> $a['taxable_paise']);
        ksort($monthlyBuckets);

        $gstr1Docs = $this->buildGstr1DocumentSummary($retailInvNums, $retailCancelledCount, $b2bInvNums, $b2bCancelledCount);
        $gstr3b = $this->buildGstr3bSummary($salesRegister, $gstr1B2cs, $gstr1B2cl, $gstr1B2b);

        // Compute top-level KPIs & P&L figures
        $kpi = $this->computeKpis($salesRegister, $gstr1B2b, $gstr1B2cl, $gstr1B2cs, $refunds, $purchases, $cancelledCount, $pendingPaymentCount);

        return [
            'filters' => $filters,
            'kpi' => $kpi,
            'gstr1_b2b' => $gstr1B2b,
            'gstr1_b2cl' => $gstr1B2cl,
            'gstr1_b2cs' => $gstr1B2cs,
            'gstr1_hsn' => $gstr1Hsn,
            'gstr1_docs' => $gstr1Docs,
            'gstr1_cdn' => $cancelledDocs,
            'gstr3b' => $gstr3b,
            'sales_register' => $salesRegister,
            'item_register' => $itemRegister,
            'sku_profitability' => $skuProfitability,
            'monthly_breakdown' => array_values($monthlyBuckets),
            'purchases' => $this->formatPurchases($purchases),
            'missing_cost_entries' => array_values($missingCostBuckets),
        ];
    }

    /**
     * Build downloadable export payload (`csv`, `json`, `pdf`, or `zip`) for CS / Accounting.
     *
     * @param array<string, mixed> $report
     * @return array{filename: string, content_type: string, content: string}
     */
    public function buildExport(string $type, array $report): array
    {
        $from = $report['filters']['from'] ?: 'start';
        $to = $report['filters']['to'] ?: date('Y-m-d');
        $suffix = "{$from}_to_{$to}";

        return match ($type) {
            'gstr1-b2b' => [
                'filename' => "dhansree_gstr1_b2b_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableGstr1B2b($report)),
            ],
            'gstr1-b2cs' => [
                'filename' => "dhansree_gstr1_b2cs_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableGstr1B2cs($report)),
            ],
            'gstr1-b2cl' => [
                'filename' => "dhansree_gstr1_b2cl_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableGstr1B2cl($report)),
            ],
            'gstr1-hsn' => [
                'filename' => "dhansree_gstr1_hsn_summary_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableGstr1Hsn($report)),
            ],
            'gstr1-docs' => [
                'filename' => "dhansree_gstr1_documents_issued_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableGstr1Docs($report)),
            ],
            'gstr1-cdn' => [
                'filename' => "dhansree_gstr1_cancelled_refunds_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableCancelledRefunds($report)),
            ],
            'gstr3b' => [
                'filename' => "dhansree_gstr3b_summary_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableGstr3b($report)),
            ],
            'ca-gst-sales-register' => [
                'filename' => "dhansree_gst_sales_invoice_register_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableCaGstSalesRegister($report)),
            ],
            'sales-register' => [
                'filename' => "dhansree_sales_register_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableSalesRegister($report)),
            ],
            'item-sales-register' => [
                'filename' => "dhansree_item_sales_register_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableItemRegister($report)),
            ],
            'pnl-summary' => [
                'filename' => "dhansree_profit_and_loss_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tablePnlSummary($report)),
            ],
            'sku-profitability' => [
                'filename' => "dhansree_sku_profitability_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableSkuProfitability($report)),
            ],
            'wholesale-purchases' => [
                'filename' => "dhansree_wholesale_purchases_input_gst_{$suffix}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
                'content' => $this->csvFromRows(...$this->tableWholesalePurchases($report)),
            ],
            'gstr1-json' => [
                'filename' => "dhansree_gstr1_{$suffix}.json",
                'content_type' => 'application/json; charset=UTF-8',
                'content' => json_encode($this->buildGstr1JsonPayload($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
            ],
            'complete-report-pdf' => [
                'filename' => "Dhansree_Complete_GST_and_PnL_Report_{$suffix}.pdf",
                'content_type' => 'application/pdf',
                'content' => $this->renderPdf($report, 'complete', 'landscape'),
            ],
            'gstr1-gst-pdf' => [
                'filename' => "Dhansree_GSTR1_and_GSTR3B_CS_Report_{$suffix}.pdf",
                'content_type' => 'application/pdf',
                'content' => $this->renderPdf($report, 'gst', 'portrait'),
            ],
            'pnl-pdf' => [
                'filename' => "Dhansree_Profit_and_Loss_Report_{$suffix}.pdf",
                'content_type' => 'application/pdf',
                'content' => $this->renderPdf($report, 'pnl', 'portrait'),
            ],
            'sales-register-pdf' => [
                'filename' => "Dhansree_Sales_Register_{$suffix}.pdf",
                'content_type' => 'application/pdf',
                'content' => $this->renderPdf($report, 'sales_register', 'landscape'),
            ],
            'ca-gst-pack-zip' => $this->buildCaGstFilingZip($report, $suffix),
            'gstr1-pack-zip' => $this->buildCsZipBundle($report, $suffix),
            default => throw new RuntimeException("Unsupported export report type: {$type}"),
        };
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function resolveFilters(array $input, string $tz): array
    {
        $period = (string) ($input['period'] ?? 'this_month');
        if (!in_array($period, self::VALID_PERIODS, true)) {
            $period = 'this_month';
        }

        $channel = (string) ($input['channel'] ?? 'all');
        if (!in_array($channel, self::VALID_CHANNELS, true)) {
            $channel = 'all';
        }

        $scope = (string) ($input['scope'] ?? 'confirmed');
        if (!in_array($scope, self::VALID_SCOPES, true)) {
            $scope = 'confirmed';
        }

        $now = Carbon::now($tz);
        $from = null;
        $to = null;

        if (!empty($input['from']) || !empty($input['to'])) {
            $period = 'custom';
            $from = !empty($input['from']) ? Carbon::parse((string) $input['from'], $tz)->startOfDay() : $now->copy()->startOfMonth();
            $to = !empty($input['to']) ? Carbon::parse((string) $input['to'], $tz)->endOfDay() : $now->copy()->endOfDay();
        } else {
            [$from, $to] = match ($period) {
                'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
                'this_quarter' => [$now->copy()->firstOfQuarter()->startOfDay(), $now->copy()->endOfDay()],
                'last_quarter' => [$now->copy()->subQuarterNoOverflow()->firstOfQuarter()->startOfDay(), $now->copy()->subQuarterNoOverflow()->lastOfQuarter()->endOfDay()],
                'fy_current' => $this->indianFinancialYearBounds($now, 0),
                'fy_previous' => $this->indianFinancialYearBounds($now, -1),
                'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
                'all' => [null, null],
                default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            };
        }

        return [
            'period' => $period,
            'channel' => $channel,
            'scope' => $scope,
            'tz' => $tz,
            'from' => $from ? $from->format('Y-m-d') : '',
            'to' => $to ? $to->format('Y-m-d') : '',
            'from_utc' => $from ? $from->copy()->setTimezone('UTC') : null,
            'to_utc' => $to ? $to->copy()->setTimezone('UTC') : null,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function indianFinancialYearBounds(Carbon $now, int $offsetYears): array
    {
        $fyStartYear = $now->month >= 4 ? $now->year : ($now->year - 1);
        $fyStartYear += $offsetYears;

        $start = Carbon::create($fyStartYear, 4, 1, 0, 0, 0, $now->timezoneName)->startOfDay();
        $end = $start->copy()->addYear()->subDay()->endOfDay();

        return [$start, $end];
    }

    /**
     * @return Collection<int, Order>
     */
    private function queryRetailOrders(array $filters): Collection
    {
        if ($filters['channel'] === 'b2b') {
            return collect();
        }

        $q = Order::with(['items.variant', 'items.product.variants', 'shippingAddress', 'shipments', 'payments'])
            ->orderByDesc('placed_at');

        if ($filters['from_utc'] && $filters['to_utc']) {
            $q->whereBetween('placed_at', [$filters['from_utc'], $filters['to_utc']]);
        }

        return $q->get();
    }

    /**
     * @return Collection<int, BulkInvoice>
     */
    private function queryB2bInvoices(array $filters): Collection
    {
        if ($filters['channel'] === 'retail') {
            return collect();
        }

        $q = BulkInvoice::with(['items.variant', 'items.product.variants'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id');

        if ($filters['from'] && $filters['to']) {
            $q->whereDate('invoice_date', '>=', $filters['from'])
              ->whereDate('invoice_date', '<=', $filters['to']);
        }

        return $q->get();
    }

    /**
     * @return Collection<int, PaymentRefund>
     */
    private function queryRefunds(array $filters): Collection
    {
        $q = PaymentRefund::with(['payment.order'])
            ->whereIn('status', [RefundStatus::PROCESSED->value, 'COMPLETED', 'SUCCEEDED']);

        if ($filters['from_utc'] && $filters['to_utc']) {
            $q->where(function ($sub) use ($filters) {
                $sub->whereBetween('processed_at', [$filters['from_utc'], $filters['to_utc']])
                    ->orWhere(function ($s2) use ($filters) {
                        $s2->whereNull('processed_at')
                           ->whereBetween('created_at', [$filters['from_utc'], $filters['to_utc']]);
                    });
            });
        }

        return $q->orderByDesc('id')->get();
    }

    /**
     * @return Collection<int, WholesalePurchase>
     */
    private function queryPurchases(array $filters): Collection
    {
        $q = WholesalePurchase::query()->orderByDesc('purchase_date')->orderByDesc('id');

        if ($filters['from'] && $filters['to']) {
            $q->whereDate('purchase_date', '>=', $filters['from'])
              ->whereDate('purchase_date', '<=', $filters['to']);
        }

        return $q->get();
    }

    private function matchesRetailScope(Order $order, string $scope): bool
    {
        $statusVal = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;
        $payStatusVal = $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status;

        if ($scope === 'paid_only') {
            return $payStatusVal === PaymentStatus::PAID->value;
        }
        if ($scope === 'delivered_only') {
            return $statusVal === OrderStatus::DELIVERED->value;
        }

        return true;
    }

    /**
     * Build multi-key cost_paise maps (SKU, base SKU, 6-10 digit design serial, and normalized product name)
     * from WholesalePurchase records.
     *
     * @return array{sku: array<string, int>, serial: array<string, int>, name: array<string, int>}
     */
    private function buildWholesaleCostLookup(): array
    {
        $skuMap = [];
        $serialMap = [];
        $nameMap = [];

        $rows = WholesalePurchase::orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get(['sku', 'product_name', 'cost', 'cost_price']);

        foreach ($rows as $r) {
            $rawCost = (float) ($r->cost ?: $r->cost_price ?: 0);
            if ($rawCost <= 0) {
                continue;
            }
            $costPaise = (int) round($rawCost * 100);

            if (!empty($r->sku)) {
                $skuUpper = strtoupper(trim((string) $r->sku));
                $skuMap[$skuUpper] ??= $costPaise;

                $base = preg_replace('/-(XXS|XS|S|M|L|XL|XXL|2XL|3XL|4XL|FREE)$/i', '', $skuUpper);
                if ($base && $base !== $skuUpper) {
                    $skuMap[$base] ??= $costPaise;
                }

                if (preg_match('/(\d{6,10})/', $skuUpper, $m)) {
                    $serialMap[$m[1]] ??= $costPaise;
                }
            }

            if (!empty($r->product_name)) {
                $normName = $this->normalizeCostLookupName((string) $r->product_name);
                if ($normName !== '') {
                    $nameMap[$normName] ??= $costPaise;
                }
            }
        }

        return ['sku' => $skuMap, 'serial' => $serialMap, 'name' => $nameMap];
    }

    /**
     * @param array{sku: array<string, int>, serial: array<string, int>, name: array<string, int>} $wholesaleLookup
     * @return array{0: ?int, 1: string}
     */
    private function resolveItemUnitCost(object $item, array $wholesaleLookup): array
    {
        if ($item->variant && $item->variant->cost_paise !== null && $item->variant->cost_paise > 0) {
            return [(int) $item->variant->cost_paise, 'variant'];
        }

        $matched = $this->matchWholesaleCost($item->sku ?? null, $item->product_name ?? ($item->product?->name ?? null), $wholesaleLookup);
        if ($matched !== null) {
            return [$matched[0], $matched[1]];
        }

        if ($item->product && $item->product->relationLoaded('variants')) {
            foreach ($item->product->variants as $v) {
                if (($v->cost_paise ?? 0) > 0) {
                    return [(int) $v->cost_paise, 'product_variant'];
                }
            }
        }

        return [null, 'missing'];
    }

    /**
     * @param array{sku: array<string, int>, serial: array<string, int>, name: array<string, int>} $wholesaleLookup
     * @return array{0: ?int, 1: string}
     */
    private function resolveB2bItemUnitCost(object $item, array $wholesaleLookup): array
    {
        if (($item->cost_price_paise ?? 0) > 0) {
            return [(int) $item->cost_price_paise, 'b2b_invoice'];
        }

        if ($item->variant && $item->variant->cost_paise !== null && $item->variant->cost_paise > 0) {
            return [(int) $item->variant->cost_paise, 'variant'];
        }

        // Check sibling variants on the linked catalog Product (bulk invoice items often link product_id without product_variant_id)
        if ($item->product && $item->product->relationLoaded('variants')) {
            foreach ($item->product->variants as $v) {
                if (($v->cost_paise ?? 0) > 0) {
                    return [(int) $v->cost_paise, 'product_variant'];
                }
                $matchedVar = $this->matchWholesaleCost($v->sku ?? null, null, $wholesaleLookup);
                if ($matchedVar !== null) {
                    return [$matchedVar[0], 'wholesale_product'];
                }
            }
        }

        $matched = $this->matchWholesaleCost(
            $item->variant?->sku ?? null,
            $item->item_name ?? ($item->product?->name ?? null),
            $wholesaleLookup
        );
        if ($matched !== null) {
            return [$matched[0], $matched[1]];
        }

        return [null, 'missing'];
    }

    /**
     * @param array{sku: array<string, int>, serial: array<string, int>, name: array<string, int>} $lookup
     * @return ?array{0: int, 1: string}
     */
    private function matchWholesaleCost(?string $sku, ?string $name, array $lookup): ?array
    {
        $skuUpper = strtoupper(trim((string) $sku));
        if ($skuUpper !== '') {
            if (isset($lookup['sku'][$skuUpper])) {
                return [$lookup['sku'][$skuUpper], 'wholesale'];
            }
            $base = preg_replace('/-(XXS|XS|S|M|L|XL|XXL|2XL|3XL|4XL|FREE)$/i', '', $skuUpper);
            if ($base && isset($lookup['sku'][$base])) {
                return [$lookup['sku'][$base], 'wholesale_base'];
            }
            if (preg_match('/(\d{6,10})/', $skuUpper, $m) && isset($lookup['serial'][$m[1]])) {
                return [$lookup['serial'][$m[1]], 'wholesale_serial'];
            }
        }

        $normName = $this->normalizeCostLookupName((string) $name);
        if ($normName !== '' && isset($lookup['name'][$normName])) {
            return [$lookup['name'][$normName], 'wholesale_name'];
        }

        return null;
    }

    private function normalizeCostLookupName(string $name): string
    {
        $clean = strtolower(trim($name));
        $clean = preg_replace('/\([^)]*\)/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $clean) ?? $clean;
        return trim($clean);
    }

    private function resolveRetailCourierCost(Order $order): int
    {
        $shipmentsCost = (int) $order->shipments
            ->filter(fn($s) => ($s->status?->value ?? (string) $s->status) !== 'CANCELLED')
            ->sum('shipping_cost_paise');

        if ($shipmentsCost > 0) {
            return $shipmentsCost;
        }

        return (int) ($order->shipping_quoted_cost_paise ?? 0);
    }

    private function resolveSupplyTypeLabel(?string $raw, string $posCode, string $storeStateCode, int $igstPaise): string
    {
        if ($raw === 'INTER_STATE' || $igstPaise > 0) {
            return 'INTER_STATE';
        }
        if ($raw === 'INTRA_STATE') {
            return 'INTRA_STATE';
        }
        return $posCode !== $storeStateCode ? 'INTER_STATE' : 'INTRA_STATE';
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function splitTaxBySupply(int $taxPaise, string $supplyType): array
    {
        if ($taxPaise <= 0) {
            return [0, 0, 0];
        }
        if ($supplyType === 'INTER_STATE') {
            return [0, 0, $taxPaise];
        }
        $cgst = intdiv($taxPaise, 2);
        return [$cgst, $taxPaise - $cgst, 0];
    }

    private function accumulateRateBucket(
        array &$buckets,
        float $ratePct,
        int $taxable,
        int $cgst,
        int $sgst,
        int $igst,
        int $tax,
        int $total
    ): void {
        $key = number_format($ratePct, 2, '.', '');
        if (!isset($buckets[$key])) {
            $buckets[$key] = [
                'taxable_paise' => 0,
                'cgst_paise' => 0,
                'sgst_paise' => 0,
                'igst_paise' => 0,
                'tax_paise' => 0,
                'total_paise' => 0,
            ];
        }
        $buckets[$key]['taxable_paise'] += $taxable;
        $buckets[$key]['cgst_paise'] += $cgst;
        $buckets[$key]['sgst_paise'] += $sgst;
        $buckets[$key]['igst_paise'] += $igst;
        $buckets[$key]['tax_paise'] += $tax;
        $buckets[$key]['total_paise'] += $total;
    }

    private function accumulateB2csBucket(
        array &$buckets,
        string $posCode,
        string $posName,
        string $supplyType,
        float $ratePct,
        int $taxable,
        int $cgst,
        int $sgst,
        int $igst,
        int $tax,
        int $total
    ): void {
        $rateKey = number_format($ratePct, 2, '.', '');
        $key = "{$posCode}|{$supplyType}|{$rateKey}";
        if (!isset($buckets[$key])) {
            $buckets[$key] = [
                'type' => 'OE',
                'pos_code' => $posCode,
                'place_of_supply' => "{$posCode}-{$posName}",
                'supply_type' => $supplyType === 'INTER_STATE' ? 'Inter-State' : 'Intra-State',
                'gst_rate_pct' => $ratePct,
                'taxable_paise' => 0,
                'cgst_paise' => 0,
                'sgst_paise' => 0,
                'igst_paise' => 0,
                'tax_paise' => 0,
                'total_paise' => 0,
                'cess_paise' => 0,
            ];
        }
        $buckets[$key]['taxable_paise'] += $taxable;
        $buckets[$key]['cgst_paise'] += $cgst;
        $buckets[$key]['sgst_paise'] += $sgst;
        $buckets[$key]['igst_paise'] += $igst;
        $buckets[$key]['tax_paise'] += $tax;
        $buckets[$key]['total_paise'] += $total;
    }

    private function accumulateHsnBucket(
        array &$buckets,
        string $hsn,
        string $desc,
        string $uqc,
        float $ratePct,
        int $qty,
        int $total,
        int $taxable,
        int $igst,
        int $cgst,
        int $sgst
    ): void {
        $rateKey = number_format($ratePct, 2, '.', '');
        $key = "{$hsn}|{$rateKey}";
        if (!isset($buckets[$key])) {
            $buckets[$key] = [
                'hsn_code' => $hsn,
                'description' => mb_substr($desc, 0, 50),
                'uqc' => $uqc,
                'gst_rate_pct' => $ratePct,
                'total_qty' => 0,
                'total_value_paise' => 0,
                'taxable_paise' => 0,
                'igst_paise' => 0,
                'cgst_paise' => 0,
                'sgst_paise' => 0,
                'cess_paise' => 0,
            ];
        }
        $buckets[$key]['total_qty'] += $qty;
        $buckets[$key]['total_value_paise'] += $total;
        $buckets[$key]['taxable_paise'] += $taxable;
        $buckets[$key]['igst_paise'] += $igst;
        $buckets[$key]['cgst_paise'] += $cgst;
        $buckets[$key]['sgst_paise'] += $sgst;
    }

    private function accumulateSkuBucket(
        array &$buckets,
        object $item,
        int $qty,
        int $taxable,
        int $tax,
        int $total,
        int $cogs,
        bool $costTracked,
        bool $isB2b = false
    ): void {
        $sku = $isB2b
            ? ($item->variant?->sku ?: ('B2B-' . ($item->product_id ?? $item->id)))
            : ($item->sku ?: ('ITEM-' . $item->id));

        if (!isset($buckets[$sku])) {
            $buckets[$sku] = [
                'sku' => $sku,
                'name' => $isB2b ? $item->item_name : $item->product_name,
                'hsn_code' => $item->hsn_code ?: '6204',
                'qty' => 0,
                'taxable_paise' => 0,
                'tax_paise' => 0,
                'total_paise' => 0,
                'cogs_paise' => 0,
                'profit_paise' => 0,
                'margin_pct' => 0.0,
                'cost_tracked_qty' => 0,
            ];
        }
        $buckets[$sku]['qty'] += $qty;
        $buckets[$sku]['taxable_paise'] += $taxable;
        $buckets[$sku]['tax_paise'] += $tax;
        $buckets[$sku]['total_paise'] += $total;
        $buckets[$sku]['cogs_paise'] += $cogs;
        if ($costTracked) {
            $buckets[$sku]['cost_tracked_qty'] += $qty;
        }
        $profit = $buckets[$sku]['taxable_paise'] - $buckets[$sku]['cogs_paise'];
        $buckets[$sku]['profit_paise'] = $profit;
        $buckets[$sku]['margin_pct'] = $buckets[$sku]['taxable_paise'] > 0
            ? round(($profit / $buckets[$sku]['taxable_paise']) * 100, 2)
            : 0.0;
    }

    private function accumulateMonthlyBucket(array &$buckets, array $row): void
    {
        $key = $row['month_key'];
        if (!isset($buckets[$key])) {
            $buckets[$key] = [
                'month_key' => $key,
                'month_label' => $row['month_label'],
                'orders_count' => 0,
                'taxable_paise' => 0,
                'cgst_paise' => 0,
                'sgst_paise' => 0,
                'igst_paise' => 0,
                'tax_paise' => 0,
                'total_paise' => 0,
                'cogs_paise' => 0,
                'courier_cost_paise' => 0,
                'profit_paise' => 0,
                'margin_pct' => 0.0,
            ];
        }
        $buckets[$key]['orders_count']++;
        $buckets[$key]['taxable_paise'] += $row['taxable_paise'];
        $buckets[$key]['cgst_paise'] += $row['cgst_paise'];
        $buckets[$key]['sgst_paise'] += $row['sgst_paise'];
        $buckets[$key]['igst_paise'] += $row['igst_paise'];
        $buckets[$key]['tax_paise'] += $row['tax_paise'];
        $buckets[$key]['total_paise'] += $row['total_paise'];
        $buckets[$key]['cogs_paise'] += $row['cogs_paise'];
        $buckets[$key]['courier_cost_paise'] += $row['courier_cost_paise'];
        $buckets[$key]['profit_paise'] = $buckets[$key]['taxable_paise']
            - $buckets[$key]['cogs_paise']
            - $buckets[$key]['courier_cost_paise'];
        $buckets[$key]['margin_pct'] = $buckets[$key]['taxable_paise'] > 0
            ? round(($buckets[$key]['profit_paise'] / $buckets[$key]['taxable_paise']) * 100, 2)
            : 0.0;
    }

    /**
     * @param array<int, string> $retailInvNums
     * @param array<int, string> $b2bInvNums
     * @return array<int, array<string, mixed>>
     */
    private function buildGstr1DocumentSummary(
        array $retailInvNums,
        int $retailCancelled,
        array $b2bInvNums,
        int $b2bCancelled
    ): array {
        $docs = [];
        if (!empty($retailInvNums)) {
            sort($retailInvNums);
            $docs[] = [
                'nature' => 'Invoices for outward supply (Website Retail)',
                'sr_from' => $retailInvNums[0],
                'sr_to' => $retailInvNums[count($retailInvNums) - 1],
                'total_number' => count($retailInvNums),
                'cancelled' => $retailCancelled,
                'net_issued' => max(0, count($retailInvNums) - $retailCancelled),
            ];
        }
        if (!empty($b2bInvNums)) {
            sort($b2bInvNums);
            $docs[] = [
                'nature' => 'Invoices for outward supply (Wholesale / B2B)',
                'sr_from' => $b2bInvNums[0],
                'sr_to' => $b2bInvNums[count($b2bInvNums) - 1],
                'total_number' => count($b2bInvNums),
                'cancelled' => $b2bCancelled,
                'net_issued' => max(0, count($b2bInvNums) - $b2bCancelled),
            ];
        }
        return $docs;
    }

    /**
     * Build GSTR-3B Table 3.1(a) and Table 3.2 (Inter-state Unregistered) summary.
     *
     * @return array<string, mixed>
     */
    private function buildGstr3bSummary(array $salesRegister, array $b2cs, array $b2cl, array $b2b): array
    {
        $outwardTaxable = 0;
        $outwardIgst = 0;
        $outwardCgst = 0;
        $outwardSgst = 0;
        foreach ($salesRegister as $r) {
            $outwardTaxable += $r['taxable_paise'];
            $outwardIgst += $r['igst_paise'];
            $outwardCgst += $r['cgst_paise'];
            $outwardSgst += $r['sgst_paise'];
        }

        // Table 3.2: Inter-state supplies made to unregistered persons (B2CS Inter-state + B2CL)
        $unregInterstateByPos = [];
        foreach ($b2cs as $row) {
            if ($row['supply_type'] !== 'Inter-State') {
                continue;
            }
            $pos = $row['place_of_supply'];
            $unregInterstateByPos[$pos] ??= ['place_of_supply' => $pos, 'taxable_paise' => 0, 'igst_paise' => 0];
            $unregInterstateByPos[$pos]['taxable_paise'] += $row['taxable_paise'];
            $unregInterstateByPos[$pos]['igst_paise'] += $row['igst_paise'];
        }
        foreach ($b2cl as $row) {
            $pos = $row['place_of_supply'];
            $unregInterstateByPos[$pos] ??= ['place_of_supply' => $pos, 'taxable_paise' => 0, 'igst_paise' => 0];
            $unregInterstateByPos[$pos]['taxable_paise'] += $row['taxable_paise'];
            $unregInterstateByPos[$pos]['igst_paise'] += $row['igst_paise'];
        }
        ksort($unregInterstateByPos);

        return [
            'table_3_1_a' => [
                'description' => 'Outward taxable supplies (other than zero rated, nil rated and exempted)',
                'taxable_paise' => $outwardTaxable,
                'igst_paise' => $outwardIgst,
                'cgst_paise' => $outwardCgst,
                'sgst_paise' => $outwardSgst,
                'cess_paise' => 0,
            ],
            'table_3_2_unregistered' => array_values($unregInterstateByPos),
            'b2b_count' => count($b2b),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function computeKpis(
        array $salesRegister,
        array $b2b,
        array $b2cl,
        array $b2cs,
        Collection $refunds,
        Collection $purchases,
        int $cancelledCount,
        int $pendingPaymentCount
    ): array {
        $retailCount = 0;
        $b2bCount = 0;
        $subtotalPaise = 0;
        $discountPaise = 0;
        $shippingCollectedPaise = 0;
        $taxablePaise = 0;
        $cgstPaise = 0;
        $sgstPaise = 0;
        $igstPaise = 0;
        $totalOutputGstPaise = 0;
        $totalCollectiblePaise = 0;
        $cogsPaise = 0;
        $courierCostPaise = 0;
        $costTrackedUnits = 0;
        $costMissingUnits = 0;

        foreach ($salesRegister as $r) {
            if ($r['channel_key'] === 'retail') {
                $retailCount++;
            } else {
                $b2bCount++;
            }
            $subtotalPaise += $r['subtotal_paise'];
            $discountPaise += $r['discount_paise'];
            $shippingCollectedPaise += $r['shipping_collected_paise'];
            $taxablePaise += $r['taxable_paise'];
            $cgstPaise += $r['cgst_paise'];
            $sgstPaise += $r['sgst_paise'];
            $igstPaise += $r['igst_paise'];
            $totalOutputGstPaise += $r['tax_paise'];
            $totalCollectiblePaise += $r['total_paise'];
            $cogsPaise += $r['cogs_paise'];
            $courierCostPaise += $r['courier_cost_paise'];
            $costTrackedUnits += $r['cost_tracked_units'];
            $costMissingUnits += $r['cost_missing_units'];
        }

        $b2bTaxablePaise = array_sum(array_column($b2b, 'taxable_paise'));
        $b2bTaxPaise = array_sum(array_column($b2b, 'tax_paise'));
        $b2csTaxablePaise = array_sum(array_column($b2cs, 'taxable_paise'));
        $b2csTaxPaise = array_sum(array_column($b2cs, 'tax_paise'));
        $b2clTaxablePaise = array_sum(array_column($b2cl, 'taxable_paise'));
        $b2clTaxPaise = array_sum(array_column($b2cl, 'igst_paise'));

        $refundsPaise = (int) $refunds->sum('amount_paise');
        $grossProfitPaise = $taxablePaise - $cogsPaise;
        $netProfitPaise = $grossProfitPaise - $courierCostPaise - $refundsPaise;

        $purchaseCostPaise = (int) round(((float) $purchases->sum('cost') + (float) $purchases->sum('cost_price')) * 100);
        $purchaseInputGstPaise = (int) round(((float) $purchases->sum('gst_amount')) * 100);
        $purchaseTotalPaise = (int) round(((float) $purchases->sum('total_cost')) * 100);

        return [
            'total_invoices_count' => count($salesRegister),
            'retail_count' => $retailCount,
            'b2b_count' => $b2bCount,
            'cancelled_count' => $cancelledCount,
            'pending_payment_count' => $pendingPaymentCount,
            'subtotal_paise' => $subtotalPaise,
            'discount_paise' => $discountPaise,
            'shipping_collected_paise' => $shippingCollectedPaise,
            'taxable_paise' => $taxablePaise,
            'cgst_paise' => $cgstPaise,
            'sgst_paise' => $sgstPaise,
            'igst_paise' => $igstPaise,
            'total_output_gst_paise' => $totalOutputGstPaise,
            'total_collectible_paise' => $totalCollectiblePaise,
            'b2b_taxable_paise' => $b2bTaxablePaise,
            'b2b_tax_paise' => $b2bTaxPaise,
            'b2cs_taxable_paise' => $b2csTaxablePaise,
            'b2cs_tax_paise' => $b2csTaxPaise,
            'b2cl_taxable_paise' => $b2clTaxablePaise,
            'b2cl_tax_paise' => $b2clTaxPaise,
            'cogs_paise' => $cogsPaise,
            'courier_cost_paise' => $courierCostPaise,
            'refunds_paise' => $refundsPaise,
            'gross_profit_paise' => $grossProfitPaise,
            'net_profit_paise' => $netProfitPaise,
            'gross_margin_pct' => $taxablePaise > 0 ? round(($grossProfitPaise / $taxablePaise) * 100, 2) : 0.0,
            'net_margin_pct' => $taxablePaise > 0 ? round(($netProfitPaise / $taxablePaise) * 100, 2) : 0.0,
            'cost_tracked_units' => $costTrackedUnits,
            'cost_missing_units' => $costMissingUnits,
            'total_sold_units' => $costTrackedUnits + $costMissingUnits,
            'purchase_count' => $purchases->count(),
            'purchase_cost_paise' => $purchaseCostPaise,
            'purchase_input_gst_paise' => $purchaseInputGstPaise,
            'purchase_total_paise' => $purchaseTotalPaise,
            'net_gst_payable_paise' => max(0, $totalOutputGstPaise - $purchaseInputGstPaise),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCancelledRetailDoc(Order $order, string $invNumber, Carbon $placedLocal, string $storeStateCode): array
    {
        $posCode = $order->place_of_supply_state_code ?: $storeStateCode;
        return [
            'doc_type' => 'Cancelled Order',
            'doc_number' => $order->order_number,
            'original_invoice' => $invNumber,
            'order_number' => $order->order_number,
            'date_iso' => $placedLocal->format('Y-m-d'),
            'customer_name' => $order->customer_name ?: 'Customer',
            'place_of_supply' => $posCode . '-' . (IndianStates::getName($posCode) ?? 'Other'),
            'taxable_paise' => (int) ($order->taxable_paise ?? 0),
            'cgst_paise' => (int) ($order->cgst_paise ?? 0),
            'sgst_paise' => (int) ($order->sgst_paise ?? 0),
            'igst_paise' => (int) ($order->igst_paise ?? 0),
            'total_paise' => (int) ($order->total_paise ?? 0),
            'reason' => 'Order Cancelled (Excluded from GSTR-1 Outward Supplies)',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCancelledB2bDoc(BulkInvoice $inv, Carbon $invDate): array
    {
        $posCode = $inv->place_of_supply_state_code ?: '08';
        return [
            'doc_type' => 'Cancelled B2B Invoice',
            'doc_number' => $inv->invoice_number,
            'original_invoice' => $inv->invoice_number,
            'order_number' => $inv->invoice_number,
            'date_iso' => $invDate->format('Y-m-d'),
            'customer_name' => $inv->business_name ?: $inv->customer_name,
            'place_of_supply' => $posCode . '-' . ($inv->place_of_supply_state_name ?: (IndianStates::getName($posCode) ?? 'Other')),
            'taxable_paise' => (int) ($inv->subtotal_taxable_paise ?? 0),
            'cgst_paise' => (int) ($inv->cgst_paise ?? 0),
            'sgst_paise' => (int) ($inv->sgst_paise ?? 0),
            'igst_paise' => (int) ($inv->igst_paise ?? 0),
            'total_paise' => (int) ($inv->grand_total_paise ?? 0),
            'reason' => 'B2B Invoice Cancelled',
        ];
    }

    /**
     * @param Collection<int, WholesalePurchase> $purchases
     * @return array<int, array<string, mixed>>
     */
    private function formatPurchases(Collection $purchases): array
    {
        return $purchases->map(function (WholesalePurchase $p) {
            $cost = (float) ($p->cost ?: $p->cost_price ?: 0);
            $gstPct = (float) ($p->gst_percent ?? 0);
            $gstAmt = (float) ($p->gst_amount ?? 0);
            $tot = (float) ($p->total_cost ?: ($cost + $gstAmt));
            $qty = max(1, (int) ($p->stock_qty ?: 1));

            return [
                'date' => $p->purchase_date?->format('Y-m-d') ?? '',
                'sku' => $p->sku ?: '-',
                'product_name' => $p->product_name ?: '-',
                'supplier' => $p->supplier ?: ($p->brand_code ?: '-'),
                'qty' => $qty,
                'cost_rupees' => round($cost, 2),
                'gst_percent' => round($gstPct, 2),
                'gst_amount_rupees' => round($gstAmt, 2),
                'total_cost_rupees' => round($tot, 2),
            ];
        })->values()->all();
    }

    /**
     * Build GST Offline Tool / ClearTax compatible GSTR-1 JSON payload.
     *
     * @return array<string, mixed>
     */
    private function buildGstr1JsonPayload(array $report): array
    {
        $from = $report['filters']['from'] ?: date('Y-m-01');
        $fp = Carbon::parse($from)->format('mY');

        $b2bGrouped = [];
        foreach ($report['gstr1_b2b'] as $row) {
            $ctin = $row['gstin'];
            $inum = $row['invoice_number'];
            $b2bGrouped[$ctin][$inum] ??= [
                'inum' => $inum,
                'idt' => Carbon::parse($row['invoice_date_iso'])->format('d-m-Y'),
                'val' => round($row['invoice_value_paise'] / 100, 2),
                'pos' => $row['pos_code'],
                'rchrg' => $row['reverse_charge'],
                'inv_typ' => 'R',
                'itms' => [],
            ];
            $b2bGrouped[$ctin][$inum]['itms'][] = [
                'num' => count($b2bGrouped[$ctin][$inum]['itms']) + 1,
                'itm_det' => [
                    'rt' => $row['gst_rate_pct'],
                    'txval' => round($row['taxable_paise'] / 100, 2),
                    'iamt' => round($row['igst_paise'] / 100, 2),
                    'camt' => round($row['cgst_paise'] / 100, 2),
                    'samt' => round($row['sgst_paise'] / 100, 2),
                    'csamt' => 0,
                ],
            ];
        }

        $b2bOut = [];
        foreach ($b2bGrouped as $ctin => $invs) {
            $b2bOut[] = ['ctin' => $ctin, 'inv' => array_values($invs)];
        }

        $b2csOut = array_map(fn($r) => [
            'sply_ty' => $r['supply_type'] === 'Inter-State' ? 'INTER' : 'INTRA',
            'rt' => $r['gst_rate_pct'],
            'typ' => 'OE',
            'pos' => $r['pos_code'],
            'txval' => round($r['taxable_paise'] / 100, 2),
            'iamt' => round($r['igst_paise'] / 100, 2),
            'camt' => round($r['cgst_paise'] / 100, 2),
            'samt' => round($r['sgst_paise'] / 100, 2),
            'csamt' => 0,
        ], $report['gstr1_b2cs']);

        $hsnOut = array_map(fn($r, $idx) => [
            'num' => $idx + 1,
            'hsn_sc' => $r['hsn_code'],
            'desc' => $r['description'],
            'uqc' => $r['uqc'],
            'qty' => $r['total_qty'],
            'rt' => $r['gst_rate_pct'],
            'txval' => round($r['taxable_paise'] / 100, 2),
            'iamt' => round($r['igst_paise'] / 100, 2),
            'camt' => round($r['cgst_paise'] / 100, 2),
            'samt' => round($r['sgst_paise'] / 100, 2),
            'csamt' => 0,
        ], $report['gstr1_hsn'], array_keys($report['gstr1_hsn']));

        return [
            'gstin' => $report['filters']['store_gstin'],
            'fp' => $fp,
            'gt' => round($report['kpi']['total_collectible_paise'] / 100, 2),
            'cur_gt' => round($report['kpi']['total_collectible_paise'] / 100, 2),
            'b2b' => $b2bOut,
            'b2cs' => $b2csOut,
            'hsn' => ['data' => $hsnOut],
        ];
    }

    /**
     * Strictly GST Return Filing Pack for CA/CS (GSTR-1, GSTR-3B, HSN, GST Invoice Register & PDF — excludes internal COGS/P&L).
     *
     * @return array{filename: string, content_type: string, content: string}
     */
    private function buildCaGstFilingZip(array $report, string $suffix): array
    {
        $files = [
            "01_GSTR1_and_GSTR3B_Summary_{$suffix}.pdf" => $this->renderPdf($report, 'gst', 'portrait'),
            "02_GSTR1_B2B_Invoices_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1B2b($report)),
            "03_GSTR1_B2CS_Summary_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1B2cs($report)),
            "04_GSTR1_B2CL_Large_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1B2cl($report)),
            "05_GSTR1_HSN_Summary_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1Hsn($report)),
            "06_GSTR1_Documents_Issued_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1Docs($report)),
            "07_GSTR1_Cancelled_Refunds_{$suffix}.csv" => $this->csvFromRows(...$this->tableCancelledRefunds($report)),
            "08_GSTR3B_Summary_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr3b($report)),
            "09_GST_Sales_Invoice_Register_{$suffix}.csv" => $this->csvFromRows(...$this->tableCaGstSalesRegister($report)),
            "10_GSTR1_Portal_Import_{$suffix}.json" => json_encode($this->buildGstr1JsonPayload($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
        ];

        return $this->createZipResponse($files, "Dhansree_CA_GST_Filing_Pack_{$suffix}.zip");
    }

    /**
     * Full Owner + CS Audit Pack (includes P&L, COGS & Wholesale Input GST alongside GSTR-1/3B).
     *
     * @return array{filename: string, content_type: string, content: string}
     */
    private function buildCsZipBundle(array $report, string $suffix): array
    {
        $files = [
            "00_Complete_GST_and_PnL_Report_{$suffix}.pdf" => $this->renderPdf($report, 'complete', 'landscape'),
            "00_GSTR1_and_GSTR3B_CS_Report_{$suffix}.pdf" => $this->renderPdf($report, 'gst', 'portrait'),
            "00_Profit_and_Loss_Report_{$suffix}.pdf" => $this->renderPdf($report, 'pnl', 'portrait'),
            "01_GSTR1_B2B_Invoices_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1B2b($report)),
            "02_GSTR1_B2CS_Summary_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1B2cs($report)),
            "03_GSTR1_B2CL_Large_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1B2cl($report)),
            "04_GSTR1_HSN_Summary_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1Hsn($report)),
            "05_GSTR1_Documents_Issued_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr1Docs($report)),
            "06_GSTR1_Cancelled_Refunds_{$suffix}.csv" => $this->csvFromRows(...$this->tableCancelledRefunds($report)),
            "07_GSTR3B_Tax_Liability_Summary_{$suffix}.csv" => $this->csvFromRows(...$this->tableGstr3b($report)),
            "08_Full_Sales_Register_{$suffix}.csv" => $this->csvFromRows(...$this->tableSalesRegister($report)),
            "09_Line_Item_Sales_Register_{$suffix}.csv" => $this->csvFromRows(...$this->tableItemRegister($report)),
            "10_Profit_and_Loss_Analysis_{$suffix}.csv" => $this->csvFromRows(...$this->tablePnlSummary($report)),
            "11_SKU_Profitability_{$suffix}.csv" => $this->csvFromRows(...$this->tableSkuProfitability($report)),
            "12_Wholesale_Purchases_Input_GST_{$suffix}.csv" => $this->csvFromRows(...$this->tableWholesalePurchases($report)),
            "13_GSTR1_Portal_Import_{$suffix}.json" => json_encode($this->buildGstr1JsonPayload($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
        ];

        return $this->createZipResponse($files, "Dhansree_GST_Return_and_PnL_Pack_{$suffix}.zip");
    }

    /**
     * @param array<string, string> $files
     * @return array{filename: string, content_type: string, content: string}
     */
    private function createZipResponse(array $files, string $downloadName): array
    {
        $tempZip = tempnam(sys_get_temp_dir(), 'dhansree_gst_');
        if ($tempZip === false) {
            throw new RuntimeException('Failed to create temporary ZIP file for GST pack.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempZip, ZipArchive::OVERWRITE) !== true) {
            @unlink($tempZip);
            throw new RuntimeException('Unable to open ZIP archive for writing.');
        }

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        $binary = file_get_contents($tempZip);
        @unlink($tempZip);

        return [
            'filename' => $downloadName,
            'content_type' => 'application/zip',
            'content' => $binary !== false ? $binary : '',
        ];
    }

    /**
     * Render printable A4 PDF binary using DomPDF.
     */
    private function renderPdf(array $report, string $section, string $orientation = 'portrait'): string
    {
        $html = view('admin.reports.pdf.sales-gst-pdf', [
            'section' => $section,
            'report' => $report,
            'filters' => $report['filters'],
            'kpi' => $report['kpi'],
        ])->render();

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w = $canvas->get_width();
        $h = $canvas->get_height();
        $canvas->page_text($w - 75, $h - 24, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.39, 0.45, 0.55]);

        return $dompdf->output();
    }

    private function fmt(int $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float>> $rows
     */
    private function csvFromRows(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+b');
        if ($fp === false) {
            throw new RuntimeException('Unable to open memory stream for CSV.');
        }

        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            $safe = array_map(function ($cell) {
                $s = (string) $cell;
                if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) {
                    return "'" . $s;
                }
                return $s;
            }, $row);
            fputcsv($fp, $safe);
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv !== false ? $csv : '';
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableGstr1B2b(array $report): array
    {
        $headers = [
            'GSTIN/UIN of Recipient', 'Receiver Name', 'Invoice Number', 'Invoice date',
            'Invoice Value', 'Place Of Supply', 'Reverse Charge', 'Applicable % of Tax Rate',
            'Invoice Type', 'E-Commerce GSTIN', 'Rate', 'Taxable Value',
            'Integrated Tax', 'Central Tax', 'State/UT Tax', 'Cess Amount',
        ];
        $rows = array_map(fn($r) => [
            $r['gstin'], $r['receiver_name'], $r['invoice_number'], $r['invoice_date'],
            $this->fmt($r['invoice_value_paise']), $r['place_of_supply'], $r['reverse_charge'], '',
            $r['invoice_type'], '', $r['gst_rate_pct'], $this->fmt($r['taxable_paise']),
            $this->fmt($r['igst_paise']), $this->fmt($r['cgst_paise']), $this->fmt($r['sgst_paise']), '0.00',
        ], $report['gstr1_b2b']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableGstr1B2cs(array $report): array
    {
        $headers = [
            'Type', 'Place Of Supply', 'Supply Type', 'Applicable % of Tax Rate', 'Rate',
            'Taxable Value', 'Integrated Tax', 'Central Tax', 'State/UT Tax', 'Total Tax',
            'Invoice Value', 'Cess Amount', 'E-Commerce GSTIN',
        ];
        $rows = array_map(fn($r) => [
            $r['type'], $r['place_of_supply'], $r['supply_type'], '', $r['gst_rate_pct'],
            $this->fmt($r['taxable_paise']), $this->fmt($r['igst_paise']), $this->fmt($r['cgst_paise']),
            $this->fmt($r['sgst_paise']), $this->fmt($r['tax_paise']), $this->fmt($r['total_paise']), '0.00', '',
        ], $report['gstr1_b2cs']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableGstr1B2cl(array $report): array
    {
        $headers = [
            'Invoice Number', 'Invoice date', 'Invoice Value', 'Place Of Supply',
            'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Integrated Tax', 'Cess Amount', 'Channel',
        ];
        $rows = array_map(fn($r) => [
            $r['invoice_number'], $r['invoice_date'], $this->fmt($r['invoice_value_paise']),
            $r['place_of_supply'], '', $r['gst_rate_pct'], $this->fmt($r['taxable_paise']),
            $this->fmt($r['igst_paise']), '0.00', $r['channel'],
        ], $report['gstr1_b2cl']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableGstr1Hsn(array $report): array
    {
        $headers = [
            'HSN', 'Description', 'UQC', 'Total Quantity', 'Total Value',
            'Rate', 'Taxable Value', 'Integrated Tax Amount', 'Central Tax Amount', 'State/UT Tax Amount', 'Cess Amount',
        ];
        $rows = array_map(fn($r) => [
            $r['hsn_code'], $r['description'], $r['uqc'], $r['total_qty'],
            $this->fmt($r['total_value_paise']), $r['gst_rate_pct'], $this->fmt($r['taxable_paise']),
            $this->fmt($r['igst_paise']), $this->fmt($r['cgst_paise']), $this->fmt($r['sgst_paise']), '0.00',
        ], $report['gstr1_hsn']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableGstr1Docs(array $report): array
    {
        $headers = ['Nature of Document', 'Sr. No. From', 'Sr. No. To', 'Total Number', 'Cancelled', 'Net Issued'];
        $rows = array_map(fn($r) => [
            $r['nature'], $r['sr_from'], $r['sr_to'], $r['total_number'], $r['cancelled'], $r['net_issued'],
        ], $report['gstr1_docs']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableCancelledRefunds(array $report): array
    {
        $headers = ['Type', 'Doc / Ref Number', 'Original Invoice', 'Order Number', 'Date', 'Customer Name', 'Place Of Supply', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Total Amount', 'Reason'];
        $rows = array_map(fn($r) => [
            $r['doc_type'], $r['doc_number'], $r['original_invoice'], $r['order_number'],
            $r['date_iso'], $r['customer_name'], $r['place_of_supply'],
            $this->fmt($r['taxable_paise']), $this->fmt($r['cgst_paise']),
            $this->fmt($r['sgst_paise']), $this->fmt($r['igst_paise']),
            $this->fmt($r['total_paise']), $r['reason'],
        ], $report['gstr1_cdn']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableGstr3b(array $report): array
    {
        $headers = ['Section', 'Nature of Supply / Place of Supply', 'Taxable Value (₹)', 'IGST (₹)', 'CGST (₹)', 'SGST (₹)', 'Cess (₹)'];
        $t31 = $report['gstr3b']['table_3_1_a'];
        $rows = [
            [
                '3.1(a)', $t31['description'],
                $this->fmt($t31['taxable_paise']), $this->fmt($t31['igst_paise']),
                $this->fmt($t31['cgst_paise']), $this->fmt($t31['sgst_paise']), '0.00',
            ],
        ];
        foreach ($report['gstr3b']['table_3_2_unregistered'] as $u) {
            $rows[] = [
                '3.2', 'Inter-state Unregistered Supplies - ' . $u['place_of_supply'],
                $this->fmt($u['taxable_paise']), $this->fmt($u['igst_paise']), '0.00', '0.00', '0.00',
            ];
        }
        return [$headers, $rows];
    }

    /**
     * GST-only invoice register for CA/CS filing (excludes internal COGS, courier cost & profit).
     *
     * @return array{0: string[], 1: array<int, array<int, mixed>>}
     */
    private function tableCaGstSalesRegister(array $report): array
    {
        $headers = [
            'Channel', 'Date', 'Invoice Number', 'Order Number', 'Status', 'Payment Status',
            'Customer Name', 'Customer GSTIN', 'Place of Supply', 'Supply Type',
            'Subtotal (₹)', 'Discount (₹)', 'Shipping Collected (₹)', 'Taxable Value (₹)',
            'CGST (₹)', 'SGST (₹)', 'IGST (₹)', 'Total GST (₹)', 'Invoice Total (₹)',
        ];
        $rows = array_map(fn($r) => [
            $r['channel'], $r['date_iso'], $r['invoice_number'], $r['order_number'], $r['status'],
            $r['payment_status'], $r['customer_name'], $r['customer_gstin'],
            $r['place_of_supply'], $r['supply_type'],
            $this->fmt($r['subtotal_paise']), $this->fmt($r['discount_paise']), $this->fmt($r['shipping_collected_paise']),
            $this->fmt($r['taxable_paise']), $this->fmt($r['cgst_paise']), $this->fmt($r['sgst_paise']),
            $this->fmt($r['igst_paise']), $this->fmt($r['tax_paise']), $this->fmt($r['total_paise']),
        ], $report['sales_register']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableSalesRegister(array $report): array
    {
        $headers = [
            'Channel', 'Date', 'Invoice Number', 'Order Number', 'Status', 'Payment Method', 'Payment Status',
            'Customer Name', 'Customer GSTIN', 'Place of Supply', 'Supply Type',
            'Subtotal (₹)', 'Discount (₹)', 'Shipping Collected (₹)', 'Taxable Value (₹)',
            'CGST (₹)', 'SGST (₹)', 'IGST (₹)', 'Total Tax (₹)', 'Invoice Total (₹)',
            'COGS / Product Cost (₹)', 'Courier Cost (₹)', 'Net Profit (₹)', 'Margin %',
        ];
        $rows = array_map(fn($r) => [
            $r['channel'], $r['date_iso'], $r['invoice_number'], $r['order_number'], $r['status'],
            $r['payment_method'], $r['payment_status'], $r['customer_name'], $r['customer_gstin'],
            $r['place_of_supply'], $r['supply_type'],
            $this->fmt($r['subtotal_paise']), $this->fmt($r['discount_paise']), $this->fmt($r['shipping_collected_paise']),
            $this->fmt($r['taxable_paise']), $this->fmt($r['cgst_paise']), $this->fmt($r['sgst_paise']),
            $this->fmt($r['igst_paise']), $this->fmt($r['tax_paise']), $this->fmt($r['total_paise']),
            $this->fmt($r['cogs_paise']), $this->fmt($r['courier_cost_paise']), $this->fmt($r['profit_paise']), $r['margin_pct'] . '%',
        ], $report['sales_register']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableItemRegister(array $report): array
    {
        $headers = [
            'Channel', 'Date', 'Invoice Number', 'Order Number', 'SKU', 'Product Name', 'HSN', 'Qty',
            'GST Rate %', 'Taxable (₹)', 'CGST (₹)', 'SGST (₹)', 'IGST (₹)', 'Total Tax (₹)',
            'Line Total (₹)', 'COGS (₹)', 'Cost Source', 'Gross Profit (₹)',
        ];
        $rows = array_map(fn($r) => [
            $r['channel'], $r['date'], $r['invoice_number'], $r['order_number'], $r['sku'],
            $r['product_name'], $r['hsn_code'], $r['qty'], $r['gst_rate_pct'],
            $this->fmt($r['taxable_paise']), $this->fmt($r['cgst_paise']), $this->fmt($r['sgst_paise']),
            $this->fmt($r['igst_paise']), $this->fmt($r['tax_paise']), $this->fmt($r['total_paise']),
            $this->fmt($r['cogs_paise']), $r['cost_source'], $this->fmt($r['profit_paise']),
        ], $report['item_register']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tablePnlSummary(array $report): array
    {
        $k = $report['kpi'];
        $headers = ['Line Item', 'Amount (₹)', 'Notes'];
        $rows = [
            ['Gross Sales Value (Before Discounts)', $this->fmt($k['subtotal_paise']), 'Retail + B2B item subtotal'],
            ['Less: Discounts Given', $this->fmt($k['discount_paise']), 'Coupon & manual invoice discounts'],
            ['Plus: Shipping & Packaging Collected', $this->fmt($k['shipping_collected_paise']), 'Charged to customers'],
            ['Total Invoice Value (Incl. GST)', $this->fmt($k['total_collectible_paise']), "{$k['total_invoices_count']} invoices ({$k['retail_count']} Retail, {$k['b2b_count']} B2B)"],
            ['Less: Output GST (CGST + SGST + IGST)', $this->fmt($k['total_output_gst_paise']), "CGST ₹{$this->fmt($k['cgst_paise'])} | SGST ₹{$this->fmt($k['sgst_paise'])} | IGST ₹{$this->fmt($k['igst_paise'])}"],
            ['Net Revenue / Taxable Turnover (Excl. GST)', $this->fmt($k['taxable_paise']), 'Base revenue for P&L and GSTR-1'],
            ['Less: Cost of Goods Sold (COGS)', $this->fmt($k['cogs_paise']), "{$k['cost_tracked_units']} of {$k['total_sold_units']} sold units have cost price tracked"],
            ['Gross Profit (Product Margin)', $this->fmt($k['gross_profit_paise']), $k['gross_margin_pct'] . '% Gross Margin'],
            ['Less: Actual Courier / Shipping Cost', $this->fmt($k['courier_cost_paise']), 'From Shiprocket/Delhivery shipments & quotes'],
            ['Less: Processed Refunds', $this->fmt($k['refunds_paise']), 'Refunds settled to customers'],
            ['Net Operating Profit (Excl. Unrecorded Overheads)', $this->fmt($k['net_profit_paise']), $k['net_margin_pct'] . '% Net Margin'],
            ['Reference: Wholesale Purchases Logged (Excl. GST)', $this->fmt($k['purchase_cost_paise']), "{$k['purchase_count']} stock purchase entries"],
            ['Reference: Input GST on Purchases', $this->fmt($k['purchase_input_gst_paise']), 'From Wholesale Purchases register'],
            ['Estimated Net GST Payable (Output - Logged Input GST)', $this->fmt($k['net_gst_payable_paise']), 'Verify with GSTR-2B before final challan payment'],
        ];

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableSkuProfitability(array $report): array
    {
        $headers = ['SKU', 'Product Name', 'HSN', 'Units Sold', 'Cost Tracked Units', 'Taxable Sales (₹)', 'Output GST (₹)', 'Gross Sales (₹)', 'COGS (₹)', 'Gross Profit (₹)', 'Margin %'];
        $rows = array_map(fn($r) => [
            $r['sku'], $r['name'], $r['hsn_code'], $r['qty'], $r['cost_tracked_qty'],
            $this->fmt($r['taxable_paise']), $this->fmt($r['tax_paise']), $this->fmt($r['total_paise']),
            $this->fmt($r['cogs_paise']), $this->fmt($r['profit_paise']), $r['margin_pct'] . '%',
        ], $report['sku_profitability']);

        return [$headers, $rows];
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>} */
    private function tableWholesalePurchases(array $report): array
    {
        $headers = ['Purchase Date', 'SKU', 'Product Name', 'Supplier / Brand', 'Qty', 'Cost (Excl. GST ₹)', 'GST %', 'Input GST Amount (₹)', 'Total Cost (₹)'];
        $rows = array_map(fn($r) => [
            $r['date'], $r['sku'], $r['product_name'], $r['supplier'], $r['qty'],
            number_format($r['cost_rupees'], 2, '.', ''),
            number_format($r['gst_percent'], 2, '.', ''),
            number_format($r['gst_amount_rupees'], 2, '.', ''),
            number_format($r['total_cost_rupees'], 2, '.', ''),
        ], $report['purchases']);

        return [$headers, $rows];
    }
}
