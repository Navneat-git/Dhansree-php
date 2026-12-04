<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\CouponType;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Services\Feeds\ProductFeedService;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductPricingAndDeactivationTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $rawSessionToken;

    protected function setUp(): void
    {
        parent::setUp();

        StoreSettings::clearCouponCache();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'pricing_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Pricing Admin',
            'password_hash' => '$argon2id$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);

        $this->admin->roles()->attach($role->id);
        $sessionData = AdminSessionManager::createSession($this->admin);
        $this->rawSessionToken = $sessionData['token'];
    }

    public function test_admin_create_product_page_renders_markup_and_default_coupon_auto_pricing(): void
    {
        Coupon::updateOrCreate(
            ['code' => 'TESTCOUP10'],
            [
                'description' => 'Test 10% OFF',
                'type' => CouponType::PERCENTAGE,
                'value' => 1000,
                'min_order_paise' => 0,
                'is_active' => true,
            ]
        );

        $store = StoreSettings::current();
        $store->update(['featured_coupon_code' => 'TESTCOUP10']);
        StoreSettings::clearCouponCache();

        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.products.create'));

        $response->assertStatus(200);
        $response->assertSee('Markup Multiplier');
        $response->assertSee('TESTCOUP10');
        $response->assertSee('10% OFF');
        $response->assertSee('Actual Selling Price');
        $response->assertSee('value="1.7"', false);
        $response->assertSee('defaultMrpAddon = 1200', false);

        // Verify round-trip storefront actual selling price formula:
        // Cost = 1000, Markup = 1.7 => target actual price = 1700.
        // With 10% default coupon, catalog price = round(1700 / 0.90) = 1889.
        $calc = $store->calculateDiscountedPrice(1889, 2200);
        $this->assertSame(1700.0, (float) $calc['discounted_price']);
        $this->assertSame(2200.0, (float) $calc['mrp']);
    }

    public function test_admin_can_create_product_with_calculated_cost_mrp_and_selling_price(): void
    {
        $womenCat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true, 'position' => 1]
        );

        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->post(route('admin.products.store'), [
                'name' => 'Test Floral Suit ' . Str::random(6),
                'category_id' => $womenCat->id,
                'cost_rupees' => 1000,
                'markup_multiplier' => 1.7,
                'mrp_rupees' => 2200,
                'price_rupees' => 1889,
                'initial_stock' => 10,
                'sku' => 'TEST-SUIT-' . strtoupper(Str::random(6)),
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $variant = ProductVariant::whereHas('product', fn ($q) => $q->where('category_id', $womenCat->id))
            ->latest('id')
            ->first();

        $this->assertNotNull($variant);
        $this->assertSame(100000, (int) $variant->cost_paise);
        $this->assertSame(220000, (int) $variant->mrp_paise);
        $this->assertSame(188900, (int) $variant->price_paise);
    }

    public function test_deactivation_migration_archives_home_essentials_and_smart_living_and_excludes_from_feeds(): void
    {
        $homeLifestyle = Category::firstOrCreate(
            ['slug' => 'home-and-lifestyle'],
            ['name' => 'Home & Lifestyle', 'is_visible' => true, 'position' => 1]
        );
        $homeEssentials = Category::firstOrCreate(
            ['slug' => 'home-essentials'],
            [
                'name' => 'Home Essentials',
                'parent_id' => $homeLifestyle->id,
                'is_visible' => true,
                'position' => 2,
            ]
        );
        $smartGadgets = Category::firstOrCreate(
            ['slug' => 'smart-gadgets'],
            ['name' => 'Smart Gadgets', 'is_visible' => true, 'position' => 3]
        );
        $womenSuitCat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'is_visible' => true, 'position' => 4]
        );

        $homeProd = Product::create([
            'name' => 'Test Home Essential Humidifier',
            'slug' => 'test-home-humidifier-' . Str::lower(Str::random(6)),
            'category_id' => $homeEssentials->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now('UTC'),
            'brand' => 'Dhansree',
            'version' => 0,
        ]);
        ProductVariant::create([
            'product_id' => $homeProd->id,
            'sku' => 'HOME-SKU-' . strtoupper(Str::random(6)),
            'price_paise' => 99900,
            'mrp_paise' => 199900,
            'weight_grams' => 300,
            'option_signature' => '',
            'position' => 0,
            'version' => 0,
        ]);

        $smartProd = Product::create([
            'name' => 'Test Smart Gadget Earbuds',
            'slug' => 'test-smart-earbuds-' . Str::lower(Str::random(6)),
            'category_id' => $smartGadgets->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now('UTC'),
            'brand' => 'Dhansree',
            'version' => 0,
        ]);
        ProductVariant::create([
            'product_id' => $smartProd->id,
            'sku' => 'SMART-SKU-' . strtoupper(Str::random(6)),
            'price_paise' => 129900,
            'mrp_paise' => 249900,
            'weight_grams' => 250,
            'option_signature' => '',
            'position' => 0,
            'version' => 0,
        ]);

        $suitProd = Product::create([
            'name' => 'Test Women Cotton Suit',
            'slug' => 'test-women-cotton-suit-' . Str::lower(Str::random(6)),
            'category_id' => $womenSuitCat->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now('UTC'),
            'brand' => 'Dhansree',
            'version' => 0,
        ]);
        ProductVariant::create([
            'product_id' => $suitProd->id,
            'sku' => 'SUIT-SKU-' . strtoupper(Str::random(6)),
            'price_paise' => 188900,
            'mrp_paise' => 220000,
            'weight_grams' => 500,
            'option_signature' => '',
            'position' => 0,
            'version' => 0,
        ]);

        $migration = require database_path('migrations/2026_12_04_191500_deactivate_home_essentials_and_smart_living_products.php');
        $migration->up();

        $homeProd->refresh();
        $smartProd->refresh();
        $suitProd->refresh();
        $homeEssentials->refresh();
        $smartGadgets->refresh();

        $this->assertSame(ProductStatus::ARCHIVED, $homeProd->status);
        $this->assertSame(ProductStatus::ARCHIVED, $smartProd->status);
        $this->assertSame(ProductStatus::ACTIVE, $suitProd->status);
        $this->assertFalse((bool) $homeEssentials->is_visible);
        $this->assertFalse((bool) $smartGadgets->is_visible);

        /** @var ProductFeedService $feedService */
        $feedService = app(ProductFeedService::class);
        $metaCsv = $feedService->generateMetaCatalogCsv(save: false);
        $googleCsv = $feedService->generateGoogleMerchantCsv(save: false);

        $this->assertStringContainsString($suitProd->name, $metaCsv);
        $this->assertStringContainsString($suitProd->name, $googleCsv);
        $this->assertStringNotContainsString($homeProd->name, $metaCsv);
        $this->assertStringNotContainsString($homeProd->name, $googleCsv);
        $this->assertStringNotContainsString($smartProd->name, $metaCsv);
        $this->assertStringNotContainsString($smartProd->name, $googleCsv);

        // Even if manually set back to ACTIVE, feeds must still exclude Home Essentials / Smart Living
        $homeProd->update(['status' => ProductStatus::ACTIVE, 'archived_at' => null]);
        $metaCsvAfter = $feedService->generateMetaCatalogCsv(save: false);
        $googleCsvAfter = $feedService->generateGoogleMerchantCsv(save: false);

        $this->assertStringNotContainsString($homeProd->name, $metaCsvAfter);
        $this->assertStringNotContainsString($homeProd->name, $googleCsvAfter);
    }
}
