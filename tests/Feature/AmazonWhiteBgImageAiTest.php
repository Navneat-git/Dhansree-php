<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\MarketplaceTemplate;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductImageService;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AmazonWhiteBgImageAiTest extends TestCase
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
            'email' => 'amz_img_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Amazon Image Admin',
            'password_hash' => '$argon2id$v=19$m=19456,t=2,p=1$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $this->admin->roles()->attach($role->id);

        $session = AdminSessionManager::createSession($this->admin);
        $this->rawToken = $session['token'];
    }

    private function asAdmin()
    {
        return $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawToken);
    }

    private function makePngBytes(int $w = 400, int $h = 500, int $r = 210, int $g = 90, int $b = 45): string
    {
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, $r, $g, $b);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function createFakeImage(string $filename, int $w = 400, int $h = 500, int $r = 210, int $g = 90, int $b = 45): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $this->makePngBytes($w, $h, $r, $g, $b));
    }

    public function test_gemini_white_bg_image_generation_preserves_storefront_gallery_and_uses_pure_white_canvas(): void
    {
        Config::set('services.gemini.api_key', 'AIzaSyTestWhiteBgKey');
        Config::set('services.gemini.image_model', 'gemini-3.1-flash-image');

        $cat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $uid = uniqid();
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Cotton Farshi Suit Set Test ' . $uid,
            'slug' => 'cotton-farshi-suit-test-' . $uid,
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $colorOpt = ProductOption::create([
            'product_id' => $product->id,
            'name' => 'Color',
            'position' => 0,
        ]);
        $orangeVal = ProductOptionValue::create([
            'option_id' => $colorOpt->id,
            'value' => 'Orange',
            'position' => 0,
        ]);

        $imageService = app(ProductImageService::class);
        $storefrontImg = $imageService->addImage(
            $product,
            $this->createFakeImage('orange-suit.png', 500, 700, 220, 120, 60),
            'Orange Farshi Suit',
            [],
            [$orangeVal->id],
            $this->admin->id
        );

        // Mock Gemini image generation response returning a 900x1200 off-white (248,248,248) studio frame around a centered dark garment box
        $im = imagecreatetruecolor(900, 1200);
        imagefilledrectangle($im, 0, 0, 899, 1199, imagecolorallocate($im, 248, 248, 248));
        imagefilledrectangle($im, 300, 350, 599, 950, imagecolorallocate($im, 90, 40, 25));
        ob_start();
        imagepng($im);
        $aiOutBytes = (string) ob_get_clean();
        imagedestroy($im);
        $capturedRequest = null;

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-image:generateContent' => function ($req) use (&$capturedRequest, $aiOutBytes) {
                $capturedRequest = $req->data();
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    [
                                        'inlineData' => [
                                            'mimeType' => 'image/png',
                                            'data' => base64_encode($aiOutBytes),
                                        ],
                                    ],
                                ],
                            ],
                            'finishReason' => 'STOP',
                        ],
                    ],
                ], 200);
            },
        ]);

        $res = $this->asAdmin()->postJson(route('admin.images.amazon-white-bg', $storefrontImg), [
            'provider' => 'gemini',
            'mode' => 'model_studio',
            'custom_prompt' => 'Keep embroidered border intact',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('width', 1200)
            ->assertJsonPath('height', 1600);

        $this->assertNotNull($capturedRequest);
        $this->assertSame('3:4', $capturedRequest['generationConfig']['imageConfig']['aspectRatio']);
        $promptText = $capturedRequest['contents'][0]['parts'][1]['text'] ?? '';
        $this->assertStringContainsString('PURE WHITE STUDIO BACKGROUND', $promptText);
        $this->assertStringContainsString('Keep embroidered border intact', $promptText);

        $product->refresh();
        // Storefront gallery still only sees the original 1 photo
        $this->assertCount(1, $product->images);
        $this->assertSame($storefrontImg->id, $product->images->first()->id);

        // Amazon White-BG gallery has the 1200x1600 JPG linked to Orange
        $this->assertCount(1, $product->amazonImages);
        $amzImg = $product->amazonImages->first();
        $this->assertTrue($amzImg->is_amazon_main_image);
        $this->assertSame(1200, $amzImg->width);
        $this->assertSame(1600, $amzImg->height);
        $this->assertStringEndsWith('.jpg', $amzImg->storage_key);
        $this->assertSame([$orangeVal->id], $amzImg->productImageOptionValues->pluck('option_value_id')->all());

        // Check outer corner AND interior studio backdrop pixels are pure white (255,255,255), while centered garment stays dark
        $savedPath = storage_path('app/public/media/' . $amzImg->storage_key);
        $this->assertFileExists($savedPath);
        $gd = imagecreatefromjpeg($savedPath);
        $cornerRgb = imagecolorat($gd, 0, 0);
        $studioRgb = imagecolorat($gd, 120, 120);
        $garmentRgb = imagecolorat($gd, 600, 800);
        imagedestroy($gd);
        $this->assertSame(255, ($cornerRgb >> 16) & 0xFF);
        $this->assertSame(255, ($cornerRgb >> 8) & 0xFF);
        $this->assertSame(255, $cornerRgb & 0xFF);
        $this->assertSame(255, ($studioRgb >> 16) & 0xFF);
        $this->assertSame(255, ($studioRgb >> 8) & 0xFF);
        $this->assertSame(255, $studioRgb & 0xFF);
        $this->assertLessThan(120, ($garmentRgb >> 16) & 0xFF);
        $this->assertLessThan(80, ($garmentRgb >> 8) & 0xFF);

        // Deleting the Amazon image must succeed cleanly without touching the last active storefront image guard
        $delRes = $this->asAdmin()->deleteJson(route('admin.images.delete', $amzImg));
        $delRes->assertOk()->assertJsonPath('success', true);
        $this->assertCount(0, $product->amazonImages()->get());
        $this->assertCount(1, $product->images()->get());
    }

    public function test_openai_batch_generation_deduplicates_by_color_and_amazon_xlsm_uses_white_bg_as_main(): void
    {
        Config::set('services.openai.api_key', 'sk-test-openai-img-key');
        Config::set('services.openai.image_model', 'gpt-image-2');

        MarketplaceTemplate::firstOrCreate(
            ['platform' => 'AMAZON'],
            ['name' => 'Amazon India', 'description' => 'Amazon Seller Central Bulk Template', 'is_active' => true]
        );

        $cat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $uid = uniqid();
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Multi Color Embroidery Kurta Set ' . $uid,
            'slug' => 'multi-color-kurta-set-' . $uid,
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'hsn_code' => '62041200',
            'gst_rate_bps' => 500,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $colorOpt = ProductOption::create(['product_id' => $product->id, 'name' => 'Color', 'position' => 0]);
        $sizeOpt = ProductOption::create(['product_id' => $product->id, 'name' => 'Size', 'position' => 1]);
        $blueVal = ProductOptionValue::create(['option_id' => $colorOpt->id, 'value' => 'Blue', 'position' => 0]);
        $pinkVal = ProductOptionValue::create(['option_id' => $colorOpt->id, 'value' => 'Pink', 'position' => 1]);
        $mVal = ProductOptionValue::create(['option_id' => $sizeOpt->id, 'value' => 'M', 'position' => 0]);
        $lVal = ProductOptionValue::create(['option_id' => $sizeOpt->id, 'value' => 'L', 'position' => 1]);

        $vBlueM = ProductVariant::create(['product_id' => $product->id, 'sku' => "DS-AMZ-BLU-M-{$uid}", 'price_paise' => 129900, 'mrp_paise' => 199900, 'option_signature' => 'Blue|M', 'position' => 0]);
        $vBlueL = ProductVariant::create(['product_id' => $product->id, 'sku' => "DS-AMZ-BLU-L-{$uid}", 'price_paise' => 129900, 'mrp_paise' => 199900, 'option_signature' => 'Blue|L', 'position' => 1]);
        $vPinkM = ProductVariant::create(['product_id' => $product->id, 'sku' => "DS-AMZ-PNK-M-{$uid}", 'price_paise' => 139900, 'mrp_paise' => 219900, 'option_signature' => 'Pink|M', 'position' => 2]);
        $vBlueM->optionValues()->attach([$blueVal->id => ['option_id' => $colorOpt->id], $mVal->id => ['option_id' => $sizeOpt->id]]);
        $vBlueL->optionValues()->attach([$blueVal->id => ['option_id' => $colorOpt->id], $lVal->id => ['option_id' => $sizeOpt->id]]);
        $vPinkM->optionValues()->attach([$pinkVal->id => ['option_id' => $colorOpt->id], $mVal->id => ['option_id' => $sizeOpt->id]]);

        $imageService = app(ProductImageService::class);
        $blueStoreImg = $imageService->addImage($product, $this->createFakeImage('blue-studio.png'), 'Blue Studio', [], [$blueVal->id], $this->admin->id);
        $pinkStoreImg = $imageService->addImage($product, $this->createFakeImage('pink-studio.png'), 'Pink Studio', [], [$pinkVal->id], $this->admin->id);

        $openaiCalls = 0;
        $fakeOut = $this->makePngBytes(1024, 1536, 255, 255, 255);
        Http::fake([
            'https://api.openai.com/v1/images/edits' => function () use (&$openaiCalls, $fakeOut) {
                $openaiCalls++;
                return Http::response([
                    'data' => [
                        ['b64_json' => base64_encode($fakeOut)],
                    ],
                ], 200);
            },
        ]);

        // 1. Trigger batch generation for product from Amazon Marketplace tab (only 2 calls for Blue & Pink, not 3 variants!)
        $genRes = $this->asAdmin()->postJson(route('admin.marketplace.amazon-white-bg', $product), [
            'provider' => 'openai',
            'mode' => 'model_studio',
        ]);
        $genRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('generated_count', 2)
            ->assertJsonPath('amazon_images_count', 2);
        $this->assertSame(2, $openaiCalls);

        // Second call without force=true should skip already-ready colors cleanly (0 API calls)
        $skipRes = $this->asAdmin()->postJson(route('admin.marketplace.amazon-white-bg', $product), [
            'provider' => 'openai',
            'mode' => 'model_studio',
        ]);
        $skipRes->assertOk()
            ->assertJsonPath('generated_count', 0)
            ->assertJsonPath('skipped', 2);
        $this->assertSame(2, $openaiCalls);

        // 2. Populate Amazon Salwar Suit .xlsm and verify each color puts its Amazon White-BG .jpg as MAIN
        //    and its original storefront studio photo as Other Image 1
        $xlsmRes = $this->asAdmin()->post(route('admin.marketplace.amazon-populate'), [
            'template_kind' => 'salwar_suit',
            'brand_mode' => 'generic',
            'shipping_template' => 'Migrated Template',
            'product_ids' => [$product->id],
        ]);
        $xlsmRes->assertOk();
        $xlsmPath = $xlsmRes->getFile()->getPathname();

        $rows = json_decode((string) shell_exec('python3 -c ' . escapeshellarg(
            'import json, openpyxl; wb=openpyxl.load_workbook(' . json_encode($xlsmPath, JSON_UNESCAPED_SLASHES) . '); ws=wb["Template"]; ' .
            'keys={ws.cell(5, c).value: c for c in range(1, ws.max_column+1) if ws.cell(5, c).value}; ' .
            'cols=["contribution_sku#1.value","main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location","other_product_image_locator_1[marketplace_id=A21TJRUUN4KGV]#1.media_location"]; ' .
            'print(json.dumps([{k: ws.cell(r, keys[k]).value for k in cols if k in keys} for r in range(7, ws.max_row+1)]))'
        )), true);

        $this->assertCount(4, $rows); // Parent + 3 variants
        $bySku = collect($rows)->keyBy(fn($r) => $r['contribution_sku#1.value']);
        $blueSku = "DS-AMZ-BLU-M-{$uid}";
        $pinkSku = "DS-AMZ-PNK-M-{$uid}";
        $this->assertTrue($bySku->has($blueSku), 'Missing SKU in ' . json_encode($rows));
        $this->assertTrue($bySku->has($pinkSku), 'Missing SKU in ' . json_encode($rows));

        $blueMain = (string) $bySku->get($blueSku)['main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location'];
        $blueOther = (string) $bySku->get($blueSku)['other_product_image_locator_1[marketplace_id=A21TJRUUN4KGV]#1.media_location'];
        $pinkMain = (string) $bySku->get($pinkSku)['main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location'];
        $pinkOther = (string) $bySku->get($pinkSku)['other_product_image_locator_1[marketplace_id=A21TJRUUN4KGV]#1.media_location'];

        $this->assertStringContainsString('/amz_', $blueMain);
        $this->assertStringEndsWith('.jpg', $blueMain);
        $this->assertStringContainsString(pathinfo($blueStoreImg->storage_key, PATHINFO_FILENAME), $blueOther);

        $this->assertStringContainsString('/amz_', $pinkMain);
        $this->assertNotSame($blueMain, $pinkMain);
        $this->assertStringContainsString(pathinfo($pinkStoreImg->storage_key, PATHINFO_FILENAME), $pinkOther);
    }

    public function test_ai_generator_photoshoot_generates_catalog_shots_and_amazon_white_bg_and_saves_draft(): void
    {
        Config::set('services.openai.api_key', 'sk-test-openai-photoshoot');
        Config::set('services.openai.image_model', 'gpt-image-2');

        Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $batchToken = 'photoshoot_batch_' . uniqid();
        $stageRes = $this->asAdmin()->postJson(route('admin.ai-generator.images.store'), [
            'batch_token' => $batchToken,
            'images' => [
                $this->createFakeImage('raw-kurta.png', 500, 700),
                $this->createFakeImage('flat-color-ref.png', 500, 700),
            ],
        ]);
        $stageRes->assertOk();
        $refFilename = $stageRes->json('images.0.filename');
        $colorRefFilename = $stageRes->json('images.1.filename');

        $capturedQualities = [];
        $capturedPrompts = [];
        $capturedRefs = [];
        $fakePng = $this->makePngBytes(1024, 1536, 255, 255, 255);
        Http::fake([
            'https://api.openai.com/v1/images/edits' => function ($req) use (&$capturedQualities, &$capturedPrompts, &$capturedRefs, $fakePng) {
                $parts = $req->data();
                $refs = [];
                foreach ($parts as $part) {
                    if (is_array($part) && ($part['name'] ?? '') === 'quality') {
                        $capturedQualities[] = $part['contents'] ?? null;
                    }
                    if (is_array($part) && ($part['name'] ?? '') === 'prompt') {
                        $capturedPrompts[] = (string) ($part['contents'] ?? '');
                    }
                    if (is_array($part) && in_array($part['name'] ?? '', ['image', 'image[]'], true)) {
                        $refs[] = $part['name'];
                    }
                }
                if (isset($parts['quality'])) {
                    $capturedQualities[] = $parts['quality'];
                }
                $capturedRefs[] = $refs;
                return Http::response([
                    'data' => [
                        ['b64_json' => base64_encode($fakePng)],
                    ],
                ], 200);
            },
        ]);

        // 1. Generate 1 AI catalog pose (shot_1_hero) with product_only mode + 2nd color reference + medium quality
        $shotRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate-image'), [
            'batch_token' => $batchToken,
            'source_filename' => $refFilename,
            'color_reference_filename' => $colorRefFilename,
            'category' => 'women_clothing',
            'shot_type' => 'shot_1_hero',
            'source_type' => 'product_only',
            'provider' => 'openai',
            'quality' => 'medium',
        ]);
        $shotRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('image.is_amazon', false)
            ->assertJsonPath('image.is_actual', false)
            ->assertJsonPath('image.width', 1600)
            ->assertJsonPath('image.height', 2000);
        $heroFilename = $shotRes->json('image.filename');

        // 2. Generate Amazon Pure White-BG shot
        $amzRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate-image'), [
            'batch_token' => $batchToken,
            'source_filename' => $refFilename,
            'color_reference_filename' => $colorRefFilename,
            'category' => 'women_clothing',
            'shot_type' => 'amazon_white_bg',
            'source_type' => 'product_only',
            'provider' => 'openai',
            'quality' => 'medium',
        ]);
        $amzRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('image.is_amazon', true)
            ->assertJsonPath('image.width', 1200)
            ->assertJsonPath('image.height', 1600);
        $amzFilename = $amzRes->json('image.filename');
        $this->assertSame(['medium', 'medium'], $capturedQualities);
        $this->assertSame([['image[]', 'image[]'], ['image[]', 'image[]']], $capturedRefs);
        $this->assertStringContainsString('DHANSREE — UNIVERSAL WOMEN\'S FASHION ECOMMERCE CATALOG PROMPT', $capturedPrompts[0]);
        $this->assertStringContainsString('SECOND uploaded reference image', $capturedPrompts[0]);
        $this->assertStringContainsString('SECOND uploaded reference image', $capturedPrompts[1]);

        // 3. Save Draft and verify AI Hero + Actual Photo stay on storefront while Amazon White-BG goes to amazonImages()
        $saveRes = $this->asAdmin()->postJson(route('admin.ai-generator.save-draft'), [
            'category' => 'women_clothing',
            'batch_token' => $batchToken,
            'image_order' => [$heroFilename, $refFilename],
            'actual_image_filenames' => [$refFilename],
            'amazon_image_filenames' => [$amzFilename],
            'product' => [
                'name' => 'Teal Embroidered Cotton Suit Set ' . uniqid(),
                'slug' => 'teal-embroidered-suit-' . uniqid(),
                'category_slug' => 'women-suit-set',
                'brand' => 'Dhansree',
                'card_shape' => 'PORTRAIT',
                'hsn_code' => '6204',
                'gst_rate_bps' => '500',
                'estimated_weight_grams' => '450',
                'short_description' => 'Teal cotton suit set with dupatta.',
                'description' => '<p>Teal embroidered cotton suit set.</p>',
                'seo_title' => 'Teal Cotton Suit Set | Dhansree',
                'seo_description' => 'Shop teal cotton suit set.',
                'color_options' => 'Teal',
                'size_options' => 'M, L',
                'spec_fabric' => 'Cotton',
                'spec_style' => 'Straight',
                'spec_pattern' => 'Embroidery',
                'spec_neckline' => 'Round Neck',
                'spec_sleeves' => 'Three-Quarter Sleeves',
                'spec_bottom_type' => 'Pant',
                'spec_dupatta' => 'Matching Dupatta',
                'spec_color' => 'Teal',
                'spec_occasion' => 'Festive',
                'spec_wash_care' => 'Hand Wash',
                'spec_country_of_origin' => 'India',
                'faq_1_question' => '',
                'faq_1_answer' => '',
                'faq_2_question' => '',
                'faq_2_answer' => '',
                'faq_3_question' => '',
                'faq_3_answer' => '',
            ],
            'optional' => ['selling_price' => '1399', 'mrp' => '2199'],
        ]);

        $saveRes->assertOk()->assertJsonPath('success', true);
        $saved = Product::with(['images', 'amazonImages'])->findOrFail((int) $saveRes->json('product_id'));

        $this->assertCount(2, $saved->images);
        $this->assertFalse($saved->images[0]->is_actual_product_image); // AI Hero
        $this->assertTrue($saved->images[1]->is_actual_product_image);  // Real uploaded photo
        $this->assertCount(1, $saved->amazonImages);
        $this->assertTrue($saved->amazonImages[0]->is_amazon_main_image);
        $this->assertSame(1200, $saved->amazonImages[0]->width);
        $this->assertSame(1600, $saved->amazonImages[0]->height);
    }

    public function test_openai_sends_multiple_color_references_and_prioritizes_actual_product_photo(): void
    {
        Config::set('services.openai.api_key', 'sk-test-openai-multiref');
        Config::set('services.openai.image_model', 'gpt-image-2');

        $cat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $uid = uniqid();
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Mustard Mirror Embroidery Suit ' . $uid,
            'slug' => 'mustard-mirror-suit-' . $uid,
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $colorOpt = ProductOption::create(['product_id' => $product->id, 'name' => 'Color', 'position' => 0]);
        $yellowVal = ProductOptionValue::create(['option_id' => $colorOpt->id, 'value' => 'Yellow', 'position' => 0]);

        $imageService = app(ProductImageService::class);
        // Upload selfie first (pos 0, not actual), close-up second (pos 1, not actual), clean flat hanger third (pos 2, actual=true)
        $imageService->addImage($product, $this->createFakeImage('selfie.png'), 'Selfie', [], [$yellowVal->id], $this->admin->id, null, false);
        $imageService->addImage($product, $this->createFakeImage('closeup.png'), 'Closeup', [], [$yellowVal->id], $this->admin->id, null, false);
        $imageService->addImage($product, $this->createFakeImage('flat-hanger.png'), 'Flat Hanger', [], [$yellowVal->id], $this->admin->id, null, true);

        $capturedImageFieldNames = [];
        $capturedPrompt = '';
        $fakeOut = $this->makePngBytes(1024, 1536, 255, 255, 255);

        Http::fake([
            'https://api.openai.com/v1/images/edits' => function ($req) use (&$capturedImageFieldNames, &$capturedPrompt, $fakeOut) {
                foreach ($req->data() as $part) {
                    if (is_array($part) && in_array($part['name'] ?? '', ['image', 'image[]'], true)) {
                        $capturedImageFieldNames[] = $part['name'] . ':' . ($part['filename'] ?? '');
                    }
                    if (is_array($part) && ($part['name'] ?? '') === 'prompt') {
                        $capturedPrompt = (string) ($part['contents'] ?? '');
                    }
                }
                return Http::response([
                    'data' => [
                        ['b64_json' => base64_encode($fakeOut)],
                    ],
                ], 200);
            },
        ]);

        $res = $this->asAdmin()->postJson(route('admin.marketplace.amazon-white-bg', $product), [
            'provider' => 'openai',
            'mode' => 'model_studio',
            'quality' => 'high',
        ]);

        $res->assertOk()->assertJsonPath('generated_count', 1);
        $this->assertSame(['image[]:ref_1.png', 'image[]:ref_2.png', 'image[]:ref_3.png'], $capturedImageFieldNames);
        $this->assertStringContainsString('MULTI-PHOTO REFERENCE (3 PHOTOS', $capturedPrompt);
        $this->assertStringContainsString('STRICT GARMENT FIDELITY (ZERO REDESIGN)', $capturedPrompt);
    }
}
