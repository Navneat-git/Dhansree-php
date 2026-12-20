<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Services\Catalog\AiProductSchemaRegistry;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JewellerySectionTest extends TestCase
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
            'email' => 'jewellery_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Jewellery Admin',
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

    private function asGuest()
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        app('auth')->forgetGuards();
        return $this;
    }

    private function createFakeImage(string $filename, int $w = 400, int $h = 400): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, 180, 140, 50);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        ob_start();
        imagejpeg($im, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($im);

        return UploadedFile::fake()->createWithContent($filename, (string) $bytes);
    }

    public function test_jewellery_section_is_hidden_from_guests_by_default_but_previewable_by_admin(): void
    {
        $settings = StoreSettings::firstOrCreate(['id' => 1]);
        $settings->update(['jewellery_section_enabled' => false]);

        $kundan = Category::where('slug', 'kundan-jewellery')->first();
        $this->assertNotNull($kundan, 'kundan-jewellery category should exist from migration');

        $product = Product::updateOrCreate(
            ['slug' => 'royal-kundan-pearl-choker-test-' . uniqid()],
            [
                'category_id' => $kundan->id,
                'name' => 'Royal Kundan Pearl Choker Imitation Set',
                'status' => ProductStatus::ACTIVE,
                'published_at' => now(),
            ]
        );
        ProductVariant::updateOrCreate(
            ['sku' => 'JWL-TEST-001-' . uniqid()],
            [
                'product_id' => $product->id,
                'price_paise' => 149900,
                'mrp_paise' => 249900,
                'option_signature' => 'default',
                'position' => 0,
            ]
        );

        // Guest should get 404 on /jewellery, /kundan-jewellery, AND individual jewelry product page
        $this->asGuest()->get('/jewellery')->assertNotFound();
        $this->asGuest()->get('/jewellery/kundan-jewellery')->assertNotFound();
        $this->asGuest()->get('/kundan-jewellery')->assertNotFound();
        $this->asGuest()->get('/product/' . $product->slug)->assertNotFound();

        // Guest homepage and search/catalogue/sitemap/robots must NOT leak or allow crawling hidden jewellery pages
        $homeRes = $this->asGuest()->get('/');
        $homeRes->assertOk()
            ->assertDontSee('id="jewellery-spotlight"', false)
            ->assertDontSee('Explore Jewellery Boutique');

        $this->asGuest()->get('/search?q=' . urlencode('Royal Kundan Pearl Choker Imitation Set'))
            ->assertOk()
            ->assertDontSee($product->slug);

        $this->asGuest()->get('/catalogue')
            ->assertOk()
            ->assertDontSee($product->slug);

        $this->asGuest()->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('/jewellery')
            ->assertDontSee('/kundan-jewellery')
            ->assertDontSee($product->slug);

        $this->assertFileDoesNotExist(public_path('robots.txt'));

        $this->asGuest()->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /jewellery')
            ->assertSee('Disallow: /kundan-jewellery');

        // Logged-in Admin can preview /jewellery & jewelry product with strict noindex, nofollow + X-Robots-Tag header
        $adminPreview = $this->asAdmin()->get('/jewellery');
        $adminPreview->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Admin Preview Only')
            ->assertSee($product->name)
            ->assertSee('Kundan Jewellery')
            ->assertSee('American Diamond Necklace Set')
            ->assertSee('Ladies Necklace Set')
            ->assertSee('Ladies Earrings')
            ->assertSee('Ladies Mangalsutra')
            ->assertSee('Ladies Necklace')
            ->assertSee('Ladies Choker Set')
            ->assertSee('Ladies Bangles')
            ->assertSee('Ladies Finger Ring')
            ->assertSee('Ladies Pendant Set')
            ->assertSee('Ladies Neck Chain');

        $this->asAdmin()->get('/product/' . $product->slug)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_admin_can_make_jewellery_section_live_and_hide_it_again_via_store_settings(): void
    {
        $settings = StoreSettings::firstOrCreate(['id' => 1]);
        $settings->update(['jewellery_section_enabled' => false]);

        $adCat = Category::where('slug', 'american-diamond-necklace-set')->firstOrFail();
        $product = Product::updateOrCreate(
            ['slug' => 'sparkling-ad-cocktail-necklace-test-' . uniqid()],
            [
                'category_id' => $adCat->id,
                'name' => 'Sparkling American Diamond Cocktail Necklace Set',
                'status' => ProductStatus::ACTIVE,
                'published_at' => now(),
            ]
        );
        ProductVariant::updateOrCreate(
            ['sku' => 'JWL-AD-001-' . uniqid()],
            [
                'product_id' => $product->id,
                'price_paise' => 199900,
                'mrp_paise' => 349900,
                'option_signature' => 'default',
                'position' => 0,
            ]
        );

        // Admin flips Make Live ON via Settings update
        $enableRes = $this->asAdmin()->put(route('admin.settings.update'), [
            'section' => 'general',
            'store_name' => $settings->store_name ?? 'Dhansree Trends',
            'support_email' => $settings->support_email ?? 'info@dhansree.com',
            'support_phone' => $settings->support_phone ?? '+919887776777',
            'jewellery_section_enabled' => '1',
        ]);
        $enableRes->assertRedirect();
        $this->assertTrue(StoreSettings::current()->fresh()->isJewelleryEnabled());

        // Guest can now browse /jewellery, subcategory, and product pages without Admin Preview or noindex
        $guestJewellery = $this->asGuest()->get('/jewellery');
        $guestJewellery->assertOk()
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('noindex, nofollow')
            ->assertSee($product->name)
            ->assertDontSee('Admin Preview Only');

        $this->asGuest()->get('/jewellery/american-diamond-necklace-set')
            ->assertOk()
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('noindex, nofollow')
            ->assertSee($product->name);

        $this->asGuest()->get('/product/' . $product->slug)
            ->assertOk()
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('noindex, nofollow');

        $this->asGuest()->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('/jewellery')
            ->assertSee($product->slug);

        $this->asGuest()->get('/robots.txt')
            ->assertOk()
            ->assertDontSee('Disallow: /jewellery');

        // Homepage now reveals Jewellery nav link + JEWELLERY_SPOTLIGHT
        $this->asGuest()->get('/')
            ->assertOk()
            ->assertSee('id="jewellery-spotlight"', false)
            ->assertSee('Explore Jewellery Atelier');

        // Turning it off again immediately returns 404 for guests
        $this->asAdmin()->put(route('admin.settings.update'), [
            'section' => 'general',
            'store_name' => $settings->store_name ?? 'Dhansree Trends',
            'support_email' => $settings->support_email ?? 'info@dhansree.com',
            'support_phone' => $settings->support_phone ?? '+919887776777',
        ])->assertRedirect();

        $this->assertFalse(StoreSettings::current()->fresh()->isJewelleryEnabled());
        $this->asGuest()->get('/jewellery')->assertNotFound();
    }

    public function test_ai_product_generator_supports_imitation_jewellery_schema_template_and_save_draft(): void
    {
        Config::set('services.ai_generator.provider', 'openai');
        Config::set('services.openai.api_key', 'sk-test-jewel-secret');
        Config::set('services.openai.model', 'gpt-6.2-sol');
        Config::set('services.openai.timeout', 120);
        Config::set('services.openai.responses_url', 'https://api.openai.com/v1/responses');

        $this->assertSame('jewellery', AiProductSchemaRegistry::normalizeCategory('jewellery'));
        $headers = AiProductSchemaRegistry::csvHeaders('jewellery');
        $this->assertCount(30, $headers);
        $this->assertContains('spec_jewellery_type', $headers);
        $this->assertContains('spec_plating', $headers);

        // Template CSV download
        $tplRes = $this->asAdmin()->get(route('admin.products.ai-template', ['type' => 'jewellery']));
        $tplRes->assertOk();
        $tplCsv = $tplRes->streamedContent();
        $this->assertStringContainsString('spec_jewellery_type', $tplCsv);

        // AI Generator UI includes Jewellery category
        $this->asAdmin()->get(route('admin.ai-generator.index'))
            ->assertOk()
            ->assertSee('Imitation Jewellery');

        $img = $this->createFakeImage('kundan-choker.jpg');
        $stageRes = $this->asAdmin()->postJson(route('admin.ai-generator.images.store'), [
            'batch_token' => 'test-batch-jewel-001',
            'images' => [$img],
        ]);
        $stageRes->assertOk();
        $filename = $stageRes->json('images.0.filename');

        $productPayload = [
            'name' => 'Maharani Kundan Pearl Bridal Choker Necklace Earrings Set',
            'slug' => 'maharani-kundan-pearl-bridal-choker-set-' . uniqid(),
            'category_slug' => 'ladies-choker-set',
            'brand' => 'Dhansree',
            'card_shape' => 'SQUARE',
            'hsn_code' => '',
            'gst_rate_bps' => '',
            'estimated_weight_grams' => '',
            'short_description' => 'Handcrafted bridal Kundan and pearl imitation choker necklace with matching earrings.',
            'description' => '<p>Artificial bridal Kundan choker set crafted on skin-friendly brass alloy with 24K matte gold plating and faux pearl drops.</p><ul><li>Nickel-free brass alloy base</li><li>Adjustable dori tassel closure</li></ul>',
            'seo_title' => 'Maharani Kundan Bridal Choker Set | Dhansree',
            'seo_description' => 'Shop bridal Kundan imitation choker necklace set with earrings at Dhansree.',
            'color_options' => 'Gold & Pearl',
            'size_options' => 'Free Size (Adjustable)',
            'spec_jewellery_type' => 'Bridal Kundan Choker Necklace Set',
            'spec_base_metal' => 'Brass & Copper Alloy (Nickel-Free)',
            'spec_plating' => '24K Matte Gold Plated',
            'spec_stone_type' => 'Kundan & Faux Pearl',
            'spec_closure_type' => 'Adjustable Dori & Push Back',
            'spec_color' => 'Gold, Ivory Pearl',
            'spec_occasion' => 'Wedding, Bridal, Sangeet, Festive',
            'spec_ideal_for' => 'Women & Brides',
            'spec_care_instructions' => 'Keep away from water and perfume; wipe with soft dry cloth.',
            'spec_country_of_origin' => 'India',
            'faq_1_question' => 'Is this real gold?',
            'faq_1_answer' => 'No, this is handcrafted artificial imitation jewellery made from brass alloy with matte gold plating.',
            'faq_2_question' => 'Are earrings included?',
            'faq_2_answer' => 'Yes, matching Kundan jhumka/stud earrings are included in the set.',
            'faq_3_question' => 'Is the necklace length adjustable?',
            'faq_3_answer' => 'Yes, it comes with a braided adjustable dori tie.',
        ];

        $marketplacePayload = [
            'marketplace_generic_name' => 'Artificial Choker Necklace Set',
            'package_contents' => '1 Choker Necklace, 1 Pair Earrings',
            'net_quantity' => '1 Set',
            'ideal_for' => 'Women',
            'marketplace_keywords' => 'Kundan Choker Set::Bridal Imitation Jewellery::Artificial Necklace Set',
            'marketplace_key_features' => 'Handcrafted Kundan work::Skin-friendly nickel-free alloy::Includes matching earrings',
            'jewellery_base_material' => 'Brass Alloy',
            'jewellery_plating' => 'Gold Plated',
            'jewellery_stone_type' => 'Kundan',
            'jewellery_clasp_type' => 'Drawstring',
            'jewellery_trend_look' => 'Bridal',
        ];

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'id' => 'resp_jewel_1',
                'status' => 'completed',
                'output_text' => json_encode([
                    'product' => $productPayload,
                    'marketplace' => $marketplacePayload,
                ], JSON_THROW_ON_ERROR),
            ], 200),
        ]);

        $genRes = $this->asAdmin()->postJson(route('admin.ai-generator.generate'), [
            'category' => 'jewellery',
            'supplier_description' => 'Bridal Kundan pearl choker set imitation alloy gold polish',
            'batch_token' => 'test-batch-jewel-001',
            'image_order' => [$filename],
        ]);

        $genRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('category', 'jewellery');

        $saveRes = $this->asAdmin()->postJson(route('admin.ai-generator.save-draft'), [
            'category' => 'jewellery',
            'product' => $genRes->json('product'),
            'marketplace' => $genRes->json('marketplace'),
            'batch_token' => 'test-batch-jewel-001',
            'image_order' => [$filename],
            'optional' => [
                'selling_price' => 1299,
                'mrp' => 2499,
                'sku' => 'DS-JWL-CHOKER-01',
            ],
        ]);

        $saveRes->assertOk()->assertJsonPath('success', true);
        $productId = (int) $saveRes->json('product_id');

        $created = Product::with(['category', 'options.values', 'productAttributes', 'images'])->findOrFail($productId);
        $this->assertSame(ProductStatus::DRAFT, $created->status);
        $this->assertSame('ladies-choker-set', $created->category?->slug);
        $this->assertSame('7117', $created->hsn_code);
        $this->assertSame(300, (int) $created->gst_rate_bps);
        $this->assertTrue($created->options->contains(fn($opt) => $opt->name === 'Color'));
        $this->assertTrue($created->productAttributes->contains(fn($attr) => $attr->label === 'Base Material' && str_contains($attr->value, 'Brass')));
        $this->assertGreaterThanOrEqual(1, $created->images->count());

        File::deleteDirectory(storage_path("app/ai-generator-tmp/{$this->admin->id}/test-batch-jewel-001"));
    }
}
