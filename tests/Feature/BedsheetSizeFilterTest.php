<?php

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
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BedsheetSizeFilterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_store_settings_returns_default_bedsheet_sizes_including_120x120_and_100x108(): void
    {
        $settings = StoreSettings::current();
        $sizes = $settings->getBedsheetSizes();

        $this->assertNotEmpty($sizes);
        $this->assertCount(3, $sizes);
        $this->assertEquals('120x120', $sizes[0]['key']);
        $this->assertStringContainsString('120" × 120"', $sizes[0]['label']);
        $this->assertEquals('100x108', $sizes[1]['key']);
        $this->assertStringContainsString('100" × 108"', $sizes[1]['label']);
        $this->assertEquals('100" × 108" (254 × 274 cm)', $sizes[1]['dimensions']);
        $this->assertEquals('90x100', $sizes[2]['key']);
    }

    public function test_jaipuri_bedsheets_storefront_renders_100x108_filter_pill_and_guide(): void
    {
        Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets'],
            ['name' => 'Jaipuri Bedsheets', 'is_visible' => true]
        );

        $expectedKingPrice = StoreSettings::current()->calculateDiscountedPrice(1299)['formatted_price'];

        $response = $this->get('/jaipuri-bedsheets');

        $response->assertStatus(200);
        $response->assertSee('Super Jumbo (120&quot; × 120&quot;)', false);
        $response->assertSee('King (100&quot; × 108&quot;)', false);
        $response->assertSee('Queen (90&quot; × 100&quot;)', false);
        $response->assertSee('Choose The Perfect Bedsheet For Your Mattress');
        $response->assertSee('120&quot; × 120&quot; (305 × 305 cm)', false);
        $response->assertSee('100&quot; × 108&quot; (254 × 274 cm)', false);
        $response->assertSee($expectedKingPrice);
    }

    public function test_admin_can_update_bedsheet_sizes_via_settings(): void
    {
        $superRole = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $admin = AdminUser::create([
            'email' => 'bedsheet_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Bedsheet Admin',
            'password_hash' => '$argon2id$v=19$m=19456,t=2,p=1$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $admin->roles()->attach($superRole->id);

        $customSizes = [
            [
                'key' => '120x120',
                'label' => 'Super Jumbo (120" × 120")',
                'badge' => 'Super Jumbo 120" × 120"',
                'dimensions' => '120" × 120" (305 × 305 cm)',
                'bed_size' => '7×7 ft Super King Bed',
                'mattress' => 'Up to 12 inches deep',
                'pillow_covers' => '18" × 27" (46 × 69 cm)',
            ],
            [
                'key' => 'custom_single',
                'label' => 'Single Diwan (60" × 90")',
                'badge' => 'Single 60" × 90"',
                'dimensions' => '60" × 90" (152 × 228 cm)',
                'bed_size' => 'Single Bed',
                'mattress' => 'Up to 6 inches deep',
                'pillow_covers' => '18" × 27" (46 × 69 cm)',
            ],
        ];

        $response = $this->actingAs($admin, 'admin')->put('/admin/settings', [
            'section' => 'payments_shipping',
            'bedsheet_sizes' => json_encode($customSizes),
            'bedsheet_shipping_fee_rupees' => 160,
        ]);

        $response->assertRedirect();

        $fresh = StoreSettings::find(1);
        $this->assertCount(2, $fresh->getBedsheetSizes());
        $this->assertEquals('custom_single', $fresh->getBedsheetSizes()[1]['key']);
    }

    public function test_bedsheet_listing_page_displays_discounted_price_matching_detail_page(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets'],
            ['name' => 'Jaipuri Bedsheets', 'is_visible' => true]
        );

        $bedsheet = Product::create([
            'name' => 'Premium Pure Cotton Super Jumbo Bedsheet (120 × 120 Inches)',
            'slug' => 'premium-pure-cotton-super-jumbo-bedsheet-120-120-' . uniqid(),
            'category_id' => $category->id,
            'card_shape' => 'PORTRAIT',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $variant = ProductVariant::create([
            'product_id' => $bedsheet->id,
            'sku' => 'DS-TEST-BED-' . uniqid(),
            'price_paise' => 159900,
            'mrp_paise' => 249900,
            'option_signature' => 'default',
            'position' => 0,
        ]);

        // Default coupon e.g. BFCM20 (20%) makes 1599 -> 1279
        $store = StoreSettings::current();
        $calc = $store->calculateDiscountedPrice(1599, 2499);
        $expectedFormattedPrice = $calc['formatted_price']; // e.g. ₹1,279
        $expectedDiscountPct = $calc['discount_percentage']; // e.g. 49

        // Listing page should display the discounted price (e.g. ₹1,279)
        $listingResponse = $this->get('/jaipuri-bedsheets');
        $listingResponse->assertStatus(200);
        $listingResponse->assertSee($expectedFormattedPrice);
        $listingResponse->assertSee("{$expectedDiscountPct}% OFF");

        // Detail page should display the exact same discounted price
        $detailResponse = $this->get("/product/{$bedsheet->slug}");
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee($expectedFormattedPrice);
        $detailResponse->assertSee("{$expectedDiscountPct}% OFF");
    }

    public function test_home_essentials_and_gadgets_products_do_not_show_on_bedsheet_page(): void
    {
        $homeEssentialsCat = Category::firstOrCreate(
            ['slug' => 'home-essentials'],
            ['name' => 'Home Essentials', 'is_visible' => true]
        );

        $rack = Product::create([
            'name' => '5 Layer Folding Clothes Storage Racks Maximize Closet Space',
            'slug' => '5-layer-folding-clothes-storage-racks-' . uniqid(),
            'category_id' => $homeEssentialsCat->id,
            'card_shape' => 'SQUARE',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        ProductVariant::create([
            'product_id' => $rack->id,
            'sku' => 'DS-RACK-' . uniqid(),
            'price_paise' => 47900,
            'mrp_paise' => 149900,
            'option_signature' => 'default',
            'position' => 0,
        ]);

        $this->assertFalse($rack->isBedsheet());

        // Bedsheet page should NOT contain Home Essentials products
        $response = $this->get('/jaipuri-bedsheets');
        $response->assertStatus(200);
        $response->assertDontSee($rack->name);
        $response->assertDontSee($rack->slug);
    }
}
