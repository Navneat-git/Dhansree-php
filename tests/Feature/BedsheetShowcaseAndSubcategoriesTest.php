<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Services\Catalog\CategoryTreeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BedsheetShowcaseAndSubcategoriesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_bedsheet_subcategories_exist_in_admin_category_options(): void
    {
        $treeService = app(CategoryTreeService::class);
        $options = $treeService->toCategoryOptions();

        $labels = collect($options)->pluck('label')->all();
        $this->assertTrue(collect($labels)->contains(fn($l) => str_contains($l, 'Sanganeri Handblock Prints')));
        $this->assertTrue(collect($labels)->contains(fn($l) => str_contains($l, 'Bagru Motif Bedsheets')));
        $this->assertTrue(collect($labels)->contains(fn($l) => str_contains($l, 'Super Jumbo (120×120) Bedsheets')));
        $this->assertTrue(collect($labels)->contains(fn($l) => str_contains($l, 'King Size (100×108) Bedsheets')));
    }

    public function test_homepage_bedsheet_showcase_links_only_to_active_products_and_displays_1039(): void
    {
        \App\Models\Coupon::firstOrCreate(
            ['code' => 'JAIPUR20'],
            [
                'description' => 'Jaipur 20% Off',
                'type' => \App\Enums\CouponType::PERCENTAGE,
                'value' => 2000,
                'is_active' => true,
            ]
        );

        // In production, old mock bedsheets are DRAFT. Ensure test mirrors production.
        Product::where('slug', 'like', '%bedsheet%')->update(['status' => ProductStatus::DRAFT]);

        $rootCategory = Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets'],
            ['name' => 'Jaipuri Bedsheets', 'is_visible' => true]
        );

        // Create an active product
        $activeProd = Product::updateOrCreate(
            ['slug' => 'premium-pure-cotton-super-jumbo-bedsheet-set-120-120-inches-with-2-pillow-covers'],
            [
                'category_id' => $rootCategory->id,
                'name' => 'Premium Pure Cotton Super Jumbo Bedsheet Set 120x120',
                'status' => ProductStatus::ACTIVE,
                'published_at' => now(),
                'ranking' => 0,
            ]
        );
        ProductVariant::updateOrCreate(
            ['sku' => 'DS-120-ACT'],
            [
                'product_id' => $activeProd->id,
                'price_paise' => 159900,
                'mrp_paise' => 249900,
                'option_signature' => 'default',
                'position' => 0,
            ]
        );

        // Create a draft product (old mock)
        $draftProd = Product::updateOrCreate(
            ['slug' => 'jaipuri-bagru-crimson-maroon-cotton-bedsheet'],
            [
                'category_id' => $rootCategory->id,
                'name' => 'Jaipuri Bagru Crimson Maroon Cotton Bedsheet',
                'status' => ProductStatus::DRAFT,
            ]
        );
        ProductVariant::updateOrCreate(
            ['sku' => 'DS-BAGRU-DFT'],
            [
                'product_id' => $draftProd->id,
                'price_paise' => 79900,
                'mrp_paise' => 159900,
                'option_signature' => 'default',
                'position' => 0,
            ]
        );

        $response = $this->get('/');
        $response->assertStatus(200);

        // Active product must be present
        $response->assertSee('premium-pure-cotton-super-jumbo-bedsheet-set-120-120-inches-with-2-pillow-covers');
        $expectedDiscountedPrice = StoreSettings::current()->calculateDiscountedPrice(1599, 2499)['formatted_price'];
        $response->assertSee($expectedDiscountedPrice);
        $response->assertSee('₹1,039'); // starting from 1,039

        // Draft product must NOT be linked
        $response->assertDontSee('jaipuri-bagru-crimson-maroon-cotton-bedsheet');
    }

    public function test_bedsheet_subcategories_routes_render_cleanly_without_404(): void
    {
        $rootCategory = Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets'],
            ['name' => 'Jaipuri Bedsheets', 'is_visible' => true]
        );

        $activeProd = Product::updateOrCreate(
            ['slug' => 'phookali-premium-cotton-super-king-bedsheet-set-100x108-inch'],
            [
                'category_id' => $rootCategory->id,
                'name' => 'Phookali Premium Cotton Super King Bedsheet Set 100x108 Inch',
                'status' => ProductStatus::ACTIVE,
                'published_at' => now(),
            ]
        );
        ProductVariant::updateOrCreate(
            ['sku' => 'DS-PHOOKALI-100X108'],
            [
                'product_id' => $activeProd->id,
                'price_paise' => 129900,
                'mrp_paise' => 179900,
                'option_signature' => 'default',
                'position' => 0,
            ]
        );

        // Test root collection
        $r1 = $this->get('/jaipuri-bedsheets');
        $r1->assertStatus(200);
        $r1->assertSee('Phookali Premium Cotton Super King Bedsheet Set');

        // Test subcategories: should return 200, never 404
        $r2 = $this->get('/phoolkali-bedsheets');
        $r2->assertStatus(200);

        $r3 = $this->get('/super-jumbo-bedsheets');
        $r3->assertStatus(200);

        $r4 = $this->get('/bagru-bedsheets');
        $r4->assertStatus(200);
    }
}
