<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\MarketplaceTemplate;
use App\Services\Marketplace\MarketplaceListingService;
use App\Support\Auth\AdminSessionManager;
use Tests\TestCase;

class MarketplaceListingsTest extends TestCase
{
    private AdminUser $admin;
    private string $rawSessionToken;

    protected function setUp(): void
    {
        parent::setUp();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'mkt_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Marketplace Admin',
            'password_hash' => '$argon2id$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);

        $this->admin->roles()->attach($role->id);
        $sessionData = AdminSessionManager::createSession($this->admin);
        $this->rawSessionToken = $sessionData['token'];

        app(MarketplaceListingService::class)->ensureStandardTemplates();
    }

    public function test_admin_can_view_marketplace_listings_screen(): void
    {
        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.listings'));

        $response->assertStatus(200);
        $response->assertSee('Marketplace Listings & Export');
        $response->assertSee('Meesho');
        $response->assertSee('Flipkart');
        $response->assertSee('Amazon');
    }

    public function test_admin_can_export_marketplace_csv(): void
    {
        $template = MarketplaceTemplate::where('platform', 'MEESHO')->first();
        $this->assertNotNull($template);

        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.export', ['template' => $template->id]));

        $response->assertStatus(200);
        $this->assertTrue(str_contains($response->headers->get('Content-Type') ?? '', 'text/csv'));
        $this->assertTrue(str_contains($response->headers->get('Content-Disposition') ?? '', 'meesho'));

        $content = $response->getContent();
        $this->assertNotEmpty($content);
        $this->assertStringContainsString('Product ID / SKU', $content);
        $this->assertStringContainsString('Selling Price', $content);
    }

    public function test_admin_can_copy_tsv(): void
    {
        $template = MarketplaceTemplate::where('platform', 'FLIPKART')->first();
        $this->assertNotNull($template);

        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.copy', ['template' => $template->id]));

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertNotEmpty($content);
        $this->assertStringContainsString("\t", $content);
        $this->assertStringContainsString('Seller SKU ID', $content);
    }

    public function test_meesho_bedsheets_template_and_blank_xlsx_downloads_work(): void
    {
        $bedsheetTpl = MarketplaceTemplate::where('platform', 'MEESHO')
            ->where('name', 'like', '%Bedsheet%')
            ->first();
        $this->assertNotNull($bedsheetTpl);

        $csvRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.export', ['template' => $bedsheetTpl->id]));
        $csvRes->assertStatus(200);
        $csvText = $csvRes->getContent();
        $this->assertStringContainsString('Wrong/Defective Returns Price', $csvText);
        $this->assertStringContainsString('Thread Count', $csvText);

        $kurtiBlank = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.meesho-template', ['type' => 'kurti']));
        $kurtiBlank->assertStatus(200);
        $this->assertStringContainsString('Kurti-With-Dupatta', (string) $kurtiBlank->headers->get('Content-Disposition'));

        $bedsheetBlank = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.meesho-template', ['type' => 'bedsheet']));
        $bedsheetBlank->assertStatus(200);
        $this->assertStringContainsString('Bedsheets-12776', (string) $bedsheetBlank->headers->get('Content-Disposition'));
    }

    public function test_admin_can_populate_and_download_meesho_kurti_and_bedsheet_xlsx(): void
    {
        $product = \App\Models\Product::where('status', '!=', \App\Enums\ProductStatus::ARCHIVED)
            ->whereHas('variants', fn($q) => $q->whereNull('archived_at'))
            ->with('variants')
            ->first();

        if (!$product) {
            $this->markTestSkipped('No product with active variants available in test DB.');
        }

        // 1. Kurti With Dupatta & Bottomwear (11217)
        $kurtiRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->post(route('admin.marketplace.meesho-populate'), [
                'template_kind' => 'kurti',
                'product_ids' => [$product->id],
                'return_discount' => 36,
            ]);

        $kurtiRes->assertStatus(200);
        $this->assertStringContainsString('Dhansree-Meesho-Kurti-Set-11217', (string) $kurtiRes->headers->get('Content-Disposition'));
        $kurtiFile = $kurtiRes->getFile();
        $this->assertTrue(file_exists($kurtiFile->getPathname()));
        $this->assertGreaterThan(10000, filesize($kurtiFile->getPathname()));
        @unlink($kurtiFile->getPathname());

        // 2. Bedsheets (12776)
        $bedRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->post(route('admin.marketplace.meesho-populate'), [
                'template_kind' => 'bedsheet',
                'product_ids' => [$product->id],
                'return_discount' => 16,
            ]);

        $bedRes->assertStatus(200);
        $this->assertStringContainsString('Dhansree-Meesho-Bedsheets-12776', (string) $bedRes->headers->get('Content-Disposition'));
        $bedFile = $bedRes->getFile();
        $this->assertTrue(file_exists($bedFile->getPathname()));
        $this->assertGreaterThan(10000, filesize($bedFile->getPathname()));
        @unlink($bedFile->getPathname());
    }

    public function test_marketplace_image_url_converts_cdn_webp_to_dhansree_jpeg_and_media_route_serves_jpeg(): void
    {
        $converted = MarketplaceListingService::marketplaceImageUrl(
            'https://assets.dhansree.com/media/products/test-sample.webp',
            'https://dhansree.com'
        );
        $this->assertSame('https://dhansree.com/media/products/test-sample.jpeg', $converted);

        // Create a temporary webp in public media storage and verify /media/...jpeg converts it cleanly
        $mediaDir = storage_path('app/public/media/test_mkt');
        if (!is_dir($mediaDir)) {
            @mkdir($mediaDir, 0775, true);
        }
        $webpPath = $mediaDir . '/sample.webp';
        $im = imagecreatetruecolor(40, 40);
        $c = imagecolorallocate($im, 120, 60, 180);
        imagefilledrectangle($im, 0, 0, 40, 40, $c);
        imagewebp($im, $webpPath, 80);
        imagedestroy($im);

        try {
            $res = $this->get('/media/test_mkt/sample.jpeg');
            $res->assertStatus(200);
            $this->assertSame('image/jpeg', $res->headers->get('Content-Type'));
            $this->assertNotNull($res->headers->get('Content-Length'));
            $this->assertEmpty($res->headers->getCookies());
        } finally {
            @unlink($webpPath);
            @unlink($mediaDir . '/sample.jpeg');
            @rmdir($mediaDir);
        }
    }

