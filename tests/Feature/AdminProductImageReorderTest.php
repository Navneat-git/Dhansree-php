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
use App\Models\ProductVariant;
use App\Services\Catalog\ProductImageService;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminProductImageReorderTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $rawSessionToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'image_reorder_' . uniqid() . '@dhansree.test',
            'name' => 'Image Reorder Admin',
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

    private function createImage(int $productId, string $storageKey, int $position, string $alt = 'Test Photo'): ProductImage
    {
        return ProductImage::create([
            'product_id' => $productId,
            'storage_key' => $storageKey,
            'alt_text' => $alt,
            'position' => $position,
            'width' => 1000,
            'height' => 1000,
            'byte_size' => 50000,
        ]);
    }

    public function test_move_position_swaps_adjacent_images_and_updates_positions(): void
    {
        $product = Product::create([
            'name' => 'Reorder Test Product ' . uniqid(),
            'slug' => 'reorder-product-' . uniqid(),
            'status' => ProductStatus::DRAFT,
        ]);

        $img0 = $this->createImage($product->id, 'photo_0_' . uniqid() . '.webp', 0, 'Photo 0');
        $img1 = $this->createImage($product->id, 'photo_1_' . uniqid() . '.webp', 1, 'Photo 1');
        $img2 = $this->createImage($product->id, 'photo_2_' . uniqid() . '.webp', 2, 'Photo 2');

        $service = app(ProductImageService::class);

        // Move img0 down (swaps with img1)
        $service->movePosition($img0, 'down', $this->admin->id);

        $img0->refresh();
        $img1->refresh();
        $img2->refresh();

        $this->assertEquals(1, $img0->position);
        $this->assertEquals(0, $img1->position);
        $this->assertEquals(2, $img2->position);

        // img1 is now position 0, so it is primary
        $this->assertTrue($img1->is_primary);
        $this->assertFalse($img0->is_primary);

        // Now move img2 up (swaps with img0 which is at position 1)
        $service->movePosition($img2, 'up', $this->admin->id);

        $img0->refresh();
        $img1->refresh();
        $img2->refresh();

        $this->assertEquals(0, $img1->position);
        $this->assertEquals(1, $img2->position);
        $this->assertEquals(2, $img0->position);
    }

    public function test_move_position_boundary_conditions(): void
    {
        $product = Product::create([
            'name' => 'Boundary Test Product ' . uniqid(),
            'slug' => 'boundary-product-' . uniqid(),
            'status' => ProductStatus::DRAFT,
        ]);

        $img0 = $this->createImage($product->id, 'photo_0_' . uniqid() . '.webp', 0, 'Photo 0');
        $img1 = $this->createImage($product->id, 'photo_1_' . uniqid() . '.webp', 1, 'Photo 1');

        $service = app(ProductImageService::class);

        // Moving first item 'up' should do nothing
        $service->movePosition($img0, 'up', $this->admin->id);
        $img0->refresh();
        $this->assertEquals(0, $img0->position);

        // Moving last item 'down' should do nothing
        $service->movePosition($img1, 'down', $this->admin->id);
        $img1->refresh();
        $this->assertEquals(1, $img1->position);
    }

    public function test_admin_http_route_moves_image_and_redirects_to_media_tab(): void
    {
        $product = Product::create([
            'name' => 'HTTP Move Product ' . uniqid(),
            'slug' => 'http-move-' . uniqid(),
            'status' => ProductStatus::DRAFT,
        ]);

        $img0 = $this->createImage($product->id, 'first_' . uniqid() . '.webp', 0, 'First');
        $img1 = $this->createImage($product->id, 'second_' . uniqid() . '.webp', 1, 'Second');

        $response = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->post("/admin/catalog/images/{$img0->id}/move/down");

        $response->assertRedirect(route('admin.products.edit', ['product' => $product->id, 'tab' => 'media']));
        $response->assertSessionHas('active_tab', 'media');
        $response->assertSessionHas('success', 'Image order updated successfully.');

        $img0->refresh();
        $img1->refresh();
        $this->assertEquals(1, $img0->position);
        $this->assertEquals(0, $img1->position);
    }

    public function test_admin_product_edit_page_renders_up_and_down_arrow_forms(): void
    {
        $category = Category::create([
            'name' => 'Apparel ' . uniqid(),
            'slug' => 'apparel-' . uniqid(),
            'is_visible' => true,
        ]);

        $product = Product::create([
            'name' => 'View Edit Product ' . uniqid(),
            'slug' => 'view-edit-' . uniqid(),
            'category_id' => $category->id,
            'status' => ProductStatus::DRAFT,
        ]);

        $img0 = $this->createImage($product->id, 'view_0_' . uniqid() . '.webp', 0, 'View 0');
        $img1 = $this->createImage($product->id, 'view_1_' . uniqid() . '.webp', 1, 'View 1');

        $response = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->get("/admin/catalog/products/{$product->id}/edit?tab=media");

        $response->assertOk();
        // Down button should exist for img0
        $response->assertSee(route('admin.images.move', ['image' => $img0->id, 'direction' => 'down']));
        // Up button should exist for img1
        $response->assertSee(route('admin.images.move', ['image' => $img1->id, 'direction' => 'up']));
        // Arrow characters
        $response->assertSee('▲');
        $response->assertSee('▼');
    }

    public function test_storefront_displays_images_in_updated_reordered_sequence(): void
    {
        $category = Category::create([
            'name' => 'Dresses ' . uniqid(),
            'slug' => 'dresses-' . uniqid(),
            'is_visible' => true,
        ]);

        $product = Product::create([
            'name' => 'Storefront Order Product ' . uniqid(),
            'slug' => 'storefront-order-' . uniqid(),
            'category_id' => $category->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'STO-' . uniqid(),
            'price_paise' => 129900,
            'mrp_paise' => 199900,
            'option_signature' => '',
            'position' => 0,
            'version' => 0,
        ]);

        $keyA = 'photo_alpha_' . uniqid() . '.webp';
        $keyB = 'photo_beta_' . uniqid() . '.webp';

        $imgA = $this->createImage($product->id, $keyA, 0, 'Alpha Photo');
        $imgB = $this->createImage($product->id, $keyB, 1, 'Beta Photo');

        // Move imgB up so it becomes position 0 (primary)
        app(ProductImageService::class)->movePosition($imgB, 'up', $this->admin->id);

        $imgA->refresh();
        $imgB->refresh();
        $this->assertEquals(1, $imgA->position);
        $this->assertEquals(0, $imgB->position);

        // Fetch storefront detail page
        $response = $this->get("/product/{$product->slug}");
        $response->assertOk();

        $content = $response->getContent();
        $posA = strpos($content, $keyA);
        $posB = strpos($content, $keyB);

        $this->assertNotFalse($posA, "Key A {$keyA} should be in HTML");
        $this->assertNotFalse($posB, "Key B {$keyB} should be in HTML");
        // photo_beta should appear BEFORE photo_alpha in the storefront HTML
        $this->assertLessThan($posA, $posB, 'Reordered image (Beta) must appear before Alpha on storefront');
    }

    public function test_admin_can_bulk_delete_selected_images_and_single_delete_via_json_without_reload(): void
    {
        $category = Category::create([
            'name' => 'Ethnic ' . uniqid(),
            'slug' => 'ethnic-' . uniqid(),
            'is_visible' => true,
        ]);

        $product = Product::create([
            'name' => 'Bulk Media Product ' . uniqid(),
            'slug' => 'bulk-media-' . uniqid(),
            'category_id' => $category->id,
            'status' => ProductStatus::DRAFT,
        ]);

        $img0 = $this->createImage($product->id, 'bulk_0_' . uniqid() . '.webp', 0, 'Img 0');
        $img1 = $this->createImage($product->id, 'bulk_1_' . uniqid() . '.webp', 1, 'Img 1');
        $img2 = $this->createImage($product->id, 'bulk_2_' . uniqid() . '.webp', 2, 'Img 2');
        $img3 = $this->createImage($product->id, 'bulk_3_' . uniqid() . '.webp', 3, 'Img 3');

        // Edit page renders multi-select gallery controls
        $editPage = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->get("/admin/catalog/products/{$product->id}/edit?tab=media");
        $editPage->assertOk();
        $editPage->assertSee('productGalleryManager', false);
        $editPage->assertSee('Delete Selected');
        $editPage->assertSee('Select All');

        // 1. Bulk delete img0 and img2 via JSON
        $bulkRes = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->deleteJson("/admin/catalog/products/{$product->id}/images/bulk", [
                'image_ids' => [$img0->id, $img2->id],
            ]);

        $bulkRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('remaining_count', 2)
            ->assertJsonCount(2, 'deleted_ids');

        $this->assertDatabaseMissing('product_images', ['id' => $img0->id]);
        $this->assertDatabaseMissing('product_images', ['id' => $img2->id]);

        // Remaining images must be re-sequenced to 0 and 1
        $img1->refresh();
        $img3->refresh();
        $this->assertEquals(0, $img1->position);
        $this->assertEquals(1, $img3->position);

        // 2. Single delete via JSON (prevents page reload / scroll reset in browser)
        $singleRes = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->deleteJson("/admin/catalog/images/{$img1->id}");

        $singleRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('remaining_count', 1)
            ->assertJsonPath('deleted_ids.0', $img1->id);

        $this->assertDatabaseMissing('product_images', ['id' => $img1->id]);
        $img3->refresh();
        $this->assertEquals(0, $img3->position);
    }

    public function test_active_product_prevents_bulk_deleting_all_images(): void
    {
        $category = Category::create([
            'name' => 'Active Media Cat ' . uniqid(),
            'slug' => 'active-media-' . uniqid(),
            'is_visible' => true,
        ]);

        $product = Product::create([
            'name' => 'Active Media Product ' . uniqid(),
            'slug' => 'active-media-' . uniqid(),
            'category_id' => $category->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $img0 = $this->createImage($product->id, 'act_0_' . uniqid() . '.webp', 0, 'Active 0');
        $img1 = $this->createImage($product->id, 'act_1_' . uniqid() . '.webp', 1, 'Active 1');

        // Selecting ALL images of an ACTIVE product should return 422 and keep both images intact
        $res = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->deleteJson("/admin/catalog/products/{$product->id}/images/bulk", [
                'image_ids' => [$img0->id, $img1->id],
            ]);

        $res->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('product_images', ['id' => $img0->id]);
        $this->assertDatabaseHas('product_images', ['id' => $img1->id]);
    }

    public function test_pinned_image_badges_show_color_for_color_and_size_for_size(): void
    {
        $category = Category::create([
            'name' => 'Suits ' . uniqid(),
            'slug' => 'suits-' . uniqid(),
            'is_visible' => true,
        ]);

        $product = Product::create([
            'name' => 'Pinned Badge Product ' . uniqid(),
            'slug' => 'pinned-badge-' . uniqid(),
            'category_id' => $category->id,
            'status' => ProductStatus::DRAFT,
        ]);

        $colorOpt = \App\Models\ProductOption::create([
            'product_id' => $product->id,
            'name' => 'Color',
            'position' => 0,
        ]);
        $blueVal = \App\Models\ProductOptionValue::create([
            'option_id' => $colorOpt->id,
            'value' => 'Blue',
            'position' => 0,
        ]);

        $sizeOpt = \App\Models\ProductOption::create([
            'product_id' => $product->id,
            'name' => 'Size',
            'position' => 1,
        ]);
        $xlVal = \App\Models\ProductOptionValue::create([
            'option_id' => $sizeOpt->id,
            'value' => 'XL',
            'position' => 0,
        ]);

        $img = $this->createImage($product->id, 'pinned_' . uniqid() . '.webp', 0, 'Pinned');
        \App\Models\ProductImageOptionValue::create(['image_id' => $img->id, 'option_value_id' => $blueVal->id]);
        \App\Models\ProductImageOptionValue::create(['image_id' => $img->id, 'option_value_id' => $xlVal->id]);

        $res = $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->rawSessionToken)
            ->get("/admin/catalog/products/{$product->id}/edit?tab=media");

        $res->assertOk();
        $res->assertSee('Color: Blue');
        $res->assertSee('Size: XL');
        $res->assertDontSee('Color: XL');
    }
}
