<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\AiProductSchemaRegistry;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProductListingGeneratorTest extends TestCase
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
            'email' => 'ai_gen_admin_' . uniqid() . '@dhansree.test',
            'name' => 'AI Generator Admin',
            'password_hash' => '$argon2id$v=19$m=19456,t=2,p=1$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $this->admin->roles()->attach($role->id);

        $session = AdminSessionManager::createSession($this->admin);
        $this->rawToken = $session['token'];

        Config::set('services.ai_generator.provider', 'openai');
        Config::set('services.openai.api_key', 'sk-test-secret-do-not-leak-12345');
        Config::set('services.openai.model', 'gpt-6.2-sol');
        Config::set('services.openai.timeout', 120);
        Config::set('services.openai.responses_url', 'https://api.openai.com/v1/responses');
    }

    private function asAdmin()
    {
        return $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawToken);
    }

    private function createFakeImage(string $filename, int $w = 400, int $h = 500): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, 160, 45, 65);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        ob_start();
        imagejpeg($im, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($im);

        return UploadedFile::fake()->createWithContent($filename, (string) $bytes);
    }

    public function test_guest_cannot_access_ai_generator_and_api_key_is_never_exposed_to_browser(): void
    {
        $guestRes = $this->get(route('admin.ai-generator.index'));
        $guestRes->assertRedirect('/admin/login');

        $adminRes = $this->asAdmin()->get(route('admin.ai-generator.index'));
        $adminRes->assertOk()
            ->assertSee('AI Product Listing Generator')
            ->assertSee('Provider: OpenAI')
            ->assertSee('gpt-6.2-sol')
            ->assertDontSee('sk-test-secret-do-not-leak-12345');
    }

    public function test_1_women_clothing_cotton_anarkali_suit_with_multiple_images_and_csv_export(): void
    {
        Category::firstOrCreate(
            ['slug' => 'anarkali-kurta-sets'],
            ['name' => 'Anarkali Kurta Sets', 'is_visible' => true]
        );

        $img1 = $this->createFakeImage('anarkali-front.jpg', 500, 700);
        $img2 = $this->createFakeImage('anarkali-back.jpg', 500, 700);

        $stageRes = $this->asAdmin()->postJson(route('admin.ai-generator.images.store'), [
            'batch_token' => 'test-batch-women-001',
            'images' => [$img1, $img2],
        ]);
        $stageRes->assertOk()->assertJsonPath('success', true);
        $stagedImages = $stageRes->json('images');
        $this->assertCount(2, $stagedImages);

        $expectedProduct = [
            'name' => 'Ajrakh Cotton Anarkali Kurta Pant and Dupatta Set',
            'slug' => 'ajrakh-cotton-anarkali-kurta-pant-dupatta-set',
            'category_slug' => 'anarkali-kurta-sets',
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'hsn_code' => '6204',
            'gst_rate_bps' => '500',
            'estimated_weight_grams' => '520',
            'short_description' => 'Cotton Anarkali suit set with matching pant and dupatta.',
            'description' => '<p>Cotton Anarkali kurta with matching pant and dupatta.</p><ul><li>Flared Anarkali silhouette</li></ul><script>alert(1)</script>',
            'seo_title' => 'Ajrakh Cotton Anarkali Kurta Set | Dhansree',
            'seo_description' => 'Shop cotton Anarkali kurta with pant and dupatta from Dhansree.',
            'color_options' => 'Maroon, Indigo',
            'size_options' => 'M, L, XL, XXL',
            'spec_fabric' => 'Cotton',
            'spec_style' => 'Anarkali Kurta Set',
            'spec_pattern' => 'Ajrakh Print',
            'spec_neckline' => 'Round Neck',
            'spec_sleeves' => 'Three-Quarter Sleeves',
            'spec_bottom_type' => 'Ankle Pant',
            'spec_dupatta' => 'Printed Dupatta Included',
            'spec_color' => 'Maroon',
            'spec_occasion' => 'Festive Wear',
            'spec_wash_care' => '',
            'spec_country_of_origin' => '',
            'faq_1_question' => 'What pieces are included in this set?',
            'faq_1_answer' => 'This set includes the Anarkali kurta, matching pant, and dupatta.',
            'faq_2_question' => 'Which sizes are offered?',
            'faq_2_answer' => 'Available sizes are M, L, XL, and XXL.',
            'faq_3_question' => 'What fabric is stated?',
            'faq_3_answer' => 'The supplier notes specify cotton fabric.',
        ];

        $capturedPayload = null;
        Http::fake([
            'https://api.openai.com/v1/responses' => function ($request) use (&$capturedPayload, $expectedProduct) {
                $capturedPayload = $request->data();
                return Http::response([
                    'id' => 'resp_test_1',
                    'status' => 'completed',
                    'output_text' => json_encode($expectedProduct, JSON_THROW_ON_ERROR),
                ], 200);
            },
        ]);

        // Verify dynamic model config works without modifying app code
        Config::set('services.openai.model', 'gpt-custom-env-model');

        $genRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'women_clothing',
            'supplier_description' => 'Cotton Anarkali kurta with pant and dupatta, Ajrakh print, sizes M L XL XXL, colors Maroon Indigo',
            'batch_token' => 'test-batch-women-001',
            'image_order' => [$stagedImages[0]['filename'], $stagedImages[1]['filename']],
            'optional' => [
                'hsn_code' => '6204',
                'gst_rate' => '5',
                'weight_grams' => '520',
            ],
        ]);

        $genRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('category', 'women_clothing')
            ->assertJsonPath('model', 'gpt-custom-env-model');

        $product = $genRes->json('product');
        $this->assertCount(31, $product);
        $this->assertSame(AiProductSchemaRegistry::csvHeaders('women_clothing'), array_keys($product));
        $this->assertStringNotContainsString('<script>', $product['description']);
        $this->assertSame('', $product['spec_wash_care']);
        $this->assertSame('', $product['spec_country_of_origin']);

        // Assert OpenAI Responses API received configured model + strict schema + both input_image entries
        $this->assertSame('gpt-custom-env-model', $capturedPayload['model']);
        $this->assertTrue($capturedPayload['text']['format']['strict']);
        $userContent = $capturedPayload['input'][1]['content'];
        $imageBlocks = array_values(array_filter($userContent, fn($c) => ($c['type'] ?? '') === 'input_image'));
        $this->assertCount(2, $imageBlocks);

        // Verify CSV export exact 31-column structure and ordering
        $csvRes = $this->asAdmin()->post(route('admin.ai-generator.export-csv'), [
            'category' => 'women_clothing',
            'product' => $product,
        ]);
        $csvRes->assertOk();
        $csvContent = $csvRes->streamedContent();
        $csvLines = array_values(array_filter(explode("\n", str_replace("\r\n", "\n", preg_replace('/^\xEF\xBB\xBF/', '', $csvContent)))));
        $headers = str_getcsv($csvLines[0]);
        $this->assertCount(31, $headers);
        $this->assertSame(AiProductSchemaRegistry::csvHeaders('women_clothing'), $headers);

        File::deleteDirectory(storage_path("app/ai-generator-tmp/{$this->admin->id}/test-batch-women-001"));
    }

    public function test_2_women_clothing_farshi_suit_section_regen_and_save_draft_with_images(): void
    {
        $cat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $img = $this->createFakeImage('farshi-pink.png', 500, 700);
        $stageRes = $this->asAdmin()->postJson(route('admin.ai-generator.images.store'), [
            'batch_token' => 'test-batch-farshi-002',
            'images' => [$img],
        ]);
        $stageRes->assertOk();
        $filename = $stageRes->json('images.0.filename');

        $aiDraft = [
            'name' => 'Cherry Embroidered Farshi Salwar Suit Set with Dupatta',
            'slug' => 'cherry-embroidered-farshi-salwar-suit-set-' . uniqid(),
            'category_slug' => 'women-suit-set',
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'hsn_code' => '',
            'gst_rate_bps' => '',
            'estimated_weight_grams' => '',
            'short_description' => 'Embroidered Farshi salwar suit set with pintuck detailing.',
            'description' => '<p>Farshi salwar suit set featuring cherry embroidery and pintuck work.</p><ul><li>Cherry embroidery accents</li><li>Farshi salwar bottom</li></ul>',
            'seo_title' => 'Cherry Embroidered Farshi Suit Set | Dhansree',
            'seo_description' => 'Shop cherry embroidered Farshi salwar suit set with pintuck detailing from Dhansree.',
            'color_options' => 'Pink',
            'size_options' => 'M, L, XL',
            'spec_fabric' => '',
            'spec_style' => 'Farshi Salwar Suit Set',
            'spec_pattern' => 'Cherry Embroidery with Pintuck',
            'spec_neckline' => 'Round Neck',
            'spec_sleeves' => 'Three-Quarter Sleeves',
            'spec_bottom_type' => 'Farshi Salwar',
            'spec_dupatta' => 'Matching Dupatta',
            'spec_color' => 'Pink',
            'spec_occasion' => 'Festive Wear',
            'spec_wash_care' => '',
            'spec_country_of_origin' => '',
            'faq_1_question' => 'What work is on the kurta?',
            'faq_1_answer' => 'It features cherry embroidery with pintuck detailing.',
            'faq_2_question' => 'What bottom style comes with it?',
            'faq_2_answer' => 'It includes a matching Farshi salwar.',
            'faq_3_question' => 'Which sizes are available?',
            'faq_3_answer' => 'Sizes M, L, and XL are listed.',
        ];

        // Test Save as Draft Product integrates with Product, ProductAttribute, Options, FAQ, and WebP images
        $saveRes = $this->asAdmin()->postJson(route('admin.ai-generator.save-draft'), [
            'category' => 'women_clothing',
            'product' => $aiDraft,
            'optional' => [
                'selling_price' => '1199',
                'mrp' => '1899',
                'sku' => 'FARSHI-' . strtoupper(uniqid()),
            ],
            'batch_token' => 'test-batch-farshi-002',
            'image_order' => [$filename],
        ]);

        $saveRes->assertOk()->assertJsonPath('success', true);
        $productId = $saveRes->json('product_id');

        $saved = Product::with(['productAttributes', 'options.values', 'faqEntries', 'images', 'variants'])->find($productId);
        $this->assertNotNull($saved);
        $this->assertSame(ProductStatus::DRAFT, $saved->status);
        $this->assertSame($cat->id, $saved->category_id);
        $this->assertNull($saved->gst_rate_bps);
        $this->assertSame(119900, $saved->variants->first()->price_paise);
        $this->assertGreaterThanOrEqual(6, $saved->productAttributes->count());
        $this->assertSame(3, $saved->faqEntries->count());
        $this->assertCount(1, $saved->images);
        $this->assertSame(0, $saved->images->first()->position);

        foreach ($saved->images as $storedImg) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('media/' . $storedImg->storage_key);
        }
    }

    public function test_3_bedsheets_complete_29_fields_and_multiple_designs(): void
    {
        $bedsheetPayload = [
            'name' => 'Pure Cotton Bedsheet Set 100 x 108 Inches with 2 Pillow Covers',
            'slug' => 'pure-cotton-bedsheet-100x108-2-pillow-covers',
            'category_slug' => 'king-size-bedsheets',
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'hsn_code' => '63022190',
            'gst_rate_bps' => '500',
            'estimated_weight_grams' => '1000',
            'short_description' => 'Pure cotton 100 x 108 inch bedsheet with two matching pillow covers.',
            'description' => '<p>Pure cotton double bedsheet (100 x 108 inches) with 2 pillow covers.</p><ul><li>Dimensions: 100 x 108 inches</li><li>Includes 2 pillow covers</li></ul>',
            'seo_title' => 'Pure Cotton Bedsheet 100x108 with 2 Pillow Covers | Dhansree',
            'seo_description' => 'Shop pure cotton bedsheet 100 x 108 inches with 2 pillow covers in D1 and D2 designs at Dhansree.',
            'design_options' => 'D1, D2',
            'size_options' => '100 x 108 Inches',
            'spec_fabric' => 'Pure Cotton',
            'spec_craft_print' => 'Floral Printed',
            'spec_bedsheet_size' => '100 x 108 Inches',
            'spec_bedsheet_type' => 'Flat Bedsheet',
            'spec_pillow_covers' => '2 Pillow Covers',
            'spec_set_includes' => '1 Bedsheet + 2 Pillow Covers',
            'spec_usage' => 'Bedroom',
            'spec_wash_care' => '',
            'spec_country_of_origin' => '',
            'faq_1_question' => 'What is the size of the bedsheet?',
            'faq_1_answer' => 'The bedsheet measures 100 x 108 inches.',
            'faq_2_question' => 'How many pillow covers are included?',
            'faq_2_answer' => 'Two pillow covers are included with the bedsheet.',
            'faq_3_question' => 'What design options are available?',
            'faq_3_answer' => 'Designs D1 and D2 are available.',
        ];

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'id' => 'resp_test_3',
                'status' => 'completed',
                'output_text' => json_encode($bedsheetPayload, JSON_THROW_ON_ERROR),
            ], 200),
        ]);

        $genRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Pure cotton bedsheet 100x108 inches with 2 pillow covers, designs D1 D2, floral print',
        ]);

        $genRes->assertOk()->assertJsonPath('category', 'bedsheets');
        $product = $genRes->json('product');
        $this->assertCount(29, $product);
        $this->assertSame(AiProductSchemaRegistry::csvHeaders('bedsheets'), array_keys($product));
        $this->assertArrayNotHasKey('color_options', $product);
        $this->assertArrayNotHasKey('spec_dupatta', $product);
        $this->assertSame('D1, D2', $product['design_options']);
    }

    public function test_4_bedsheets_incomplete_details_leave_missing_fields_empty_and_escape_csv_formulas(): void
    {
        $incompleteBedsheet = [
            'name' => '=SUM(1,2) Printed Double Bedsheet',
            'slug' => 'printed-double-bedsheet',
            'category_slug' => 'jaipuri-bedsheets',
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'hsn_code' => '',
            'gst_rate_bps' => '',
            'estimated_weight_grams' => '',
            'short_description' => '+CMD Printed double bedsheet.',
            'description' => '<p>Printed bedsheet for everyday home use.</p>',
            'seo_title' => 'Printed Double Bedsheet | Dhansree',
            'seo_description' => 'Printed double bedsheet available at Dhansree.',
            'design_options' => '',
            'size_options' => '',
            'spec_fabric' => '',
            'spec_craft_print' => 'Printed',
            'spec_bedsheet_size' => '',
            'spec_bedsheet_type' => '',
            'spec_pillow_covers' => '',
            'spec_set_includes' => '',
            'spec_usage' => 'Bedroom',
            'spec_wash_care' => '',
            'spec_country_of_origin' => '',
            'faq_1_question' => '',
            'faq_1_answer' => '',
            'faq_2_question' => '',
            'faq_2_answer' => '',
            'faq_3_question' => '',
            'faq_3_answer' => '',
        ];

        $csv = AiProductSchemaRegistry::buildCsvExport('bedsheets', $incompleteBedsheet);
        $lines = array_values(array_filter(explode("\n", str_replace("\r\n", "\n", preg_replace('/^\xEF\xBB\xBF/', '', $csv)))));
        $headers = str_getcsv($lines[0]);
        $row = str_getcsv($lines[1]);
        $mapped = array_combine($headers, $row);

        // Missing numeric cells remain strictly "" empty strings (never converted to "0")
        $this->assertSame('', $mapped['hsn_code']);
        $this->assertSame('', $mapped['gst_rate_bps']);
        $this->assertSame('', $mapped['estimated_weight_grams']);
        $this->assertSame('', $mapped['spec_fabric']);
        $this->assertSame('', $mapped['spec_bedsheet_size']);

        // Formula injection cells prefixed with single quote
        $this->assertSame("'=SUM(1,2) Printed Double Bedsheet", $mapped['name']);
        $this->assertSame("'+CMD Printed double bedsheet.", $mapped['short_description']);
    }

    public function test_api_error_handling_refusal_rate_limit_incomplete_and_invalid_image_rejected(): void
    {
        // 1. Reject non-image upload cleanly
        $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $badImgRes = $this->asAdmin()->postJson(route('admin.ai-generator.images.store'), [
            'batch_token' => 'test-batch-err-001',
            'images' => [$badFile],
        ]);
        $badImgRes->assertStatus(422);

        // 2-5. Sequential OpenAI API failures: rate limit (429), model refusal, incomplete status, invalid JSON
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limit exceeded', 'code' => 'rate_limit_exceeded']], 429)
                ->push([
                    'status' => 'completed',
                    'output' => [
                        ['content' => [['type' => 'refusal', 'refusal' => 'Unable to process image content.']]],
                    ],
                ], 200)
                ->push([
                    'status' => 'incomplete',
                    'incomplete_details' => ['reason' => 'max_output_tokens'],
                ], 200)
                ->push([
                    'status' => 'completed',
                    'output_text' => '{not-valid-json',
                ], 200),
        ]);

        $rateRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'women_clothing',
            'supplier_description' => 'Cotton Kurti',
        ]);
        $rateRes->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertSee('rate limit', false);

        $refusalRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Printed bedsheet',
        ]);
        $refusalRes->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertSee('declined', false);

        $incompleteRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Printed bedsheet',
        ]);
        $incompleteRes->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertSee('incomplete', false);

        $invalidJsonRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Printed bedsheet',
        ]);
        $invalidJsonRes->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertSee('invalid JSON', false);
    }

    public function test_section_regeneration_preserves_manually_edited_fields(): void
    {
        $existingDraft = [];
        foreach (AiProductSchemaRegistry::csvHeaders('bedsheets') as $key) {
            $existingDraft[$key] = '';
        }
        $existingDraft['name'] = 'Manually Customized Royal Bedsheet Title';
        $existingDraft['slug'] = 'manually-customized-royal-bedsheet-title';
        $existingDraft['brand'] = 'Dhansree';
        $existingDraft['card_shape'] = 'PORTRAIT';
        $existingDraft['spec_fabric'] = 'Manually Edited Cotton';
        $existingDraft['seo_title'] = 'Old SEO Title';
        $existingDraft['seo_description'] = 'Old SEO Desc';

        $aiRefreshed = $existingDraft;
        $aiRefreshed['name'] = 'AI Should Not Overwrite Name';
        $aiRefreshed['spec_fabric'] = 'AI Should Not Overwrite Spec';
        $aiRefreshed['seo_title'] = 'Refreshed King Bedsheet SEO Title | Dhansree';
        $aiRefreshed['seo_description'] = 'Refreshed SEO description matching edited product details cleanly.';

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'status' => 'completed',
                'output_text' => json_encode($aiRefreshed, JSON_THROW_ON_ERROR),
            ], 200),
        ]);

        $res = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Cotton bedsheet',
            'target_section' => 'seo',
            'existing_draft' => $existingDraft,
        ]);

        $res->assertOk()->assertJsonPath('success', true);
        $product = $res->json('product');
        $this->assertSame('Manually Customized Royal Bedsheet Title', $product['name']);
        $this->assertSame('Manually Edited Cotton', $product['spec_fabric']);
        $this->assertSame('Refreshed King Bedsheet SEO Title | Dhansree', $product['seo_title']);
        $this->assertSame('Refreshed SEO description matching edited product details cleanly.', $product['seo_description']);
    }

    public function test_gemini_provider_ui_badge_hides_key_and_generates_women_clothing_with_multiple_images(): void
    {
        Config::set('services.ai_generator.provider', 'gemini');
        Config::set('services.gemini.api_key', 'AQ.test-gemini-secret-never-expose');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        Config::set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        Category::firstOrCreate(
            ['slug' => 'anarkali-kurta-sets'],
            ['name' => 'Anarkali Kurta Sets', 'is_visible' => true]
        );

        $adminRes = $this->asAdmin()->get(route('admin.ai-generator.index'));
        $adminRes->assertOk()
            ->assertSee('Provider: Google Gemini')
            ->assertSee('gemini-3.5-flash-lite')
            ->assertSee('GEMINI_API_KEY Ready')
            ->assertDontSee('AQ.test-gemini-secret-never-expose');

        $img1 = $this->createFakeImage('gemini-front.jpg', 500, 700);
        $img2 = $this->createFakeImage('gemini-back.jpg', 500, 700);

        $stageRes = $this->asAdmin()->postJson(route('admin.ai-generator.images.store'), [
            'batch_token' => 'test-batch-gemini-001',
            'images' => [$img1, $img2],
        ]);
        $stageRes->assertOk();
        $stagedImages = $stageRes->json('images');

        $expectedProduct = [
            'name' => 'Bandhani Printed Cotton Anarkali Kurta Set with Dupatta',
            'slug' => 'bandhani-printed-cotton-anarkali-kurta-set',
            'category_slug' => 'anarkali-kurta-sets',
            'brand' => 'Dhansree',
            'card_shape' => 'PORTRAIT',
            'hsn_code' => '',
            'gst_rate_bps' => '',
            'estimated_weight_grams' => '',
            'short_description' => 'Bandhani printed cotton Anarkali kurta with pant and matching dupatta.',
            'description' => '<p>Bandhani printed cotton Anarkali kurta set.</p><ul><li>Includes matching pant and dupatta</li></ul>',
            'seo_title' => 'Bandhani Cotton Anarkali Kurta Set | Dhansree',
            'seo_description' => 'Shop Bandhani printed cotton Anarkali kurta set with dupatta at Dhansree.',
            'color_options' => 'Rani Pink',
            'size_options' => 'M, L, XL',
            'spec_fabric' => 'Cotton',
            'spec_style' => 'Anarkali Set',
            'spec_pattern' => 'Bandhani Print',
            'spec_neckline' => 'Round Neck',
            'spec_sleeves' => 'Three-Quarter Sleeves',
            'spec_bottom_type' => 'Pant',
            'spec_dupatta' => 'Printed Dupatta',
            'spec_color' => 'Rani Pink',
            'spec_occasion' => 'Festive Wear',
            'spec_wash_care' => '',
            'spec_country_of_origin' => '',
            'faq_1_question' => 'What pieces are included?',
            'faq_1_answer' => 'Kurta, pant, and dupatta are included.',
            'faq_2_question' => 'What fabric is used?',
            'faq_2_answer' => 'Supplier details state cotton fabric.',
            'faq_3_question' => 'Which sizes are available?',
            'faq_3_answer' => 'Sizes M, L, and XL are available.',
        ];

        $capturedRequest = null;
        Config::set('services.gemini.model', 'gemini-custom-env-model');

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-custom-env-model:generateContent' => function ($request) use (&$capturedRequest, $expectedProduct) {
                $capturedRequest = $request;
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['thought' => true, 'text' => '{"ignored":"thought"}'],
                                    ['text' => json_encode($expectedProduct, JSON_THROW_ON_ERROR)],
                                ],
                            ],
                            'finishReason' => 'STOP',
                        ],
                    ],
                ], 200);
            },
        ]);

        $genRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'women_clothing',
            'supplier_description' => 'Cotton Bandhani Anarkali set, Rani Pink, M L XL',
            'batch_token' => 'test-batch-gemini-001',
            'image_order' => [$stagedImages[0]['filename'], $stagedImages[1]['filename']],
            'optional' => [
                'hsn_code' => '6204',
                'gst_rate' => '5',
                'weight_grams' => '480',
            ],
        ]);

        $genRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('category', 'women_clothing')
            ->assertJsonPath('model', 'gemini-custom-env-model');

        $product = $genRes->json('product');
        $this->assertCount(31, $product);
        $this->assertSame('6204', $product['hsn_code']);
        $this->assertSame('500', $product['gst_rate_bps']);
        $this->assertSame('480', $product['estimated_weight_grams']);

        $this->assertNotNull($capturedRequest);
        $this->assertSame(['AQ.test-gemini-secret-never-expose'], $capturedRequest->header('x-goog-api-key'));
        $payload = $capturedRequest->data();
        $this->assertSame('application/json', $payload['generationConfig']['responseMimeType']);
        $this->assertFalse($payload['generationConfig']['responseJsonSchema']['additionalProperties']);
        $userParts = $payload['contents'][0]['parts'];
        $inlineImages = array_values(array_filter($userParts, fn($p) => isset($p['inlineData'])));
        $this->assertCount(2, $inlineImages);

        File::deleteDirectory(storage_path("app/ai-generator-tmp/{$this->admin->id}/test-batch-gemini-001"));
    }

    public function test_gemini_error_handling_quota_high_demand_safety_and_max_tokens(): void
    {
        Config::set('services.ai_generator.provider', 'gemini');
        Config::set('services.gemini.api_key', 'AQ.test-gemini-secret');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        Config::set('services.gemini.fallback_models', '');
        Config::set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::sequence()
                ->push(['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'message' => 'Free tier quota exceeded']], 429)
                ->push(['error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'High demand']], 503)
                ->push(['candidates' => [['finishReason' => 'SAFETY', 'content' => ['parts' => []]]]], 200)
                ->push(['candidates' => [['finishReason' => 'MAX_TOKENS', 'content' => ['parts' => [['text' => '{"name":"partial']]]]]], 200),
        ]);

        $quotaRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Cotton bedsheet',
        ]);
        $quotaRes->assertStatus(502)->assertJsonPath('success', false)->assertSee('quota', false);

        $demandRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Cotton bedsheet',
        ]);
        $demandRes->assertStatus(502)->assertJsonPath('success', false)->assertSee('high demand', false);

        $safetyRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Cotton bedsheet',
        ]);
        $safetyRes->assertStatus(502)->assertJsonPath('success', false)->assertSee('declined', false);

        $incompleteRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Cotton bedsheet',
        ]);
        $incompleteRes->assertStatus(502)->assertJsonPath('success', false)->assertSee('incomplete', false);
    }

    public function test_gemini_automatically_falls_back_on_transient_503_high_demand(): void
    {
        Config::set('services.ai_generator.provider', 'gemini');
        Config::set('services.gemini.api_key', 'AQ.test-gemini-secret');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        Config::set('services.gemini.fallback_models', 'gemini-3.1-flash-lite,gemini-3.6-flash');
        Config::set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        $bedsheetPayload = [];
        foreach (AiProductSchemaRegistry::csvHeaders('bedsheets') as $key) {
            $bedsheetPayload[$key] = '';
        }
        $bedsheetPayload['name'] = 'Floral Double Bedsheet Set';
        $bedsheetPayload['slug'] = 'floral-double-bedsheet-set';
        $bedsheetPayload['brand'] = 'Dhansree';
        $bedsheetPayload['card_shape'] = 'PORTRAIT';
        $bedsheetPayload['design_options'] = 'D1, D2';

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'Temporary high demand'],
            ], 503),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode($bedsheetPayload, JSON_THROW_ON_ERROR)],
                            ],
                        ],
                        'finishReason' => 'STOP',
                    ],
                ],
            ], 200),
        ]);

        $res = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Floral double bedsheet D1 D2',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('model', 'gemini-3.1-flash-lite')
            ->assertJsonPath('product.name', 'Floral Double Bedsheet Set');
    }

    public function test_rich_text_description_saves_bold_formatting_for_storefront_and_admin_edit_without_xss(): void
    {
        $cat = Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets'],
            ['name' => 'Jaipuri Bedsheets', 'is_visible' => true]
        );

        $draft = [];
        foreach (AiProductSchemaRegistry::csvHeaders('bedsheets') as $key) {
            $draft[$key] = '';
        }
        $draft['name'] = 'Traditional Blue Medallion Double Bedsheet';
        $draft['slug'] = 'traditional-blue-medallion-bedsheet-' . uniqid();
        $draft['category_slug'] = 'jaipuri-bedsheets';
        $draft['brand'] = 'Dhansree';
        $draft['card_shape'] = 'PORTRAIT';
        $draft['description'] = '<p>Enhance your bedroom with this <strong>Traditional Blue Bedsheet</strong>.</p><ul><li><strong>Fabric:</strong> Cotton</li></ul><script>alert("xss")</script>';

        $saveRes = $this->asAdmin()->postJson(route('admin.ai-generator.save-draft'), [
            'category' => 'bedsheets',
            'product' => $draft,
            'optional' => [
                'selling_price' => '999',
                'mrp' => '1599',
            ],
            'learn_from_edits' => true,
        ]);

        $saveRes->assertOk()->assertJsonPath('success', true);
        $product = Product::find($saveRes->json('product_id'));
        $this->assertNotNull($product);
        $this->assertStringContainsString('<strong>Traditional Blue Bedsheet</strong>', (string) $product->description);
        $this->assertStringNotContainsString('<script>', (string) $product->description);

        // Storefront renders sanitized bold formatting while keeping legacy plain text compatible
        $renderedRich = AiProductSchemaRegistry::renderSafeDescriptionForStorefront($product->description);
        $this->assertStringContainsString('<strong>Traditional Blue Bedsheet</strong>', $renderedRich);
        $this->assertStringNotContainsString('<script>', $renderedRich);

        $renderedLegacy = AiProductSchemaRegistry::renderSafeDescriptionForStorefront("Line 1\nLine 2 <note>");
        $this->assertStringContainsString('Line 1<br />', $renderedLegacy);
        $this->assertStringContainsString('&lt;note&gt;', $renderedLegacy);

        // Publish temporarily to verify live storefront PDP renders bold tags unescaped
        $product->update(['status' => ProductStatus::ACTIVE, 'published_at' => now()]);
        $pdpRes = $this->get('/product/' . $product->slug);
        $pdpRes->assertOk()
            ->assertSee('<strong>Traditional Blue Bedsheet</strong>', false)
            ->assertDontSee('<script>alert("xss")</script>', false);

        // Admin AI generator & product edit pages include visual rich text editor helpers
        $this->asAdmin()->get(route('admin.ai-generator.index'))
            ->assertOk()
            ->assertSee('DhansreeRichEditor')
            ->assertSee('Learn from My Edits');

        $this->asAdmin()->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('DhansreeRichEditor')
            ->assertSee('richEditDesc');

        // Updating product via Admin Product Edit syncs refined title & description back into learning memory
        $this->asAdmin()->put(route('admin.products.update', $product), [
            'name' => 'Refined Blue Medallion Double Bedsheet Set',
            'slug' => $product->slug,
            'category_id' => $cat->id,
            'description' => '<p>Updated <strong>Handcrafted Medallion</strong> cotton bedsheet.</p>',
        ])->assertRedirect(route('admin.products.edit', $product));

        $syncedExample = \App\Models\AiListingLearningExample::where('product_id', $product->id)->first();
        $this->assertNotNull($syncedExample);
        $this->assertSame('Refined Blue Medallion Double Bedsheet Set', $syncedExample->product_title);
        $this->assertStringContainsString('<strong>Handcrafted Medallion</strong>', $syncedExample->approved_output_json['description']);
    }

    public function test_learning_memory_captures_admin_edits_and_injects_them_into_next_gemini_prompt(): void
    {
        Config::set('services.ai_generator.provider', 'gemini');
        Config::set('services.gemini.api_key', 'AQ.test-gemini-secret');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        Config::set('services.gemini.fallback_models', '');
        Config::set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        $initial = [];
        $edited = [];
        foreach (AiProductSchemaRegistry::csvHeaders('bedsheets') as $key) {
            $initial[$key] = '';
            $edited[$key] = '';
        }
        $initial['name'] = 'Dhansree Generic Blue Bedsheet';
        $initial['slug'] = 'dhansree-generic-blue-bedsheet';
        $initial['brand'] = 'Dhansree';
        $initial['card_shape'] = 'PORTRAIT';
        $initial['description'] = '<p>Basic bedsheet description.</p>';

        $edited = $initial;
        $edited['name'] = 'Royal Indigo Mandala Cotton Double Bedsheet with 2 Pillow Covers | Dhansree';
        $edited['slug'] = 'royal-indigo-mandala-cotton-double-bedsheet';
        $edited['description'] = '<p>Elevate your bedroom with <strong>Royal Indigo Mandala</strong> craft.</p><ul><li><strong>Set Includes:</strong> 1 Double Bedsheet &amp; 2 Pillow Covers</li></ul>';

        // 1. Admin clicks "Learn from My Edits"
        $learnRes = $this->asAdmin()->postJson(route('admin.ai-generator.learning.store'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Blue mandala cotton bedsheet with 2 pillow covers',
            'initial_product' => $initial,
            'product' => $edited,
        ]);

        $learnRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('counts.bedsheets', 1);

        $exampleId = (int) $learnRes->json('example_id');
        $example = \App\Models\AiListingLearningExample::find($exampleId);
        $this->assertNotNull($example);
        $this->assertContains('name', $example->edited_fields_summary['edited_fields']);
        $this->assertContains('description', $example->edited_fields_summary['edited_fields']);
        $this->assertTrue($example->edited_fields_summary['description_changed']);

        // 2. Pin the example
        $this->asAdmin()->postJson(route('admin.ai-generator.learning.toggle-pin', $exampleId))
            ->assertOk()
            ->assertJsonPath('is_pinned', true);

        // 3. Next generation for 'bedsheets' must inject the learned preference into Gemini prompt
        $capturedPayload = null;
        $nextBedsheet = $edited;
        $nextBedsheet['name'] = 'Maroon Sanganeri Floral Double Bedsheet with 2 Pillow Covers | Dhansree';
        $nextBedsheet['slug'] = 'maroon-sanganeri-floral-double-bedsheet';

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => function ($request) use (&$capturedPayload, $nextBedsheet) {
                $capturedPayload = $request->data();
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => json_encode($nextBedsheet, JSON_THROW_ON_ERROR)],
                                ],
                            ],
                            'finishReason' => 'STOP',
                        ],
                    ],
                ], 200);
            },
        ]);

        $genRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'bedsheets',
            'supplier_description' => 'Maroon floral double bedsheet with 2 pillow covers',
        ]);

        $genRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('learned_examples_count', 1);

        $promptSent = (string) ($capturedPayload['contents'][0]['parts'][0]['text'] ?? '');
        $this->assertStringContainsString('ADMIN STYLE & LEARNING MEMORY', $promptSent);
        $this->assertStringContainsString('Royal Indigo Mandala Cotton Double Bedsheet with 2 Pillow Covers | Dhansree', $promptSent);
        $this->assertStringContainsString('Admin Title Preference Correction', $promptSent);

        // 4. Delete learned example cleans up cleanly
        $this->asAdmin()->deleteJson(route('admin.ai-generator.learning.destroy', $exampleId))
            ->assertOk()
            ->assertJsonPath('counts.bedsheets', 0);
    }

    public function test_combined_gemini_generates_marketplace_fields_and_saves_to_product_attributes(): void
    {
        Config::set('services.ai_generator.provider', 'gemini');
        Config::set('services.gemini.api_key', 'AIzaSyTestCombinedMktKey');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');

        Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true]
        );

        $productPayload = array_fill_keys(AiProductSchemaRegistry::csvHeaders('women_clothing'), '');
        $productPayload['name'] = 'Jaipur Block Print Cotton Kurta Pant & Dupatta Set | Dhansree';
        $productPayload['slug'] = 'jaipur-block-print-cotton-kurta-set-' . uniqid();
        $productPayload['category_slug'] = 'women-suit-set';
        $productPayload['brand'] = 'Dhansree';
        $productPayload['card_shape'] = 'PORTRAIT';
        $productPayload['color_options'] = 'Pink';
        $productPayload['size_options'] = 'M, L, XL';
        $productPayload['short_description'] = 'Cotton kurta set with pant and matching dupatta.';
        $productPayload['description'] = '<p>Handcrafted cotton kurta set with matching pant and dupatta.</p>';
        $productPayload['seo_title'] = 'Jaipur Cotton Kurta Set | Dhansree';
        $productPayload['seo_description'] = 'Shop Jaipur cotton kurta set online at Dhansree.';
        $productPayload['spec_fabric'] = 'Cotton';

        $marketplacePayload = [
            'marketplace_generic_name' => 'Kurti With Dupatta & Bottomwear',
            'package_contents' => '1 Kurta, 1 Pant, 1 Dupatta',
            'net_quantity' => 'Single',
            'ideal_for' => 'Women',
            'marketplace_keywords' => 'cotton kurta set::jaipuri kurta pant dupatta::women ethnic suit set',
            'marketplace_key_features' => 'Pure Cotton Comfort::Calf Length Straight Kurta::Includes Matching Dupatta',
            'kurta_length' => 'Calf Length',
            'stitch_type' => 'Stitched',
            'sleeve_styling' => 'Regular',
            'ornamentation' => 'Not Applicable',
            'set_type' => 'Kurta with Dupatta and Bottomwear',
            'bottom_fabric' => 'Cotton',
            'dupatta_fabric' => 'Cotton',
            'bottom_color' => 'Pink',
            'dupatta_color' => 'Pink',
            'amazon_sleeve_length' => '3/4 Sleeve',
            'amazon_sleeve_type' => 'Bell Sleeve',
            'amazon_neck_style' => 'V Neck',
            'amazon_embellishment_feature' => 'Mirror Work',
            'amazon_number_of_packs' => '1',
            'amazon_chest_size' => '',
        ];

        $capturedPayload = null;
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => function ($request) use (&$capturedPayload, $productPayload, $marketplacePayload) {
                $capturedPayload = $request->data();
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => json_encode([
                                        'product' => $productPayload,
                                        'marketplace' => $marketplacePayload,
                                    ], JSON_THROW_ON_ERROR)],
                                ],
                            ],
                            'finishReason' => 'STOP',
                        ],
                    ],
                ], 200);
            },
        ]);

        $genRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'women_clothing',
            'supplier_description' => 'Jaipur cotton printed kurta with pant and dupatta, sizes M L XL',
        ]);

        $genRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('marketplace.kurta_length', 'Calf Length')
            ->assertJsonPath('marketplace.amazon_neck_style', 'V Neck')
            ->assertJsonPath('marketplace.package_contents', '1 Kurta, 1 Pant, 1 Dupatta');

        // Schema sent to Gemini must request both `product` and `marketplace` objects
        $schemaProps = $capturedPayload['generationConfig']['responseJsonSchema']['properties'] ?? [];
        $this->assertArrayHasKey('product', $schemaProps);
        $this->assertArrayHasKey('marketplace', $schemaProps);

        // Save Draft and verify marketplace attributes persist as ProductAttribute rows
        $saveRes = $this->asAdmin()->postJson(route('admin.ai-generator.save-draft'), [
            'category' => 'women_clothing',
            'product' => $productPayload,
            'marketplace' => $marketplacePayload,
            'optional' => ['selling_price' => '1299', 'mrp' => '1999', 'sku' => 'DS-MKT-101'],
        ]);

        $saveRes->assertOk()->assertJsonPath('success', true);
        $savedId = (int) $saveRes->json('product_id');
        $savedProduct = Product::with('productAttributes')->findOrFail($savedId);
        $attrMap = $savedProduct->productAttributes->pluck('value', 'label');

        $this->assertSame('1 Kurta, 1 Pant, 1 Dupatta', $attrMap->get('Package Contents'));
        $this->assertSame('Calf Length', $attrMap->get('Kurta Length'));
        $this->assertSame('Stitched', $attrMap->get('Stitch Type'));
        $this->assertSame('V Neck', $attrMap->get('Neck Style'));
        $this->assertSame('Mirror Work', $attrMap->get('Embellishment Feature'));
        $this->assertSame('3/4 Sleeve', $attrMap->get('Sleeve Length Description'));
        $this->assertSame('Bell Sleeve', $attrMap->get('Sleeve Type'));
        $this->assertSame('1', $attrMap->get('Number of Packs'));
        $this->assertSame('cotton kurta set::jaipuri kurta pant dupatta::women ethnic suit set', $attrMap->get('Search Keywords'));
    }

    public function test_save_draft_handles_long_marketplace_key_features_without_truncation_error(): void
    {
        $longKeyFeatures = 'Traditional royal elephant motif design::Includes 1 double bedsheet with 2 pillow covers::Measures 90 x 108 inches for spacious king/double coverage::Soft 144 TC cotton fabric ideal for all seasons';
        $longKeywords = 'Bedsheet::Double Bedsheet::Elephant Print Bedsheet::Pink Bedsheet::Dhansree Bedsheet::Jaipur Cotton Double Bedsheet With Pillow Covers';

        $saveRes = $this->asAdmin()->postJson(route('admin.ai-generator.save-draft'), [
            'category' => 'bedsheets',
            'product' => [
                'name' => 'Dhansree Traditional Pink Royal Elephant Motif Double Bedsheet Set',
                'slug' => 'dhansree-traditional-pink-royal-elephant-motif-double-bedsheet-' . uniqid(),
                'category_slug' => 'jaipuri-bedsheets',
                'brand' => 'Dhansree',
                'card_shape' => 'PORTRAIT',
                'hsn_code' => '63022190',
                'gst_rate_bps' => '500',
                'estimated_weight_grams' => '950',
                'short_description' => 'Traditional pink royal elephant motif double bedsheet with two matching pillow covers.',
                'description' => '<p>Traditional pink royal elephant motif double bedsheet.</p>',
                'seo_title' => 'Dhansree Traditional Pink Royal Elephant Motif Double Bedsheet',
                'seo_description' => 'Shop Dhansree traditional pink royal elephant motif double bedsheet set.',
                'design_options' => 'Pink',
                'size_options' => '90 x 108 Inches',
                'spec_fabric' => 'Cotton',
                'spec_craft_print' => 'Royal Elephant Motif Print',
                'spec_bedsheet_size' => '90 x 108 inches',
                'spec_bedsheet_type' => 'Flat Bedsheet',
                'spec_pillow_covers' => '2 Pillow Covers',
                'spec_set_includes' => '1 Double Bedsheet, 2 Pillow Covers',
                'spec_usage' => 'Bedroom bedding',
                'spec_wash_care' => 'Simple Hand Wash',
                'spec_country_of_origin' => 'India',
                'faq_1_question' => str_repeat('What are the exact fabric, washing care instructions, dimensions, and package contents included in this royal elephant motif cotton double bedsheet set? ', 2),
                'faq_1_answer' => '1 Double Bedsheet (90 x 108 inches) and 2 Pillow Covers.',
                'faq_2_question' => '',
                'faq_2_answer' => '',
                'faq_3_question' => '',
                'faq_3_answer' => '',
            ],
            'marketplace' => [
                'marketplace_keywords' => $longKeywords,
                'marketplace_key_features' => $longKeyFeatures,
                'bedsheet_variation' => 'Double',
                'bedsheet_dimensions_inches' => '90*108-(Double)',
                'thread_count' => '144',
                'ideal_season' => 'All Season',
            ],
            'optional' => [
                'selling_price' => '799',
                'mrp' => '1299',
                'sku' => '',
            ],
        ]);

        $saveRes->assertOk()->assertJsonPath('success', true);
        $productId = (int) $saveRes->json('product_id');
        $saved = Product::with(['productAttributes', 'faqEntries'])->findOrFail($productId);
        $attrMap = $saved->productAttributes->pluck('value', 'label');

        $this->assertSame($longKeyFeatures, $attrMap->get('Key Features'));
        $this->assertSame($longKeywords, $attrMap->get('Search Keywords'));
        $this->assertLessThanOrEqual(200, mb_strlen($saved->faqEntries->first()->question));
    }
}