    public function test_meesho_bedsheet_export_avoids_duplicate_variations_attribute_mismatch_and_blocked_keywords(): void
    {
        $cat = \App\Models\Category::firstOrCreate(
            ['slug' => 'test-meesho-bedsheets-' . uniqid()],
            ['name' => 'Test Bedsheets', 'is_visible' => true]
        );

        // Product 1: Multi-size (King + Queen) + blocked word "century-old"
        $pMultiSize = \App\Models\Product::create([
            'category_id' => $cat->id,
            'name' => 'Jaipuri Floral Cotton Bedsheet',
            'slug' => 'jaipuri-floral-bedsheet-' . uniqid(),
            'brand' => 'Dhansree',
            'hsn_code' => '6304',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'description' => '<p>Authentic century-old block print cotton bedsheet with nature-inspired motif.</p>',
            'published_at' => now(),
        ]);
        $optSize = \App\Models\ProductOption::create(['product_id' => $pMultiSize->id, 'name' => 'Size', 'position' => 0]);
        $vKingVal = \App\Models\ProductOptionValue::create(['option_id' => $optSize->id, 'value' => 'King Size (108" x 108")', 'position' => 0]);
        $vQueenVal = \App\Models\ProductOptionValue::create(['option_id' => $optSize->id, 'value' => 'Queen Size (90" x 100")', 'position' => 1]);

        $uid = strtoupper(substr(uniqid(), -5));
        $vk = \App\Models\ProductVariant::create([
            'product_id' => $pMultiSize->id,
            'sku' => 'DS-TEST-BS-KNG-' . $uid,
            'price_paise' => 99900,
            'mrp_paise' => 149900,
            'option_signature' => 'King Size',
            'weight_grams' => 900,
            'position' => 0,
        ]);
        $vk->optionValues()->attach($vKingVal->id, ['option_id' => $optSize->id]);

        $vq = \App\Models\ProductVariant::create([
            'product_id' => $pMultiSize->id,
            'sku' => 'DS-TEST-BS-QEN-' . $uid,
            'price_paise' => 89900,
            'mrp_paise' => 139900,
            'option_signature' => 'Queen Size',
            'weight_grams' => 800,
            'position' => 1,
        ]);
        $vq->optionValues()->attach($vQueenVal->id, ['option_id' => $optSize->id]);

        // Product 2: Multi-design (D1, D2) + blocked trademark "Gajraj"
        $pMultiDesign = \App\Models\Product::create([
            'category_id' => $cat->id,
            'name' => 'Gajraj Premium Cotton Super Jumbo Bedsheet (120 x 120 Inches)',
            'slug' => 'gajraj-jumbo-bedsheet-' . uniqid(),
            'brand' => 'Dhansree',
            'hsn_code' => '6304',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'description' => '<p>Beautiful gajraj motif jumbo cotton bedsheet.</p>',
            'published_at' => now(),
        ]);
        $optDesign = \App\Models\ProductOption::create(['product_id' => $pMultiDesign->id, 'name' => 'Design', 'position' => 0]);
        $vd1Val = \App\Models\ProductOptionValue::create(['option_id' => $optDesign->id, 'value' => 'D1', 'position' => 0]);
        $vd2Val = \App\Models\ProductOptionValue::create(['option_id' => $optDesign->id, 'value' => 'D2', 'position' => 1]);

        $vd1 = \App\Models\ProductVariant::create([
            'product_id' => $pMultiDesign->id,
            'sku' => 'DS-JMB-D1-' . $uid,
            'price_paise' => 109900,
            'mrp_paise' => 169900,
            'option_signature' => 'D1',
            'weight_grams' => 1100,
            'position' => 0,
        ]);
        $vd1->optionValues()->attach($vd1Val->id, ['option_id' => $optDesign->id]);

        $vd2 = \App\Models\ProductVariant::create([
            'product_id' => $pMultiDesign->id,
            'sku' => 'DS-JMB-D2-' . $uid,
            'price_paise' => 109900,
            'mrp_paise' => 169900,
            'option_signature' => 'D2',
            'weight_grams' => 1100,
            'position' => 1,
        ]);
        $vd2->optionValues()->attach($vd2Val->id, ['option_id' => $optDesign->id]);

        $res = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->post(route('admin.marketplace.meesho-populate'), [
                'template_kind' => 'bedsheet',
                'product_ids' => [$pMultiSize->id, $pMultiDesign->id],
                'return_discount' => 16,
            ]);

        $res->assertStatus(200);
        $xlsxPath = $res->getFile()->getPathname();

        try {
            $cmd = 'python3 -c ' . escapeshellarg(
                'import json, openpyxl; wb=openpyxl.load_workbook(' . json_encode($xlsxPath, JSON_UNESCAPED_SLASHES) . ', data_only=True); ws=wb["Bedsheets-Fill this"]; ' .
                'rows=[{"name":ws.cell(r,4).value,"var":ws.cell(r,5).value,"dim":ws.cell(r,25).value,"len":ws.cell(r,35).value,"wid":ws.cell(r,36).value,"size":ws.cell(r,38).value,"pid":ws.cell(r,45).value,"sku":ws.cell(r,46).value,"grp":ws.cell(r,48).value,"desc":ws.cell(r,49).value} for r in range(5,9)]; ' .
                'print(json.dumps(rows))'
            );
            $json = shell_exec($cmd);
            $rows = json_decode((string) $json, true);
            $this->assertCount(4, $rows);

            // Error & Warning keywords sanitized
            $this->assertStringNotContainsStringIgnoringCase('century', (string) $rows[0]['desc']);
            $this->assertStringContainsString('heritage', (string) $rows[0]['desc']);
            $this->assertStringNotContainsStringIgnoringCase('nature', (string) $rows[0]['desc']);
            $this->assertStringContainsString('botanical-inspired', (string) $rows[0]['desc']);
            $this->assertStringNotContainsStringIgnoringCase('gajraj', (string) $rows[2]['name']);
            $this->assertStringNotContainsStringIgnoringCase('gajraj', (string) $rows[2]['desc']);
            $this->assertStringContainsString('Royal Elephant', (string) $rows[2]['name']);

            // King vs Queen of the same color share Style ID & Group ID AND keep identical Dimensions/Size/Length/Width (only Variation differs!)
            $this->assertSame('King', $rows[0]['var']);
            $this->assertSame('Queen', $rows[1]['var']);
            $this->assertSame($rows[0]['grp'], $rows[1]['grp']);
            $this->assertSame($rows[0]['pid'], $rows[1]['pid']);
            $this->assertSame($rows[0]['dim'], $rows[1]['dim']);
            $this->assertSame($rows[0]['size'], $rows[1]['size']);
            $this->assertEquals($rows[0]['len'], $rows[1]['len']);
            $this->assertEquals($rows[0]['wid'], $rows[1]['wid']);

            // Jumbo 120x120 maps to King + length 120, width 120, distinct Style IDs for D1 and D2, same Group ID
            $this->assertSame('King', $rows[2]['var']);
            $this->assertEquals(120, $rows[2]['len']);
            $this->assertEquals(120, $rows[2]['wid']);
            $this->assertSame($rows[2]['grp'], $rows[3]['grp']);
            $this->assertNotSame($rows[2]['pid'], $rows[3]['pid']);
        } finally {
            @unlink($xlsxPath);
            foreach ([$vk, $vq, $vd1, $vd2] as $vDel) {
                $vDel->optionValues()->detach();
                $vDel->delete();
            }
            $optSize->values()->delete();
            $optSize->delete();
            $optDesign->values()->delete();
            $optDesign->delete();
            $pMultiSize->delete();
            $pMultiDesign->delete();
            $cat->delete();
        }
    }

    public function test_draft_products_are_excluded_from_marketplace_listings_exports_and_templates(): void
    {
        $uid = uniqid();
        $cat = \App\Models\Category::create([
            'name' => 'Test Bedsheets ' . $uid,
            'slug' => 'test-bedsheets-' . $uid,
            'is_visible' => true,
        ]);

        $activeProduct = \App\Models\Product::create([
            'category_id' => $cat->id,
            'name' => 'Active Cotton Bedsheet ' . $uid,
            'slug' => 'active-cotton-bedsheet-' . $uid,
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'gst_rate_bps' => 500,
            'published_at' => now(),
        ]);
        $activeVariant = \App\Models\ProductVariant::create([
            'product_id' => $activeProduct->id,
            'sku' => 'DS-ACT-' . $uid,
            'price_paise' => 99900,
            'mrp_paise' => 149900,
            'option_signature' => 'King',
            'weight_grams' => 850,
            'position' => 0,
        ]);

        $draftProduct = \App\Models\Product::create([
            'category_id' => $cat->id,
            'name' => 'Draft Hidden Bedsheet ' . $uid,
            'slug' => 'draft-hidden-bedsheet-' . $uid,
            'status' => \App\Enums\ProductStatus::DRAFT,
            'gst_rate_bps' => 500,
        ]);
        $draftVariant = \App\Models\ProductVariant::create([
            'product_id' => $draftProduct->id,
            'sku' => 'DS-DFT-' . $uid,
            'price_paise' => 99900,
            'mrp_paise' => 149900,
            'option_signature' => 'King',
            'weight_grams' => 850,
            'position' => 0,
        ]);

        $flipkartTemplate = MarketplaceTemplate::where('platform', 'FLIPKART')->firstOrFail();

        try {
            // 1. Listings screen includes active product and Flipkart category controls, excludes draft product
            $pageRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->get(route('admin.marketplace.listings', ['template' => $flipkartTemplate->id]));

            $pageRes->assertStatus(200);
            $pageRes->assertSee($activeProduct->name);
            $pageRes->assertDontSee($draftProduct->name);
            $pageRes->assertSee('setFlipkartKind');
            $pageRes->assertSee('filteredFlipkartProducts');
            $pageRes->assertSee('template_kind');

            // 2. Bulk CSV export includes active product and excludes draft product
            $csvRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->get(route('admin.marketplace.export', ['template' => $flipkartTemplate->id]));

            $csvRes->assertStatus(200);
            $csvContent = (string) $csvRes->getContent();
            $this->assertStringContainsString($activeProduct->name, $csvContent);
            $this->assertStringNotContainsString($draftProduct->name, $csvContent);

            // 3. Flipkart populate rejects DRAFT-only selection
            $fakeXls = \Illuminate\Http\UploadedFile::fake()->create('REQ123456.xls', 12, 'application/vnd.ms-excel');
            $fkRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.flipkart-populate'), [
                    'template_kind' => 'bedsheet',
                    'product_ids' => [$draftProduct->id],
                    'template_file' => $fakeXls,
                ]);

