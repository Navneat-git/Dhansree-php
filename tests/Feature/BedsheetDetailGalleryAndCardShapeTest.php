<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Support\Auth\AdminSessionManager;
use App\Support\Security\PasswordHasher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BedsheetDetailGalleryAndCardShapeTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $sessionToken;

    protected function setUp(): void
    {
        parent::setUp();

        $hasher = new PasswordHasher();
        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'bedsheet_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Bedsheet Admin',
            'password_hash' => $hasher->hash('Secret123!'),
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $this->admin->roles()->attach($role->id);

        $session = AdminSessionManager::createSession($this->admin);
        $this->sessionToken = $session['token'];
    }

    public function test_product_card_shape_defaults_to_portrait_and_supports_square(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'test-bedsheets'],
            ['name' => 'Test Bedsheets', 'is_visible' => true]
        );

        $productPortrait = Product::create([
            'name' => 'Jaipuri Cotton Bedsheet Tall',
            'slug' => 'jaipuri-cotton-bedsheet-tall',
            'category_id' => $category->id,
            'card_shape' => 'PORTRAIT',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $this->assertEquals('PORTRAIT', $productPortrait->getResolvedCardShape());
        $this->assertFalse($productPortrait->isSquareCard());
        $this->assertTrue($productPortrait->isBedsheet());

        $productSquare = Product::create([
            'name' => 'Jaipuri Square Bedsheet 1000x1000',
            'slug' => 'jaipuri-square-bedsheet-1000x1000',
            'category_id' => $category->id,
            'card_shape' => 'SQUARE',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $this->assertEquals('SQUARE', $productSquare->getResolvedCardShape());
        $this->assertTrue($productSquare->isSquareCard());
    }

    public function test_bedsheet_size_info_detected_from_title_or_slug(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'test-bedsheets-2'],
            ['name' => 'Test Bedsheets', 'is_visible' => true]
        );

        $p120 = Product::create([
            'name' => 'Pure Cotton Super Jumbo Bedsheet 120 × 120 Inches',
            'slug' => 'super-jumbo-bedsheet-120-120-inches',
            'category_id' => $category->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $sizeInfo = $p120->getBedsheetSizeInfo();
        $this->assertNotNull($sizeInfo);
        $this->assertEquals('120x120', $sizeInfo['key'] ?? $sizeInfo['name']);
        $this->assertStringContainsString('Super Jumbo', $sizeInfo['badge']);

        $pKing = Product::create([
            'name' => 'Traditional King Size Bedsheet 100 × 108',
            'slug' => 'king-size-bedsheet-100-108',
            'category_id' => $category->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $sizeInfoKing = $pKing->getBedsheetSizeInfo();
        $this->assertNotNull($sizeInfoKing);
        $this->assertEquals('100x108', $sizeInfoKing['key'] ?? $sizeInfoKing['name']);
        $this->assertStringContainsString('King Size', $sizeInfoKing['badge']);
    }

    public function test_admin_can_set_and_update_product_card_shape(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'bedsheets-admin-test'],
            ['name' => 'Bedsheets Admin Test', 'is_visible' => true]
        );

        $product = Product::create([
            'name' => 'Admin Card Shape Test Product',
            'slug' => 'admin-card-shape-test-product',
            'category_id' => $category->id,
            'card_shape' => 'PORTRAIT',
            'status' => ProductStatus::DRAFT,
        ]);

        $cookieName = AdminSessionManager::getCookieName();
        $response = $this->withUnencryptedCookie($cookieName, $this->sessionToken)
            ->put("/admin/catalog/products/{$product->id}", [
                'name' => 'Admin Card Shape Test Product Updated',
                'category_id' => $category->id,
                'card_shape' => 'SQUARE',
            ]);

        $response->assertRedirect();
        $product->refresh();
        $this->assertEquals('SQUARE', $product->card_shape);
        $this->assertTrue($product->isSquareCard());
    }

    public function test_bedsheet_detail_page_renders_gallery_with_design_badges_and_size_info(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets-gallery-test'],
            ['name' => 'Jaipuri Bedsheets', 'is_visible' => true]
        );

        $product = Product::create([
            'name' => 'Premium Pure Cotton Super Jumbo Bedsheet (120 × 120 Inches)',
            'slug' => 'premium-pure-cotton-super-jumbo-bedsheet-120-120',
            'category_id' => $category->id,
            'card_shape' => 'PORTRAIT',
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $opt = ProductOption::create([
            'product_id' => $product->id,
            'name' => 'Design',
            'position' => 0,
        ]);

        $d1 = ProductOptionValue::create(['option_id' => $opt->id, 'value' => 'D1', 'position' => 0]);
        $d2 = ProductOptionValue::create(['option_id' => $opt->id, 'value' => 'D2', 'position' => 1]);

        $v1 = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DS-BED-D1',
            'price_paise' => 149900,
            'mrp_paise' => 299900,
            'option_signature' => 'design:d1',
            'position' => 0,
        ]);
        $v1->optionValues()->attach($d1->id, ['option_id' => $opt->id]);

        $v2 = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DS-BED-D2',
            'price_paise' => 149900,
            'mrp_paise' => 299900,
            'option_signature' => 'design:d2',
            'position' => 1,
        ]);
        $v2->optionValues()->attach($d2->id, ['option_id' => $opt->id]);

        $img1 = ProductImage::create([
            'product_id' => $product->id,
            'storage_key' => 'products/d1.webp',
            'alt_text' => 'D1',
            'width' => 800,
            'height' => 1000,
            'byte_size' => 12345,
            'position' => 0,
        ]);
        $img1->productImageOptionValues()->create(['option_value_id' => $d1->id]);

        $img2 = ProductImage::create([
            'product_id' => $product->id,
            'storage_key' => 'products/d2.webp',
            'alt_text' => 'D2',
            'width' => 800,
            'height' => 1000,
            'byte_size' => 12345,
            'position' => 1,
        ]);
        $img2->productImageOptionValues()->create(['option_value_id' => $d2->id]);

        $res = $this->get("/product/{$product->slug}");
        $res->assertOk();
        $res->assertSee('isBedsheetMode: true', false);
        $res->assertSee('Super Jumbo King');
        $res->assertSee('120 × 120 Inches');
        $res->assertSee('Fabric & Print Detail', false);
        $res->assertSee("selectedColor: 'D1'", false);
        $res->assertSee('D1');
        $res->assertSee('D2');
        $res->assertSee("'Selected: Design '", false);
    }
}
