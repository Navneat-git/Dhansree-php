<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\GstRegistrationType;
use App\Enums\GstSupplyType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\BulkInvoice;
use App\Models\BulkInvoiceItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\StoreSettings;
use App\Models\WholesalePurchase;
use App\Services\Reports\SalesGstReportService;
use App\Support\Auth\AdminSessionManager;
use App\Support\Commerce\OrderNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use ZipArchive;

class SalesGstReportTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $rawToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'gst_admin_' . uniqid() . '@dhansree.test',
            'name' => 'GST Finance Admin',
            'password_hash' => '$argon2id$v=19$m=19456,t=2,p=1$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $this->admin->roles()->attach($role->id);

        $session = AdminSessionManager::createSession($this->admin);
        $this->rawToken = $session['token'];

        $store = StoreSettings::current();
        $store->update([
            'legal_name' => 'Dhansree Trends',
            'gstin' => '08CCUPS2872J1ZO',
            'state_code' => '08',
            'gst_registration_type' => GstRegistrationType::REGULAR,
        ]);
    }

    private function asAdmin()
    {
        return $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawToken);
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get(route('admin.reports.sales-gst.index'))
            ->assertRedirect('/admin/login');
    }

    public function test_sales_gstr1_gstr3b_pnl_calculations_and_all_exports(): void
    {
        $cat = Category::firstOrCreate(
            ['slug' => 'gst-test-kurtis-' . uniqid()],
            ['name' => 'GST Test Kurtis', 'is_visible' => true]
        );

        $prod = Product::create([
            'category_id' => $cat->id,
            'name' => 'Jaipur Cotton Kurta Set',
            'slug' => 'jaipur-cotton-kurta-set-' . uniqid(),
            'brand' => 'Dhansree',
            'hsn_code' => '6204',
            'status' => 'ACTIVE',
            'published_at' => now(),
        ]);

        // Variant 1: Cost stored directly on variant (₹600)
        $v1 = ProductVariant::create([
            'product_id' => $prod->id,
            'sku' => 'DS-GST-V1-' . strtoupper(uniqid()),
            'price_paise' => 105000,
            'mrp_paise' => 149900,
            'cost_paise' => 60000,
            'option_signature' => 'M',
            'weight_grams' => 400,
            'position' => 1,
        ]);

        // Variant 2: Cost missing on variant, present in WholesalePurchase fallback (₹500)
        $v2Sku = 'DS-GST-V2-' . strtoupper(uniqid());
        $v2 = ProductVariant::create([
            'product_id' => $prod->id,
            'sku' => $v2Sku,
            'price_paise' => 210000,
            'mrp_paise' => 249900,
            'cost_paise' => null,
            'option_signature' => 'L',
            'weight_grams' => 450,
            'position' => 2,
        ]);

        WholesalePurchase::create([
            'purchase_type' => WholesalePurchase::TYPE_WOMEN_FASHION,
            'sku' => $v2Sku,
            'product_name' => 'Jaipur Cotton Kurta Set L',
            'status' => 'RECEIVED',
            'purchase_date' => '2025-05-05',
            'category_name' => '3 SUIT SET',
            'cost' => 500.00,
            'gst_percent' => 5.00,
            'gst_amount' => 25.00,
            'total_cost' => 525.00,
            'stock_qty' => 10,
            'supplier' => 'Jaipur Textiles',
        ]);

        // 1. Intra-State Retail Order (Rajasthan 08) with Shipping SAC 996812 & Courier Cost ₹65
        $ord1 = Order::create([
            'order_number' => OrderNumber::generate(),
            'checkout_key_hash' => hash('sha256', uniqid('', true)),
            'request_hash' => hash('sha256', uniqid('', true)),
            'status' => OrderStatus::DELIVERED,
            'payment_status' => PaymentStatus::PAID,
            'payment_method' => PaymentMethod::ONLINE,
            'customer_name' => 'Ananya Jaipur',
            'customer_email' => 'ananya@example.test',
            'customer_phone' => '+919900112233',
            'currency' => 'INR',
            'prices_include_tax' => true,
            'gst_registration_type' => GstRegistrationType::REGULAR,
            'store_state_code' => '08',
            'place_of_supply_state_code' => '08',
            'supply_type' => GstSupplyType::INTRA_STATE,
            'item_count' => 1,
            'subtotal_paise' => 105000,
            'discount_paise' => 0,
            'shipping_paise' => 5250,
            'shipping_gst_rate_bps' => 500,
            'shipping_taxable_paise' => 5000,
            'shipping_tax_paise' => 250,
            'taxable_paise' => 105000, // 100000 item + 5000 shipping
            'cgst_paise' => 2625,
            'sgst_paise' => 2625,
            'igst_paise' => 0,
            'tax_paise' => 5250,
            'total_paise' => 110250,
            'placed_at' => '2025-05-06 10:00:00',
            'payment_due_at' => '2025-05-06 10:30:00',
            'invoice_number' => 'INV-GST-001',
        ]);

        OrderItem::create([
            'order_id' => $ord1->id,
            'product_id' => $prod->id,
            'variant_id' => $v1->id,
            'product_name' => 'Jaipur Cotton Kurta Set',
            'variant_title' => 'M',
            'option_values' => ['Size' => 'M'],
            'sku' => $v1->sku,
            'hsn_code' => '6204',
            'quantity' => 1,
            'unit_price_paise' => 105000,
            'mrp_paise' => 149900,
            'discount_paise' => 0,
            'gst_rate_bps' => 500,
            'taxable_paise' => 100000,
            'cgst_paise' => 2500,
            'sgst_paise' => 2500,
            'igst_paise' => 0,
            'tax_paise' => 5000,
            'line_total_paise' => 105000,
            'position' => 1,
        ]);

        $location = \App\Models\InventoryLocation::first() ?? \App\Models\InventoryLocation::create([
            'code' => 'JAIPUR-WH',
            'name' => 'Jaipur Warehouse',
            'is_active' => true,
        ]);

        Shipment::create([
            'order_id' => $ord1->id,
            'active_order_id' => $ord1->id,
            'provider' => 'DELHIVERY',
            'reference' => 'SHIP-' . strtoupper(uniqid()),
            'status' => ShipmentStatus::DELIVERED,
            'provider_shipment_id' => 'DLV-' . strtoupper(uniqid()),
            'awb' => 'AWB' . random_int(100000, 999999),
            'courier_name' => 'Delhivery Surface',
            'payment_mode' => \App\Enums\ShipmentPaymentMode::PREPAID,
            'declared_value_paise' => 110250,
            'shipping_cost_paise' => 6500,
            'weight_grams' => 400,
            'length_cm' => 25,
            'breadth_cm' => 20,
            'height_cm' => 5,
            'location_id' => $location->id,
            'pickup_location' => 'JAIPUR-MAIN',
            'destination_postal_code' => '302039',
            'shipped_at' => '2025-05-06 14:00:00',
            'delivered_at' => '2025-05-08 16:00:00',
        ]);

        // 2. Inter-State Retail Order (Maharashtra 27) using WholesalePurchase cost fallback
        $ord2 = Order::create([
            'order_number' => OrderNumber::generate(),
            'checkout_key_hash' => hash('sha256', uniqid('', true)),
            'request_hash' => hash('sha256', uniqid('', true)),
            'status' => OrderStatus::SHIPPED,
            'payment_status' => PaymentStatus::PENDING,
            'payment_method' => PaymentMethod::COD,
            'customer_name' => 'Meera Mumbai',
            'customer_email' => 'meera@example.test',
            'customer_phone' => '+919900445566',
            'currency' => 'INR',
            'prices_include_tax' => true,
            'gst_registration_type' => GstRegistrationType::REGULAR,
            'store_state_code' => '08',
            'place_of_supply_state_code' => '27',
            'supply_type' => GstSupplyType::INTER_STATE,
            'item_count' => 1,
            'subtotal_paise' => 210000,
            'discount_paise' => 0,
            'shipping_paise' => 0,
            'shipping_gst_rate_bps' => 0,
            'shipping_taxable_paise' => 0,
            'shipping_tax_paise' => 0,
            'taxable_paise' => 200000,
            'cgst_paise' => 0,
            'sgst_paise' => 0,
            'igst_paise' => 10000,
            'tax_paise' => 10000,
            'total_paise' => 210000,
            'placed_at' => '2025-05-08 11:30:00',
        ]);

        OrderItem::create([
            'order_id' => $ord2->id,
            'product_id' => $prod->id,
            'variant_id' => $v2->id,
            'product_name' => 'Jaipur Cotton Kurta Set',
            'variant_title' => 'L',
            'option_values' => ['Size' => 'L'],
            'sku' => $v2->sku,
            'hsn_code' => '6204',
            'quantity' => 1,
            'unit_price_paise' => 210000,
            'mrp_paise' => 249900,
            'discount_paise' => 0,
            'gst_rate_bps' => 500,
            'taxable_paise' => 200000,
            'cgst_paise' => 0,
            'sgst_paise' => 0,
            'igst_paise' => 10000,
            'tax_paise' => 10000,
            'line_total_paise' => 210000,
            'position' => 1,
        ]);

        // 3. Cancelled Order (Must NOT count towards taxable sales or GSTR-1 outward supplies)
        Order::create([
            'order_number' => OrderNumber::generate(),
            'checkout_key_hash' => hash('sha256', uniqid('', true)),
            'request_hash' => hash('sha256', uniqid('', true)),
            'status' => OrderStatus::CANCELLED,
            'payment_status' => PaymentStatus::VOIDED,
            'payment_method' => PaymentMethod::COD,
            'customer_name' => 'Cancelled Buyer',
            'customer_email' => 'cancel@example.test',
            'customer_phone' => '+919900778899',
            'currency' => 'INR',
            'prices_include_tax' => true,
            'gst_registration_type' => GstRegistrationType::REGULAR,
            'store_state_code' => '08',
            'place_of_supply_state_code' => '08',
            'supply_type' => GstSupplyType::INTRA_STATE,
            'item_count' => 1,
            'subtotal_paise' => 99900,
            'discount_paise' => 0,
            'shipping_paise' => 0,
            'shipping_gst_rate_bps' => 0,
            'shipping_taxable_paise' => 0,
            'shipping_tax_paise' => 0,
            'taxable_paise' => 95143,
            'cgst_paise' => 2378,
            'sgst_paise' => 2379,
            'igst_paise' => 0,
            'tax_paise' => 4757,
            'total_paise' => 99900,
            'placed_at' => '2025-05-09 12:00:00',
            'cancelled_at' => '2025-05-09 13:00:00',
            'invoice_number' => 'INV-GST-CANC',
        ]);

        // 4. Registered B2B BulkInvoice (Delhi 07)
        $b2b = BulkInvoice::create([
            'invoice_number' => 'INV-B2B-2025-' . random_int(1000, 9999),
            'invoice_date' => '2025-05-10',
            'payment_status' => 'PAID',
            'payment_method' => 'BANK_TRANSFER',
            'paid_amount_paise' => 525000,
            'seller_name' => 'Dhansree Trends',
            'seller_gstin' => '08CCUPS2872J1ZO',
            'seller_state_code' => '08',
            'seller_state_name' => 'Rajasthan',
            'customer_name' => 'Rohan Gupta',
            'business_name' => 'Delhi Ethnic Emporium',
            'customer_gstin' => '07AAACD1234E1Z5',
            'billing_line1' => 'Chandni Chowk',
            'billing_city' => 'Delhi',
            'billing_state_code' => '07',
            'billing_state_name' => 'Delhi',
            'billing_postal_code' => '110006',
            'place_of_supply_state_code' => '07',
            'place_of_supply_state_name' => 'Delhi',
            'supply_type' => 'INTER_STATE',
            'reverse_charge' => false,
            'subtotal_taxable_paise' => 500000,
            'total_discount_paise' => 0,
            'cgst_paise' => 0,
            'sgst_paise' => 0,
            'igst_paise' => 25000,
            'total_tax_paise' => 25000,
            'grand_total_paise' => 525000,
        ]);

        BulkInvoiceItem::create([
            'bulk_invoice_id' => $b2b->id,
            'product_id' => $prod->id,
            'product_variant_id' => $v1->id,
            'item_name' => 'Jaipur Cotton Kurta Set Wholesale Lot',
            'hsn_code' => '6204',
            'quantity' => 5,
            'unit' => 'PCS',
            'unit_price_paise' => 100000,
            'discount_paise' => 0,
            'taxable_amount_paise' => 500000,
            'gst_rate_bps' => 500,
            'igst_rate_bps' => 500,
            'igst_amount_paise' => 25000,
            'total_tax_paise' => 25000,
            'line_total_paise' => 525000,
            'position' => 1,
        ]);

        // Test Service Calculations across exact period
        $service = app(SalesGstReportService::class);
        $report = $service->buildReport([
            'from' => '2025-05-01',
            'to' => '2025-05-15',
            'channel' => 'all',
            'scope' => 'confirmed',
        ]);

        $kpi = $report['kpi'];
        // Total Collectible = 110250 + 210000 + 525000 = 845250
        $this->assertSame(845250, $kpi['total_collectible_paise']);
        // Taxable = 105000 + 200000 + 500000 = 805000
        $this->assertSame(805000, $kpi['taxable_paise']);
        // Output GST = 5250 + 10000 + 25000 = 40250
        $this->assertSame(40250, $kpi['total_output_gst_paise']);
        // COGS = 60000 (v1) + 50000 (v2 wholesale fallback) + 300000 (5*60000 b2b v1) = 410000
        $this->assertSame(410000, $kpi['cogs_paise']);
        // Courier = 6500
        $this->assertSame(6500, $kpi['courier_cost_paise']);
        // Net Profit = 805000 - 410000 - 6500 = 388500
        $this->assertSame(388500, $kpi['net_profit_paise']);

        // GSTR-1 B2B should have Delhi buyer GSTIN
        $this->assertCount(1, $report['gstr1_b2b']);
        $this->assertSame('07AAACD1234E1Z5', $report['gstr1_b2b'][0]['gstin']);

        // GSTR-1 B2CS should have Rajasthan (08) and Maharashtra (27)
        $this->assertCount(2, $report['gstr1_b2cs']);
        // HSN Summary should have 6204 (qty 7) and 996812 (shipping SAC qty 1)
        $hsns = collect($report['gstr1_hsn'])->keyBy('hsn_code');
        $this->assertSame(7, $hsns->get('6204')['total_qty']);
        $this->assertSame(1, $hsns->get('996812')['total_qty']);

        // Verify UI screen renders cleanly
        $pageRes = $this->asAdmin()->get(route('admin.reports.sales-gst.index', [
            'from' => '2025-05-01',
            'to' => '2025-05-15',
        ]));
        $pageRes->assertOk()
            ->assertSee('Sales, GST Filing (GSTR-1 / 3B)')
            ->assertSee('07AAACD1234E1Z5')
            ->assertSee('996812')
            ->assertSee('Complete Audit PDF')
            ->assertSee('CA / CS GST Pack (.ZIP)')
            ->assertSee('Owner Full Pack (.ZIP)');

        // Verify CSV & JSON exports
        foreach (['gstr1-b2b', 'gstr1-b2cs', 'gstr1-hsn', 'gstr1-docs', 'gstr3b', 'sales-register', 'ca-gst-sales-register', 'pnl-summary', 'sku-profitability', 'wholesale-purchases'] as $type) {
            $expRes = $this->asAdmin()->get(route('admin.reports.sales-gst.export', [
                'type' => $type,
                'from' => '2025-05-01',
                'to' => '2025-05-15',
            ]));
            $expRes->assertOk();
            $this->assertStringContainsString('text/csv', (string) $expRes->headers->get('Content-Type'));
            if ($type === 'ca-gst-sales-register') {
                $csvBody = (string) $expRes->getContent();
                $this->assertStringContainsString('Invoice Number', $csvBody);
                $this->assertStringNotContainsString('COGS / Product Cost', $csvBody);
                $this->assertStringNotContainsString('Net Profit', $csvBody);
            }
        }

        // Verify all 4 PDF exports render valid PDF binaries
        foreach (['complete-report-pdf', 'gstr1-gst-pdf', 'pnl-pdf', 'sales-register-pdf'] as $pdfType) {
            $pdfRes = $this->asAdmin()->get(route('admin.reports.sales-gst.export', [
                'type' => $pdfType,
                'from' => '2025-05-01',
                'to' => '2025-05-15',
            ]));
            $pdfRes->assertOk();
            $this->assertSame('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());
        }

        // Verify GSTR-1 JSON export
        $jsonRes = $this->asAdmin()->get(route('admin.reports.sales-gst.export', [
            'type' => 'gstr1-json',
            'from' => '2025-05-01',
            'to' => '2025-05-15',
        ]));
        $jsonRes->assertOk();
        $decoded = json_decode((string) $jsonRes->getContent(), true);
        $this->assertSame('08CCUPS2872J1ZO', $decoded['gstin']);
        $this->assertSame('052025', $decoded['fp']);
        $this->assertCount(1, $decoded['b2b']);
        $this->assertCount(2, $decoded['b2cs']);
        $this->assertCount(2, $decoded['hsn']['data']);

        // Verify Owner Full ZIP Pack export contains all 16 files (3 PDFs + 12 CSVs + 1 JSON)
        $zipRes = $this->asAdmin()->get(route('admin.reports.sales-gst.export', [
            'type' => 'gstr1-pack-zip',
            'from' => '2025-05-01',
            'to' => '2025-05-15',
        ]));
        $zipRes->assertOk();
        $tmpZip = tempnam(sys_get_temp_dir(), 'test_gst_zip_');
        file_put_contents($tmpZip, $zipRes->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpZip) === true);
        $this->assertSame(16, $zip->numFiles);
        $zip->close();
        @unlink($tmpZip);

        // Verify CA / CS GST Filing ZIP Pack contains ONLY the 10 GST files (excludes Profit & Loss / COGS)
        $caZipRes = $this->asAdmin()->get(route('admin.reports.sales-gst.export', [
            'type' => 'ca-gst-pack-zip',
            'from' => '2025-05-01',
            'to' => '2025-05-15',
        ]));
        $caZipRes->assertOk();
        $tmpCaZip = tempnam(sys_get_temp_dir(), 'test_ca_gst_zip_');
        file_put_contents($tmpCaZip, $caZipRes->getContent());
        $caZip = new ZipArchive();
        $this->assertTrue($caZip->open($tmpCaZip) === true);
        $this->assertSame(10, $caZip->numFiles);
        $caZipNames = [];
        for ($i = 0; $i < $caZip->numFiles; $i++) {
            $caZipNames[] = $caZip->getNameIndex($i);
        }
        $caZip->close();
        @unlink($tmpCaZip);

        $this->assertContains('01_GSTR1_and_GSTR3B_Summary_2025-05-01_to_2025-05-15.pdf', $caZipNames);
        $this->assertContains('09_GST_Sales_Invoice_Register_2025-05-01_to_2025-05-15.csv', $caZipNames);
        $this->assertContains('10_GSTR1_Portal_Import_2025-05-01_to_2025-05-15.json', $caZipNames);
        foreach ($caZipNames as $name) {
            $this->assertStringNotContainsString('Profit_and_Loss', $name);
            $this->assertStringNotContainsString('SKU_Profitability', $name);
            $this->assertStringNotContainsString('Wholesale_Purchases', $name);
        }
    }

    public function test_b2b_cost_price_paise_wholesale_serial_fallback_and_inline_cost_update(): void
    {
        $cat = Category::firstOrCreate(
            ['slug' => 'gst-b2b-cost-' . uniqid()],
            ['name' => 'GST B2B Cost', 'is_visible' => true]
        );

        // Product A: Variants have NULL cost, matched via WholesalePurchase SKU serial fallback
        $prodSerial = Product::create([
            'category_id' => $cat->id,
            'name' => 'Serial Match Anarkali Suit',
            'slug' => 'serial-match-anarkali-' . uniqid(),
            'brand' => 'Dhansree',
            'hsn_code' => '6204',
            'status' => 'ACTIVE',
            'published_at' => now(),
        ]);

        $variantSerial = ProductVariant::create([
            'product_id' => $prodSerial->id,
            'sku' => 'DSGES-S2-11102602-RED-S',
            'price_paise' => 149900,
            'mrp_paise' => 199900,
            'cost_paise' => null,
            'option_signature' => 'Red / S',
            'weight_grams' => 450,
            'position' => 1,
        ]);

        WholesalePurchase::create([
            'purchase_type' => WholesalePurchase::TYPE_WOMEN_FASHION,
            'sku' => 'DSGES11102602-S2-RED-M',
            'product_name' => 'Different Label Wholesale Suit',
            'status' => 'RECEIVED',
            'purchase_date' => '2025-06-01',
            'category_name' => '3 SUIT SET',
            'cost' => 700.00,
            'gst_percent' => 5.00,
            'gst_amount' => 35.00,
            'total_cost' => 735.00,
            'stock_qty' => 20,
            'supplier' => 'Jaipur Wholesaler',
        ]);

        // Product B: Variants have NULL cost AND no wholesale purchase (for B2B missing cost + inline update)
        $prodB2bMissing = Product::create([
            'category_id' => $cat->id,
            'name' => 'Unrecorded Cost B2B Suit',
            'slug' => 'unrecorded-b2b-suit-' . uniqid(),
            'brand' => 'Dhansree',
            'hsn_code' => '6204',
            'status' => 'ACTIVE',
            'published_at' => now(),
        ]);

        $variantMissing = ProductVariant::create([
            'product_id' => $prodB2bMissing->id,
            'sku' => 'DS-NOCOST-' . strtoupper(uniqid()),
            'price_paise' => 120000,
            'mrp_paise' => 150000,
            'cost_paise' => null,
            'option_signature' => 'Blue / M',
            'weight_grams' => 400,
            'position' => 1,
        ]);

        // Retail Order using Wholesale Serial Fallback (₹700) + Missing Cost Variant (for inline update)
        $retailOrd = Order::create([
            'order_number' => OrderNumber::generate(),
            'checkout_key_hash' => hash('sha256', uniqid('', true)),
            'request_hash' => hash('sha256', uniqid('', true)),
            'status' => OrderStatus::DELIVERED,
            'payment_status' => PaymentStatus::PAID,
            'payment_method' => PaymentMethod::ONLINE,
            'customer_name' => 'Kavita Jaipur',
            'customer_email' => 'kavita@example.test',
            'customer_phone' => '+919900223344',
            'currency' => 'INR',
            'prices_include_tax' => true,
            'gst_registration_type' => GstRegistrationType::REGULAR,
            'store_state_code' => '08',
            'place_of_supply_state_code' => '08',
            'supply_type' => GstSupplyType::INTRA_STATE,
            'item_count' => 2,
            'subtotal_paise' => 269900,
            'discount_paise' => 0,
            'shipping_paise' => 0,
            'shipping_gst_rate_bps' => 0,
            'shipping_taxable_paise' => 0,
            'shipping_tax_paise' => 0,
            'taxable_paise' => 257048,
            'cgst_paise' => 6426,
            'sgst_paise' => 6426,
            'igst_paise' => 0,
            'tax_paise' => 12852,
            'total_paise' => 269900,
            'placed_at' => '2025-06-05 12:00:00',
            'payment_due_at' => '2025-06-05 12:30:00',
            'invoice_number' => 'INV-SER-001',
        ]);

        OrderItem::create([
            'order_id' => $retailOrd->id,
            'product_id' => $prodSerial->id,
            'variant_id' => $variantSerial->id,
            'product_name' => $prodSerial->name,
            'variant_title' => 'Red / S',
            'option_values' => ['Size' => 'S'],
            'sku' => $variantSerial->sku,
            'hsn_code' => '6204',
            'quantity' => 1,
            'unit_price_paise' => 149900,
            'mrp_paise' => 199900,
            'discount_paise' => 0,
            'gst_rate_bps' => 500,
            'taxable_paise' => 142762,
            'cgst_paise' => 3569,
            'sgst_paise' => 3569,
            'igst_paise' => 0,
            'tax_paise' => 7138,
            'line_total_paise' => 149900,
            'position' => 1,
        ]);

        OrderItem::create([
            'order_id' => $retailOrd->id,
            'product_id' => $prodB2bMissing->id,
            'variant_id' => $variantMissing->id,
            'product_name' => $prodB2bMissing->name,
            'variant_title' => 'Blue / M',
            'option_values' => ['Size' => 'M'],
            'sku' => $variantMissing->sku,
            'hsn_code' => '6204',
            'quantity' => 1,
            'unit_price_paise' => 120000,
            'mrp_paise' => 150000,
            'discount_paise' => 0,
            'gst_rate_bps' => 500,
            'taxable_paise' => 114286,
            'cgst_paise' => 2857,
            'sgst_paise' => 2857,
            'igst_paise' => 0,
            'tax_paise' => 5714,
            'line_total_paise' => 120000,
            'position' => 2,
        ]);

        // B2B BulkInvoice with product_variant_id = NULL:
        // Item 1 has explicit cost_price_paise = 55000 (₹550 * 4 = ₹2200)
        // Item 2 has null cost_price_paise (should appear in missing_cost_entries)
        $b2b = BulkInvoice::create([
            'invoice_number' => 'INV-B2B-COST-' . random_int(1000, 9999),
            'invoice_date' => '2025-06-06',
            'payment_status' => 'PAID',
            'payment_method' => 'BANK_TRANSFER',
            'paid_amount_paise' => 630000,
            'seller_name' => 'Dhansree Trends',
            'seller_gstin' => '08CCUPS2872J1ZO',
            'seller_state_code' => '08',
            'seller_state_name' => 'Rajasthan',
            'customer_name' => 'Suresh Wholesaler',
            'business_name' => 'Jaipur Wholesale Mart',
            'customer_gstin' => '08AABCS1234E1Z5',
            'billing_line1' => 'Johari Bazar',
            'billing_city' => 'Jaipur',
            'billing_state_code' => '08',
            'billing_state_name' => 'Rajasthan',
            'billing_postal_code' => '302003',
            'place_of_supply_state_code' => '08',
            'place_of_supply_state_name' => 'Rajasthan',
            'supply_type' => 'INTRA_STATE',
            'reverse_charge' => false,
            'subtotal_taxable_paise' => 600000,
            'total_discount_paise' => 0,
            'cgst_paise' => 15000,
            'sgst_paise' => 15000,
            'igst_paise' => 0,
            'total_tax_paise' => 30000,
            'grand_total_paise' => 630000,
        ]);

        $explicitB2bItem = BulkInvoiceItem::create([
            'bulk_invoice_id' => $b2b->id,
            'product_id' => $prodB2bMissing->id,
            'product_variant_id' => null,
            'item_name' => 'Explicit Cost B2B Lot',
            'hsn_code' => '6204',
            'quantity' => 4,
            'unit' => 'PCS',
            'unit_price_paise' => 100000,
            'cost_price_paise' => 55000,
            'discount_paise' => 0,
            'taxable_amount_paise' => 400000,
            'gst_rate_bps' => 500,
            'cgst_rate_bps' => 250,
            'sgst_rate_bps' => 250,
            'cgst_amount_paise' => 10000,
            'sgst_amount_paise' => 10000,
            'total_tax_paise' => 20000,
            'line_total_paise' => 420000,
            'position' => 1,
        ]);

        $missingB2bItem = BulkInvoiceItem::create([
            'bulk_invoice_id' => $b2b->id,
            'product_id' => $prodB2bMissing->id,
            'product_variant_id' => null,
            'item_name' => 'Missing Cost B2B Lot',
            'hsn_code' => '6204',
            'quantity' => 2,
            'unit' => 'PCS',
            'unit_price_paise' => 100000,
            'cost_price_paise' => null,
            'discount_paise' => 0,
            'taxable_amount_paise' => 200000,
            'gst_rate_bps' => 500,
            'cgst_rate_bps' => 250,
            'sgst_rate_bps' => 250,
            'cgst_amount_paise' => 5000,
            'sgst_amount_paise' => 5000,
            'total_tax_paise' => 10000,
            'line_total_paise' => 210000,
            'position' => 2,
        ]);

        $service = app(SalesGstReportService::class);
        $before = $service->buildReport([
            'from' => '2025-06-01',
            'to' => '2025-06-10',
            'channel' => 'all',
            'scope' => 'confirmed',
        ]);

        // Initial COGS = 70000 (serial match) + 4*55000 (explicit B2B) = 290000
        $this->assertSame(290000, $before['kpi']['cogs_paise']);
        $this->assertSame(5, $before['kpi']['cost_tracked_units']); // 1 retail + 4 b2b
        $this->assertSame(3, $before['kpi']['cost_missing_units']); // 1 retail + 2 b2b
        $this->assertCount(2, $before['missing_cost_entries']);

        // Save missing costs via inline update-costs endpoint
        $res = $this->asAdmin()->post(route('admin.reports.sales-gst.update-costs'), [
            'costs' => [
                [
                    'bulk_invoice_item_id' => $missingB2bItem->id,
                    'variant_id' => '',
                    'product_id' => $prodB2bMissing->id,
                    'cost_rupees' => '450.50',
                ],
                [
                    'bulk_invoice_item_id' => '',
                    'variant_id' => $variantMissing->id,
                    'product_id' => $prodB2bMissing->id,
                    'cost_rupees' => '480',
                ],
            ],
        ]);
        $res->assertRedirect();

        $after = $service->buildReport([
            'from' => '2025-06-01',
            'to' => '2025-06-10',
            'channel' => 'all',
            'scope' => 'confirmed',
        ]);

        // Updated COGS = 70000 (serial) + 48000 (updated variant) + 4*55000 + 2*45050 = 70000 + 48000 + 220000 + 90100 = 428100
        $this->assertSame(428100, $after['kpi']['cogs_paise']);
        $this->assertSame(0, $after['kpi']['cost_missing_units']);
        $this->assertEmpty($after['missing_cost_entries']);
    }
}