            $fkRes->assertRedirect();
            $fkRes->assertSessionHas('error');

            // 4. Meesho populate rejects DRAFT-only selection
            $msRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.meesho-populate'), [
                    'template_kind' => 'bedsheet',
                    'product_ids' => [$draftProduct->id],
                    'return_discount' => 16,
                ]);

            $msRes->assertRedirect();
            $msRes->assertSessionHas('error');
        } finally {
            $activeVariant->delete();
            $draftVariant->delete();
            $activeProduct->delete();
            $draftProduct->delete();
            $cat->delete();
        }
    }

    public function test_flipkart_bedsheet_populate_satisfies_all_flipkart_schema_validations(): void
    {
        $uid = uniqid();
        $cat = \App\Models\Category::create([
            'name' => 'FK Bedsheets ' . $uid,
            'slug' => 'fk-bedsheets-' . $uid,
            'is_visible' => true,
        ]);

        $product = \App\Models\Product::create([
            'category_id' => $cat->id,
            'name' => 'Dhansree Gulmohar Super Jumbo Cotton Bedsheet Set (120 x 120 Inches) with 2 Pillow Covers',
            'slug' => 'fk-gulmohar-' . $uid,
            'brand' => 'Dhansree',
            'hsn_code' => '63022190',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'gst_rate_bps' => 500,
            'published_at' => now(),
        ]);

        $optDesign = \App\Models\ProductOption::create(['product_id' => $product->id, 'name' => 'Design', 'position' => 0]);
        $d20Val = \App\Models\ProductOptionValue::create(['option_id' => $optDesign->id, 'value' => 'D20', 'position' => 0]);

        $variant = \App\Models\ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DS-DHANSREE-TEST-' . $uid . '-D20',
            'price_paise' => 159900,
            'mrp_paise' => 249900,
            'option_signature' => 'D20',
            'weight_grams' => 1500,
            'position' => 0,
        ]);
        $variant->optionValues()->attach($d20Val->id, ['option_id' => $optDesign->id]);

        \App\Models\ProductAttribute::insert([
            ['product_id' => $product->id, 'label' => 'Fabric', 'value' => 'Premium Pure Cotton', 'position' => 0],
            ['product_id' => $product->id, 'label' => 'Craft / Print', 'value' => 'Floral Print', 'position' => 1],
            ['product_id' => $product->id, 'label' => 'Bedsheet Type', 'value' => 'Flat', 'position' => 2],
            ['product_id' => $product->id, 'label' => 'Ideal For', 'value' => 'Adult', 'position' => 3],
            ['product_id' => $product->id, 'label' => 'Dimensions (Inches)', 'value' => '120x120', 'position' => 4],
            ['product_id' => $product->id, 'label' => 'Thread Count', 'value' => '144', 'position' => 5],
            ['product_id' => $product->id, 'label' => 'Pillow Covers', 'value' => '2', 'position' => 6],
        ]);

        $tmpDir = sys_get_temp_dir() . '/fk_bs_test_' . $uid;
        @mkdir($tmpDir, 0775, true);
        $blankXls = $tmpDir . '/REQTEST123.xls';
        $returnedXlsPath = null;

        try {
            // Create a minimal authentic Flipkart bedsheet .xls template with exact Row 0 headers
            $mkCmd = 'python3 -c ' . escapeshellarg(
                'import openpyxl, subprocess; wb=openpyxl.Workbook(); ws=wb.active; ws.title="bedsheet"; ' .
                'cols=["Flipkart Serial Number","Catalog QC Status","QC Failed Reason (if any)","Flipkart Product Link","Product Data Status","Disapproval Reason (if any)","Seller SKU ID","Group ID","Parent Variant FSN","","Listing Status","MRP (INR)","Your selling price (INR)","Fullfilment by","Procurement type","Procurement SLA (DAY)","Stock","Shipping provider","","","","Length (CM)","Breadth (CM)","Height (CM)","Weight (KG)","HSN","Luxury Cess","Country Of Origin","Manufacturer Details","Packer Details","","Tax Code","Minimum Order Quantity (MinOQ)","Brand","Ideal For","Pattern","Material","Thread Count","Model Name","Model Number","Brand Color","Size","Type","Color","Items Included","Number of Bedsheets","Width (cm)","Length (cm)","Fitted Sheet Depth (cm)","Main Image URL","","","","","","Washable","Fabric Care","","Pillow Cover Width (cm)","Pillow Cover Length (cm)","Fitted Sheet Width (cm)","Fitted Sheet Length (cm)","Total Weight (g)"]; ' .
                '[ws.cell(1, i+1, h) for i, h in enumerate(cols)]; ws.cell(1, 82, "Number of Pillow Covers"); ' .
                'xlsx=' . json_encode($tmpDir . '/REQTEST123.xlsx', JSON_UNESCAPED_SLASHES) . '; wb.save(xlsx); ' .
                'subprocess.run(["soffice","--headless","--convert-to","xls","--outdir",' . json_encode($tmpDir, JSON_UNESCAPED_SLASHES) . ', xlsx], check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)'
            );
            exec($mkCmd, $mkOut, $mkCode);
            $this->assertSame(0, $mkCode, 'Failed to build minimal Flipkart bedsheet .xls fixture');

            $uploaded = new \Illuminate\Http\UploadedFile($blankXls, 'REQTEST123.xls', 'application/vnd.ms-excel', null, true);
            $res = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.flipkart-populate'), [
                    'template_kind' => 'bedsheet',
                    'product_ids' => [$product->id],
                    'template_file' => $uploaded,
                ]);

            $res->assertStatus(200);
            $returnedXlsPath = $res->getFile()->getPathname();

            $inspectCmd = 'python3 -c ' . escapeshellarg(
                'import json, subprocess, os, openpyxl; ' .
                'subprocess.run(["soffice","--headless","--convert-to","xlsx","--outdir",' . json_encode($tmpDir, JSON_UNESCAPED_SLASHES) . ', ' . json_encode($returnedXlsPath, JSON_UNESCAPED_SLASHES) . '], check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL); ' .
                'xlsx=os.path.join(' . json_encode($tmpDir, JSON_UNESCAPED_SLASHES) . ', os.path.splitext(os.path.basename(' . json_encode($returnedXlsPath, JSON_UNESCAPED_SLASHES) . '))[0] + ".xlsx"); ' .
                'wb=openpyxl.load_workbook(xlsx, data_only=True); ws=wb["bedsheet"]; ' .
                'cols={ws.cell(1, c).value: ws.cell(5, c).value for c in range(1, 83) if ws.cell(1, c).value}; ' .
                'print(json.dumps(cols))'
            );
            $json = shell_exec($inspectCmd);
            $row = json_decode((string) $json, true);
            $this->assertIsArray($row, 'Unexpected inspect output: ' . (string) $json);

            $this->assertSame('Super King', $row['Size']);
            $this->assertSame('Adults', $row['Ideal For']);
            $this->assertSame('Yes', $row['Washable']);
            $this->assertSame('GST_APPAREL', $row['Tax Code']);
            $this->assertSame('Cotton', $row['Material']);
            $this->assertSame('Floral', $row['Pattern']);
            $this->assertSame('1 Super King Bedsheet::2 Pillow Covers', $row['Items Included']);
            $this->assertEquals(1, $row['Number of Bedsheets']);
            $this->assertSame('305', (string) $row['Width (cm)']);
            $this->assertSame('305', (string) $row['Length (cm)']);
            $this->assertSame('NA', $row['Fitted Sheet Depth (cm)']);
            $this->assertEquals(32, $row['Length (CM)']);
            $this->assertEquals(1.5, $row['Weight (KG)']);
            $this->assertEquals(1500, $row['Total Weight (g)']);
            $this->assertLessThanOrEqual(80, strlen((string) $row['Model Name']));
            $this->assertLessThanOrEqual(80, strlen((string) $row['Model Number']));
            $this->assertStringNotContainsStringIgnoringCase('dhansree', (string) $row['Model Name']);
            $this->assertStringNotContainsStringIgnoringCase('dhansree', (string) $row['Model Number']);
            $this->assertStringContainsString('D20', (string) $row['Brand Color']);
        } finally {
            if ($returnedXlsPath && file_exists($returnedXlsPath)) {
                @unlink($returnedXlsPath);
            }
            @array_map('unlink', glob($tmpDir . '/*') ?: []);
            @rmdir($tmpDir);

            $variant->optionValues()->detach();
            $variant->delete();
            $optDesign->values()->delete();
            $optDesign->delete();
            $product->productAttributes()->delete();
            $product->delete();
            $cat->delete();
        }
    }

    public function test_flipkart_inventory_sync_marks_uploaded_products_and_creates_drafts_for_missing_skus(): void
    {
        $uid = uniqid();
        $cat = \App\Models\Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $existingProduct = \App\Models\Product::create([
            'category_id' => $cat->id,
            'name' => 'Existing Cotton Suit ' . $uid,
            'slug' => 'existing-cotton-suit-' . $uid,
            'brand' => 'Dhansree',
            'hsn_code' => '6211',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'gst_rate_bps' => 500,
            'published_at' => now(),
        ]);

        $existingVariant = \App\Models\ProductVariant::create([
            'product_id' => $existingProduct->id,
            'sku' => 'DS-MATCH-' . strtoupper($uid) . '-M',
            'price_paise' => 119900,
            'mrp_paise' => 199900,
            'option_signature' => 'M',
            'weight_grams' => 250,
            'position' => 0,
        ]);

        $tmpDir = sys_get_temp_dir() . '/fk_sync_test_' . $uid;
        @mkdir($tmpDir, 0775, true);
        $syncXlsx = $tmpDir . '/S_listing_sync_test.xlsx';
        $flipkartTemplate = MarketplaceTemplate::where('platform', 'FLIPKART')->firstOrFail();
        $createdDraftIds = [];

        try {
            $cmd = 'python3 -c ' . escapeshellarg(
                'import openpyxl; wb=openpyxl.Workbook(); ws=wb.active; ' .
                'headers=["Product Title","Seller SKU Id","Sub-category","Flipkart Serial Number","Listing ID","Listing Status","MRP","Your Selling Price","System Stock count","Package Weight - Weight of the package in Kgs","Harmonized System Nomenclature - HSN"]; ' .
                '[ws.cell(1, i+1, h) for i, h in enumerate(headers)]; ' .
                'ws.append(["Title of your product as on Flipkart.com","Your Identifier for a product","Category of the product","Flipkart\'s Identifier of the product","Listing","Status of your product","MRP","Selling Price","Stock","Weight","HSN"]); ' .
                'ws.append(["Dhansree Suit Set ()",' . json_encode('DS-MATCH-' . strtoupper($uid) . '-M') . ',"salwar_kurta_dupatta","SWDH1111AAAA1111","LST1","ACTIVE",1999,1199,10,0.25,"6211"]); ' .
                'ws.append(["Dhansree Suit Set ()",' . json_encode('DS-TYPO-' . strtoupper($uid) . '-XL') . ',"salwar_kurta_dupatta","SWDH1111BBBB2222","LST2","ACTIVE",1999,1199,5,0.25,"6211"]); ' .
                'ws.append(["Dhanshree Trends Floral Print Kurta Set ()",' . json_encode('missing_floral_suit_' . $uid . ' L') . ',"salwar_kurta_dupatta","SWDH9999AAAA1111","LST3","ACTIVE",1699,724,9,0.2,"6211"]); ' .
                'ws.append(["Dhanshree Trends Floral Print Kurta Set ()",' . json_encode('missing_floral_suit_' . $uid . ' xl') . ',"salwar_kurta_dupatta","SWDH9999BBBB2222","LST4","ACTIVE",1699,699,5,0.2,"6211"]); ' .
                'wb.save(' . json_encode($syncXlsx, JSON_UNESCAPED_SLASHES) . ')'
            );
            exec($cmd, $out, $code);
            $this->assertSame(0, $code);

            $uploaded = new \Illuminate\Http\UploadedFile($syncXlsx, 'S_listing_sync_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $res = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.flipkart-sync'), [
                    'listings_file' => $uploaded,
                    'create_drafts' => 1,
                ]);

            $res->assertRedirect();
            $res->assertSessionHas('success');

            // Existing active product marked uploaded (with matched + FSN sibling typo = 2)
            $existingSync = \App\Models\MarketplaceProductSync::where('product_id', $existingProduct->id)
                ->where('platform', 'FLIPKART')
                ->first();
            $this->assertNotNull($existingSync);
            $this->assertSame('SWDH1111AAAA1111', $existingSync->external_id);
            $this->assertSame(2, $existingSync->matched_skus_count);

            // Missing 2-size Flipkart group created as 1 single DRAFT product with 2 variants
            $draftVariant = \App\Models\ProductVariant::where('sku', strtoupper('missing_floral_suit_' . $uid . ' L'))->first();
            $this->assertNotNull($draftVariant);
            $draftProduct = $draftVariant->product()->with('variants')->first();
            $this->assertNotNull($draftProduct);
            $createdDraftIds[] = $draftProduct->id;

            $this->assertSame(\App\Enums\ProductStatus::DRAFT, $draftProduct->status);
            $this->assertCount(2, $draftProduct->variants);
            $this->assertSame('6211', $draftProduct->hsn_code);
            $this->assertSame(500, $draftProduct->gst_rate_bps);

            // UI renders Flipkart sync status badge, uploaded count, and Draft missing-images notice
            $pageRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->get(route('admin.marketplace.listings', ['template' => $flipkartTemplate->id]));
            $pageRes->assertStatus(200);
            $pageRes->assertSee('✓ Uploaded (2)');
            $pageRes->assertSee($draftProduct->name);
            $pageRes->assertSee('View Missing Products');
        } finally {
            @unlink($syncXlsx);
            @rmdir($tmpDir);

            \App\Models\MarketplaceProductSync::whereIn('product_id', array_merge([$existingProduct->id], $createdDraftIds))->delete();
            foreach ($createdDraftIds as $did) {
                $dp = \App\Models\Product::find($did);
                if ($dp) {
                    foreach ($dp->variants as $v) {
                        $v->optionValues()->detach();
                        \App\Models\InventoryLevel::where('variant_id', $v->id)->delete();
                        \App\Models\InventoryItem::where('variant_id', $v->id)->delete();
                        $v->delete();
                    }
                    foreach ($dp->options as $opt) {
                        $opt->values()->delete();
                        $opt->delete();
                    }
                    $dp->productAttributes()->delete();
                    $dp->delete();
                }
            }
            $existingVariant->delete();
            $existingProduct->delete();
        }
    }

    public function test_amazon_xlsm_blank_download_and_populate_work_for_suits_and_bedsheets(): void
    {
        $amazonTemplate = \App\Models\MarketplaceTemplate::firstOrCreate(
            ['platform' => 'AMAZON'],
            ['name' => 'Amazon India', 'description' => 'Amazon Seller Central Bulk Template', 'is_active' => true]
        );

        // 1. Amazon UI renders card & blank download buttons
        $uiRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.listings', ['template' => $amazonTemplate->id]));
        $uiRes->assertStatus(200);
        $uiRes->assertSee('Amazon Seller Central Bulk Catalog Auto-Populate');
        $uiRes->assertSee(route('admin.marketplace.amazon-populate'), false);

        // 2. Blank .xlsm template downloads work for both salwar_suit & bedsheet
        $blankSuit = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.amazon-template', ['type' => 'salwar_suit']));
        $blankSuit->assertStatus(200);
        $this->assertStringContainsString('.xlsm', (string) $blankSuit->headers->get('content-disposition'));

        $blankBed = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.marketplace.amazon-template', ['type' => 'bedsheet']));
        $blankBed->assertStatus(200);
        $this->assertStringContainsString('.xlsm', (string) $blankBed->headers->get('content-disposition'));

        $uid = uniqid();
        $suitCat = \App\Models\Category::create(['name' => 'AMZ Suits ' . $uid, 'slug' => 'amz-suits-' . $uid, 'is_visible' => true]);
        $bedCat = \App\Models\Category::create(['name' => 'AMZ Bedsheets ' . $uid, 'slug' => 'amz-bedsheets-' . $uid, 'is_visible' => true]);

        $suitProduct = \App\Models\Product::create([
            'category_id' => $suitCat->id,
            'name' => 'Dhansree Cotton Embroidered Cotton Kurta Pant Set with Cotton Dupatta ' . $uid,
            'slug' => 'amz-suit-' . $uid,
            'brand' => 'Dhansree',
            'hsn_code' => '62041200',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'gst_rate_bps' => 500,
            'published_at' => now(),
        ]);
        $suitSizeOpt = \App\Models\ProductOption::create(['product_id' => $suitProduct->id, 'name' => 'Size', 'position' => 0]);
        $suitM = \App\Models\ProductOptionValue::create(['option_id' => $suitSizeOpt->id, 'value' => 'M', 'position' => 0]);
        $suitL = \App\Models\ProductOptionValue::create(['option_id' => $suitSizeOpt->id, 'value' => 'XXL', 'position' => 1]);
        $suitVarM = \App\Models\ProductVariant::create([
            'product_id' => $suitProduct->id,
            'sku' => 'AMZ-SUIT-' . $uid . '-M',
            'price_paise' => 129900,
            'mrp_paise' => 219900,
            'option_signature' => 'M',
            'weight_grams' => 450,
            'position' => 0,
        ]);
        $suitVarL = \App\Models\ProductVariant::create([
            'product_id' => $suitProduct->id,
            'sku' => 'AMZ-SUIT-' . $uid . '-XXL',
            'price_paise' => 129900,
            'mrp_paise' => 219900,
            'option_signature' => 'XXL',
            'weight_grams' => 450,
            'position' => 1,
        ]);
        $suitVarM->optionValues()->attach($suitM->id, ['option_id' => $suitSizeOpt->id]);
        $suitVarL->optionValues()->attach($suitL->id, ['option_id' => $suitSizeOpt->id]);
        \App\Models\ProductAttribute::insert([
            ['product_id' => $suitProduct->id, 'label' => 'Fabric', 'value' => 'Cotton', 'position' => 0],
            ['product_id' => $suitProduct->id, 'label' => 'Color', 'value' => 'Pink', 'position' => 1],
            ['product_id' => $suitProduct->id, 'label' => 'Craft / Print', 'value' => 'Embroidered', 'position' => 2],
        ]);
        \App\Models\ProductImage::create([
            'product_id' => $suitProduct->id,
            'storage_key' => 'products/amz-suit-' . $uid . '.webp',
            'alt_text' => 'Suit image',
            'width' => 1200,
            'height' => 1500,
            'byte_size' => 102400,
            'position' => 0,
        ]);

        $bedProduct = \App\Models\Product::create([
            'category_id' => $bedCat->id,
            'name' => 'Dhansree Jaipur Block Print Cotton Bedsheet with 2 Pillow Covers ' . $uid,
            'slug' => 'amz-bed-' . $uid,
            'brand' => 'Dhansree',
            'hsn_code' => '63041910',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'gst_rate_bps' => 500,
            'published_at' => now(),
        ]);
        $bedSizeOpt = \App\Models\ProductOption::create(['product_id' => $bedProduct->id, 'name' => 'Size', 'position' => 0]);
        $bedDbl = \App\Models\ProductOptionValue::create(['option_id' => $bedSizeOpt->id, 'value' => 'Double', 'position' => 0]);
        $bedSk = \App\Models\ProductOptionValue::create(['option_id' => $bedSizeOpt->id, 'value' => 'Super King', 'position' => 1]);
        $bedVarDbl = \App\Models\ProductVariant::create([
            'product_id' => $bedProduct->id,
            'sku' => 'AMZ-BED-' . $uid . '-DBL',
            'price_paise' => 89900,
            'mrp_paise' => 159900,
            'option_signature' => 'Double',
            'weight_grams' => 850,
            'position' => 0,
        ]);
        $bedVarSk = \App\Models\ProductVariant::create([
            'product_id' => $bedProduct->id,
            'sku' => 'AMZ-BED-' . $uid . '-SK',
            'price_paise' => 119900,
            'mrp_paise' => 199900,
            'option_signature' => 'Super King',
            'weight_grams' => 1100,
            'position' => 1,
        ]);
        $bedVarDbl->optionValues()->attach($bedDbl->id, ['option_id' => $bedSizeOpt->id]);
        $bedVarSk->optionValues()->attach($bedSk->id, ['option_id' => $bedSizeOpt->id]);
        \App\Models\ProductAttribute::insert([
            ['product_id' => $bedProduct->id, 'label' => 'Fabric', 'value' => 'Cotton', 'position' => 0],
            ['product_id' => $bedProduct->id, 'label' => 'Color', 'value' => 'Blue', 'position' => 1],
            ['product_id' => $bedProduct->id, 'label' => 'Dimensions (Inches)', 'value' => '90 x 108', 'position' => 2],
            ['product_id' => $bedProduct->id, 'label' => 'Thread Count', 'value' => '144', 'position' => 3],
        ]);
        \App\Models\ProductImage::create([
            'product_id' => $bedProduct->id,
            'storage_key' => 'products/amz-bed-' . $uid . '.webp',
            'alt_text' => 'Bedsheet image',
            'width' => 1200,
            'height' => 1200,
            'byte_size' => 102400,
            'position' => 0,
        ]);

        $draftBed = \App\Models\Product::create([
            'category_id' => $bedCat->id,
            'name' => 'Draft Bedsheet ' . $uid,
            'slug' => 'amz-draft-' . $uid,
            'status' => \App\Enums\ProductStatus::DRAFT,
        ]);

        try {
            // 3. Populate Salwar Suit .xlsm (Generic Brand mode)
            $suitRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.amazon-populate'), [
                    'template_kind' => 'salwar_suit',
                    'brand_mode' => 'generic',
                    'shipping_template' => 'Migrated Template',
            'product_ids' => [$suitProduct->id],
                ]);
            $suitRes->assertStatus(200);
            $suitPath = $suitRes->getFile()->getPathname();

            $suitRows = json_decode((string) shell_exec('python3 -c ' . escapeshellarg(
                'import json, openpyxl; wb=openpyxl.load_workbook(' . json_encode($suitPath, JSON_UNESCAPED_SLASHES) . '); ws=wb["Template"]; ' .
                'keys={ws.cell(5, c).value: c for c in range(1, ws.max_column+1) if ws.cell(5, c).value}; ' .
                'cols=["contribution_sku#1.value","product_type#1.value","::record_action","parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value","child_parent_sku_relationship[marketplace_id=A21TJRUUN4KGV]#1.parent_sku","variation_theme#1.name","item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","brand[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","recommended_browse_nodes[marketplace_id=A21TJRUUN4KGV]#1.value","amzn1.volt.ca.product_id_type","product_tax_code#1.value","apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size_system","apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size","model_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","model_number[marketplace_id=A21TJRUUN4KGV]#1.value","part_number[marketplace_id=A21TJRUUN4KGV]#1.value","item_length_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","design_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","merchant_shipping_group[marketplace_id=A21TJRUUN4KGV]#1.value","item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value","item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit","main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location","sleeve[marketplace_id=A21TJRUUN4KGV]#1.length_description#1.value","sleeve[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN]#1.value","number_of_packs[marketplace_id=A21TJRUUN4KGV]#1.value","neck[marketplace_id=A21TJRUUN4KGV]#1.neck_style[language_tag=en_IN]#1.value","chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.value","chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.unit","embellishment_feature[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value"]; ' .
                'out={"dvs": len(ws.data_validations.dataValidation), "row1": str(ws.cell(1,1).value)[:30], "rows": [{k: ws.cell(r, keys[k]).value for k in cols if k in keys} for r in range(7, ws.max_row+1)]}; ' .
                'print(json.dumps(out))'
            )), true);

            $this->assertIsArray($suitRows);
            $this->assertSame(656, $suitRows['dvs']);
            $this->assertStringStartsWith('settings=', $suitRows['row1']);
            $this->assertCount(3, $suitRows['rows']); // Parent + 2 Children
            $this->assertSame(2, substr_count(strtolower((string) $suitRows['rows'][0]['item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']), 'cotton'));
            $this->assertSame(2, substr_count(strtolower((string) $suitRows['rows'][1]['item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']), 'cotton'));
            $this->assertSame('Parent', $suitRows['rows'][0]['parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('SALWAR_SUIT_SET', $suitRows['rows'][0]['product_type#1.value']);
            $this->assertNull($suitRows['rows'][0]['apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size_system']);
            $this->assertNull($suitRows['rows'][0]['model_number[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Generic', $suitRows['rows'][0]['brand[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertSame('Child', $suitRows['rows'][1]['parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('M (m)', $suitRows['rows'][1]['apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size']);
            $this->assertSame('2XL (2x_l)', $suitRows['rows'][2]['apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size']);
            $this->assertEquals(38, $suitRows['rows'][1]['chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.value']);
            $this->assertSame('Inches', $suitRows['rows'][1]['chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.unit']);
            $this->assertEquals(44, $suitRows['rows'][2]['chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.value']);
            $this->assertSame('3/4 Sleeve', $suitRows['rows'][1]['sleeve[marketplace_id=A21TJRUUN4KGV]#1.length_description#1.value']);
            $this->assertSame('Cuff Sleeve', $suitRows['rows'][1]['sleeve[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN]#1.value']);
            $this->assertEquals(1, $suitRows['rows'][1]['number_of_packs[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Crew Neck', $suitRows['rows'][1]['neck[marketplace_id=A21TJRUUN4KGV]#1.neck_style[language_tag=en_IN]#1.value']);
            $this->assertSame('Piping', $suitRows['rows'][1]['embellishment_feature[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertNotEmpty($suitRows['rows'][1]['model_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertNull($suitRows['rows'][1]['model_number[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertNotEmpty($suitRows['rows'][1]['part_number[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Calf Length', $suitRows['rows'][1]['item_length_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertSame('Embroidered', $suitRows['rows'][1]['design_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertSame('Migrated Template', $suitRows['rows'][1]['merchant_shipping_group[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertEquals(30, $suitRows['rows'][1]['item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value']);
            $this->assertSame('Centimetres', $suitRows['rows'][1]['item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit']);
            $this->assertSame('A_GEN_REDUCED', $suitRows['rows'][1]['product_tax_code#1.value']);
            $this->assertSame('GTIN Exempt', $suitRows['rows'][1]['amzn1.volt.ca.product_id_type']);
            $this->assertStringContainsString('(3723380031)', $suitRows['rows'][1]['recommended_browse_nodes[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertStringEndsWith('.jpeg', $suitRows['rows'][1]['main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location']);

            // 4. Populate Bedsheet .xlsm
            $bedRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.amazon-populate'), [
                    'template_kind' => 'bedsheet',
                    'brand_mode' => 'dhansree',
                    'product_ids' => [$bedProduct->id],
                ]);
            $bedRes->assertStatus(200);
            $bedPath = $bedRes->getFile()->getPathname();

            $bedRows = json_decode((string) shell_exec('python3 -c ' . escapeshellarg(
                'import json, openpyxl; wb=openpyxl.load_workbook(' . json_encode($bedPath, JSON_UNESCAPED_SLASHES) . '); ws=wb["Template"]; ' .
                'keys={ws.cell(5, c).value: c for c in range(1, ws.max_column+1) if ws.cell(5, c).value}; ' .
                'cols=["contribution_sku#1.value","product_type#1.value","brand[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","model_number[marketplace_id=A21TJRUUN4KGV]#1.value","parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value","skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value","amzn1.volt.ca.product_id_type","fulfillment_availability#1.fulfillment_channel_code","fulfillment_availability#1.quantity","purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.our_price#1.schedule#1.value_with_tax","recommended_browse_nodes[marketplace_id=A21TJRUUN4KGV]#1.value","size[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","compliance_bed_linen_set_components[marketplace_id=A21TJRUUN4KGV]#1.value","flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit","pillowcase_width[marketplace_id=A21TJRUUN4KGV]#1.unit","pillowcase_length[marketplace_id=A21TJRUUN4KGV]#1.unit","merchant_shipping_group[marketplace_id=A21TJRUUN4KGV]#1.value","item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit","unit_count[marketplace_id=A21TJRUUN4KGV]#1.value","unit_count[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN].value"]; ' .
                'out={"dvs": len(ws.data_validations.dataValidation), "rows": [{k: ws.cell(r, keys[k]).value for k in cols if k in keys} for r in range(7, ws.max_row+1)]}; ' .
                'print(json.dumps(out))'
            )), true);

            $this->assertIsArray($bedRows);
            $this->assertSame(550, $bedRows['dvs']);
            $this->assertCount(3, $bedRows['rows']); // Parent + Double + Super King
            $this->assertSame('BED_LINEN_SET', $bedRows['rows'][0]['product_type#1.value']);
            $this->assertNotEmpty($bedRows['rows'][0]['model_number[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Yes', $bedRows['rows'][0]['skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('GTIN Exempt', $bedRows['rows'][0]['amzn1.volt.ca.product_id_type']);
            $this->assertNull($bedRows['rows'][0]['unit_count[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertNull($bedRows['rows'][0]['unit_count[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN].value']);
            $this->assertSame('No', $bedRows['rows'][1]['skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Fulfillment by Merchant (Default)', $bedRows['rows'][1]['fulfillment_availability#1.fulfillment_channel_code']);
            $this->assertEquals(1, $bedRows['rows'][1]['fulfillment_availability#1.quantity']);
            $this->assertEquals(899, $bedRows['rows'][1]['purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.our_price#1.schedule#1.value_with_tax']);
            $this->assertEquals(1199, $bedRows['rows'][2]['purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.our_price#1.schedule#1.value_with_tax']);
            $this->assertSame('Dhansree', $bedRows['rows'][1]['brand[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertNotEmpty($bedRows['rows'][1]['model_number[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Double', $bedRows['rows'][1]['size[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertSame('Super King', $bedRows['rows'][2]['size[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertEquals(1, $bedRows['rows'][1]['unit_count[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Count', $bedRows['rows'][1]['unit_count[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN].value']);
            $this->assertEquals(1, $bedRows['rows'][2]['unit_count[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Count', $bedRows['rows'][2]['unit_count[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN].value']);
            $this->assertSame('Centimeters', $bedRows['rows'][1]['flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit']);
            $this->assertSame('Centimetres', $bedRows['rows'][1]['pillowcase_width[marketplace_id=A21TJRUUN4KGV]#1.unit']);
            $this->assertSame('Centimetres', $bedRows['rows'][1]['pillowcase_length[marketplace_id=A21TJRUUN4KGV]#1.unit']);
            $this->assertSame('Centimetres', $bedRows['rows'][1]['item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit']);
            $this->assertSame('Migrated Template', $bedRows['rows'][1]['merchant_shipping_group[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertSame('Bed Sheet and Pillow Case', $bedRows['rows'][1]['compliance_bed_linen_set_components[marketplace_id=A21TJRUUN4KGV]#1.value']);
            $this->assertStringContainsString('(1380448031)', $bedRows['rows'][1]['recommended_browse_nodes[marketplace_id=A21TJRUUN4KGV]#1.value']);

            // 5. Rejects DRAFT-only product selection
            $draftRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.amazon-populate'), [
                    'template_kind' => 'bedsheet',
                    'product_ids' => [$draftBed->id],
                ]);
            $draftRes->assertRedirect();
            $draftRes->assertSessionHas('error');
        } finally {
            foreach ([$suitVarM, $suitVarL, $bedVarDbl, $bedVarSk] as $v) {
                $v->optionValues()->detach();
                $v->delete();
            }
            foreach ([$suitProduct, $bedProduct] as $p) {
                $p->options()->each(function ($o) {
                    $o->values()->delete();
                    $o->delete();
                });
                $p->images()->delete();
                $p->productAttributes()->delete();
                $p->delete();
            }
            $draftBed->delete();
            $suitCat->delete();
            $bedCat->delete();
        }
    }

    public function test_amazon_bedsheet_design_variants_use_set_name_and_duplicate_titles_disambiguate(): void
    {
        $uid = (string) random_int(10000, 99999);
        $bedCat = \App\Models\Category::create([
            'name' => 'Bedsheets ' . $uid,
            'slug' => 'amz-design-bed-cat-' . $uid,
            'is_visible' => true,
        ]);

        // Product A: 2 Design variants (D1, D2) that share identical (Multicolor, Super King) -> triggers COLOR/SIZE/SET_NAME
        $designBed = \App\Models\Product::create([
            'category_id' => $bedCat->id,
            'name' => 'Super Jumbo Pure Cotton Bedsheet Set ' . $uid,
            'slug' => 'amz-design-bed-' . $uid,
            'brand' => 'Dhansree',
            'status' => \App\Enums\ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);
        $designOpt = \App\Models\ProductOption::create(['product_id' => $designBed->id, 'name' => 'Design', 'position' => 0]);
        $d1Val = \App\Models\ProductOptionValue::create(['option_id' => $designOpt->id, 'value' => 'D1', 'position' => 0]);
        $d2Val = \App\Models\ProductOptionValue::create(['option_id' => $designOpt->id, 'value' => 'D2', 'position' => 1]);
        $v1 = \App\Models\ProductVariant::create(['product_id' => $designBed->id, 'sku' => 'DSBKH-120-' . $uid . '-D1', 'price_paise' => 129900, 'mrp_paise' => 199900, 'option_signature' => 'D1', 'position' => 0]);
        $v2 = \App\Models\ProductVariant::create(['product_id' => $designBed->id, 'sku' => 'DSBKH-120-' . $uid . '-D2', 'price_paise' => 129900, 'mrp_paise' => 199900, 'option_signature' => 'D2', 'position' => 1]);
        $v1->optionValues()->attach($d1Val->id, ['option_id' => $designOpt->id]);
        $v2->optionValues()->attach($d2Val->id, ['option_id' => $designOpt->id]);
        \App\Models\ProductAttribute::insert([
            ['product_id' => $designBed->id, 'label' => 'Fabric', 'value' => 'Cotton', 'position' => 0],
            ['product_id' => $designBed->id, 'label' => 'Dimensions (Inches)', 'value' => '120 x 120', 'position' => 1],
        ]);
        \App\Models\ProductImage::create([
            'product_id' => $designBed->id, 'storage_key' => 'products/amz-des-' . $uid . '.webp',
            'alt_text' => 'Design bed', 'width' => 1200, 'height' => 1200, 'byte_size' => 102400, 'position' => 0,
        ]);

        // Product B & C: Identical product names (mirroring P60 vs P61) -> second product auto-disambiguates
        $dupTitle = 'Phookali Cotton Super King Bedsheet Set ' . $uid;
        $ph1 = \App\Models\Product::create([
            'category_id' => $bedCat->id, 'name' => $dupTitle, 'slug' => 'ph1-' . $uid,
            'brand' => 'Dhansree', 'status' => \App\Enums\ProductStatus::ACTIVE, 'published_at' => now(),
        ]);
        $ph1Var = \App\Models\ProductVariant::create(['product_id' => $ph1->id, 'sku' => 'DSKBH-108-211126D1-GRN-' . $uid, 'price_paise' => 99900, 'mrp_paise' => 159900, 'option_signature' => 'Green', 'position' => 0]);
        $ph2 = \App\Models\Product::create([
            'category_id' => $bedCat->id, 'name' => $dupTitle, 'slug' => 'ph2-' . $uid,
            'brand' => 'Dhansree', 'status' => \App\Enums\ProductStatus::ACTIVE, 'published_at' => now(),
        ]);
        $ph2Var = \App\Models\ProductVariant::create(['product_id' => $ph2->id, 'sku' => 'DSBKH-108-211126D2-GRN-' . $uid, 'price_paise' => 99900, 'mrp_paise' => 159900, 'option_signature' => 'Green', 'position' => 0]);

        foreach ([$ph1, $ph2] as $p) {
            $cOpt = \App\Models\ProductOption::create(['product_id' => $p->id, 'name' => 'Color', 'position' => 0]);
            $gVal = \App\Models\ProductOptionValue::create(['option_id' => $cOpt->id, 'value' => 'Green', 'position' => 0]);
            $p->variants()->first()->optionValues()->attach($gVal->id, ['option_id' => $cOpt->id]);
            \App\Models\ProductImage::create([
                'product_id' => $p->id, 'storage_key' => 'products/amz-ph-' . $p->id . '.webp',
                'alt_text' => 'Ph', 'width' => 1200, 'height' => 1200, 'byte_size' => 102400, 'position' => 0,
            ]);
        }

        try {
            $res = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
                ->post(route('admin.marketplace.amazon-populate'), [
                    'template_kind' => 'bedsheet',
                    'brand_mode' => 'dhansree',
                    'product_ids' => [$designBed->id, $ph1->id, $ph2->id],
                ]);
            $res->assertStatus(200);
            $xlsmPath = $res->getFile()->getPathname();

            $parsed = json_decode((string) shell_exec('python3 -c ' . escapeshellarg(
                'import json, openpyxl; wb=openpyxl.load_workbook(' . json_encode($xlsmPath, JSON_UNESCAPED_SLASHES) . '); ws=wb["Template"]; ' .
                'keys={ws.cell(5, c).value: c for c in range(1, ws.max_column+1) if ws.cell(5, c).value}; ' .
                'cols=["contribution_sku#1.value","parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value","variation_theme#1.name","item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","size[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value","set_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value"]; ' .
                'print(json.dumps([{k: ws.cell(r, keys[k]).value for k in cols if k in keys} for r in range(7, ws.max_row+1)]))'
            )), true);

            // Rows: 0=Parent designBed, 1=D1, 2=D2, 3=ph1, 4=ph2
            $this->assertCount(5, $parsed);
            $this->assertSame('COLOR/SIZE/SET_NAME', $parsed[0]['variation_theme#1.name']);
            $this->assertNull($parsed[0]['set_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertSame('COLOR/SIZE/SET_NAME', $parsed[1]['variation_theme#1.name']);
            $this->assertSame('D1', $parsed[1]['set_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertSame('D2', $parsed[2]['set_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);

            // Duplicate product titles are automatically differentiated
            $this->assertSame($dupTitle, $parsed[3]['item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertStringContainsString('(Design D2)', $parsed[4]['item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']);
            $this->assertNotSame(
                $parsed[3]['item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value'],
                $parsed[4]['item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value']
            );
        } finally {
            foreach ([$designBed, $ph1, $ph2] as $p) {
                $p->variants()->each(function ($v) {
                    $v->optionValues()->detach();
                    $v->delete();
                });
                $p->options()->each(function ($o) {
                    $o->values()->delete();
                    $o->delete();
                });
                $p->images()->delete();
                $p->productAttributes()->delete();
                $p->delete();
            }
            $bedCat->delete();
        }
    }

    public function test_pure_php_openxml_populators_and_flipkart_parser_preserve_structure_without_subprocesses(): void
    {
        $helper = new \App\Services\Marketplace\OpenXmlWorkbookHelper();

        // 1. Amazon .xlsm preserves vbaProject.bin and populates Template rows cleanly
        $amzTmp = sys_get_temp_dir() . '/pure_php_amz_' . uniqid() . '.xlsm';
        copy(storage_path('app/marketplace/amazon_salwar_suit_template.xlsm'), $amzTmp);

        // 2. Meesho .xlsx preserves dataValidations and resolves validation options cleanly
        $mshTmp = sys_get_temp_dir() . '/pure_php_msh_' . uniqid() . '.xlsx';
        copy(storage_path('app/marketplace/meesho_kurti_dupatta_bottomwear_template.xlsx'), $mshTmp);

        // 3. Flipkart .xlsx builds a clean OpenXML export without LibreOffice/Python
        $fkTmp = sys_get_temp_dir() . '/pure_php_fk_' . uniqid() . '.xlsx';

        try {
            $amzService = new \App\Services\Marketplace\AmazonXlsmPopulatorService($helper);
            $amzService->populate($amzTmp, [
                'template_kind' => 'salwar_suit',
                'brand_override' => 'Dhansree',
                'shipping_template' => 'Migrated Template',
                'products' => [[
                    'product' => [
                        'id' => 999,
                        'name' => 'Dhansree Pure Cotton Floral Suit Set',
                        'brand' => 'Dhansree',
                        'color' => 'Pink',
                        'style_code' => 'DS-S999',
                        'hsn' => '6211',
                        'gst_rate_bps' => 500,
                        'description' => 'Pure cotton ethnic kurta set crafted in Jaipur.',
                        'keywords' => ['women kurta set', 'cotton suit set'],
                        'key_features' => ['100% Pure Cotton Fabric', 'Includes Dupatta and Pants'],
                    ],
                    'attributes' => (object) [
                        'fabric' => 'Cotton',
                        'sleeves' => '3/4 Sleeve',
                        'neckline' => 'Round Neck',
                    ],
                    'variants' => [[
                        'sku' => 'DS-PURE-M',
                        'size' => 'M',
                        'raw_size' => 'M',
                        'color' => 'Pink',
                        'brand_color' => 'Pink',
                        'style_code' => 'DS-S999',
                        'price' => 1199,
                        'mrp' => 1999,
                        'stock' => 12,
                        'weight_kg' => 0.35,
                        'images' => ['https://dhansree.in/media/test-pure.jpg'],
                    ]],
                    'images' => ['https://dhansree.in/media/test-pure.jpg'],
                ]],
            ]);

            $origZip = new \ZipArchive();
            $this->assertTrue($origZip->open(storage_path('app/marketplace/amazon_salwar_suit_template.xlsm')) === true);
            $origCount = $origZip->numFiles;
            $origZip->close();

            $amzZip = new \ZipArchive();
            $this->assertTrue($amzZip->open($amzTmp) === true);
            $this->assertSame($origCount, $amzZip->numFiles);
            $this->assertNotFalse($amzZip->locateName('xl/drawings/drawing1.xml'));
            $amzZip->close();

            $amzWb = $helper->open($amzTmp);
            $amzSheet = $helper->findSheetTarget($amzWb, fn (string $n) => strtolower($n) === 'template');
            $this->assertNotNull($amzSheet);
            $amzRows = $helper->readWorksheetRows($amzWb, $amzSheet['target'], 8);
            $this->assertSame('DS-PURE-M', $amzRows[7][array_search('contribution_sku#1.value', $amzRows[5], true)] ?? null);

            $mshService = new \App\Services\Marketplace\MeeshoXlsxPopulatorService($helper);
            $detected = $mshService->populate($mshTmp, [
                'template_kind' => 'kurti',
                'seller' => [
                    'company_name' => 'Dhansree',
                    'address' => 'Jaipur, Rajasthan',
                    'pincode' => '302039',
                ],
                'products' => [[
                    'product' => [
                        'id' => 999,
                        'name' => 'Dhansree Cotton Anarkali Kurta Set',
                        'brand' => 'Dhansree',
                        'color' => 'Rani Pink',
                        'style_code' => 'DS-MSH-1',
                        'hsn' => '6204',
                        'gst_percent' => 5,
                        'description' => 'Breathable Jaipuri cotton suit set.',
                    ],
                    'attributes' => (object) [
                        'fabric' => 'Jaipuri Cotton',
                        'bottom type' => 'Pants',
                        'sleeves' => '3/4th Sleeves',
                    ],
                    'variants' => [[
                        'sku' => 'DS-MSH-1-L',
                        'size' => 'L',
                        'color' => 'Rani Pink',
                        'style_code' => 'DS-MSH-1',
                        'price' => 1099,
                        'mrp' => 1799,
                        'weight_grams' => 380,
                        'stock' => 8,
                        'images' => ['https://dhansree.in/media/msh1.jpg'],
                    ]],
                    'images' => ['https://dhansree.in/media/msh1.jpg'],
                ]],
            ]);
            $this->assertSame('kurti', $detected);

            $mshWb = $helper->open($mshTmp);
            $mshSheet = $helper->findSheetTarget($mshWb, fn (string $n) => str_contains(strtolower($n), 'fill this'));
            $this->assertNotNull($mshSheet);
            $mshXml = $mshWb['entries'][$mshSheet['target']] ?? '';
            $this->assertStringContainsString('<dataValidations', $mshXml);
            $mshRows = $helper->readWorksheetRows($mshWb, $mshSheet['target'], 6);
            $this->assertNotEmpty($mshRows[5] ?? []);
            $this->assertContains('DS-MSH-1-L', $mshRows[5]);
            $this->assertContains('Group 01', $mshRows[5]);

            // Build minimal Flipkart .xlsx workbook and parse natively via FlipkartInventorySyncService
            $this->createMinimalFlipkartXlsx($fkTmp, [
                ['Product Title', 'Seller SKU Id', 'Sub-category', 'Flipkart Serial Number', 'Listing ID', 'Listing Status', 'MRP', 'Your Selling Price', 'System Stock count', 'Package Weight - Weight of the package in Kgs', 'Harmonized System Nomenclature - HSN'],
                ['Title of your product as on flipkart.com', 'Your identifier for a product', '', '', '', 'Status of your product', '', '', '', '', ''],
                ['Dhansree Cotton Suit Maroon M', 'DS-FK-MAROON-M', 'kurta_set', 'FSNFK123', 'LSTFK123', 'ACTIVE', 1899, 1099, 6, 0.35, '62041200'],
            ]);

            $syncService = app(\App\Services\Marketplace\FlipkartInventorySyncService::class);
            $parsedFk = $syncService->parseFile($fkTmp);
            $this->assertCount(1, $parsedFk);
            $this->assertSame('DS-FK-MAROON-M', $parsedFk[0]['sku']);
            $this->assertSame(1099, $parsedFk[0]['selling_price']);
            $this->assertSame(1899, $parsedFk[0]['mrp']);
            $this->assertSame('FSNFK123', $parsedFk[0]['fsn']);
        } finally {
            @unlink($amzTmp);
            @unlink($mshTmp);
            @unlink($fkTmp);
        }
    }

    /**
     * @param  array<int, array<int, string|int|float>>  $rows
     */
    private function createMinimalFlipkartXlsx(string $path, array $rows): void
    {
        $helper = new \App\Services\Marketplace\OpenXmlWorkbookHelper();
        $sheetRowsXml = '';
        foreach ($rows as $rIdx => $cols) {
            $rNum = $rIdx + 1;
            $sheetRowsXml .= '<row r="' . $rNum . '">';
            foreach ($cols as $cIdx => $val) {
                $colRef = $helper->colIndexToLetters($cIdx + 1) . $rNum;
                if (is_int($val) || is_float($val)) {
                    $sheetRowsXml .= '<c r="' . $colRef . '"><v>' . $val . '</v></c>';
                } else {
                    $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $sheetRowsXml .= '<c r="' . $colRef . '" t="inlineStr"><is><t>' . $escaped . '</t></is></c>';
                }
            }
            $sheetRowsXml .= '</row>';
        }

        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Listings" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRowsXml . '</sheetData></worksheet>');
        $zip->close();
    }
}
