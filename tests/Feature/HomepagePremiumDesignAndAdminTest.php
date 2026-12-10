<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\HomeBlockType;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\HomeBlock;
use App\Models\HomeBlockItem;
use App\Models\Product;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class HomepagePremiumDesignAndAdminTest extends TestCase
{
    use DatabaseTransactions;

    private string $adminSessionToken;

    protected function setUp(): void
    {
        parent::setUp();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $admin = AdminUser::create([
            'email' => 'home_design_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Homepage Admin',
            'password_hash' => '$argon2id$v=19$m=19456,t=2,p=1$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);

        $admin->roles()->attach($role->id);
        $this->adminSessionToken = AdminSessionManager::createSession($admin)['token'];
    }

    public function test_homepage_renders_left_tm_logo_centered_mega_menu_and_all_new_sections(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $html = $response->getContent();
        $this->assertStringContainsString('logo-header.png', $html);
        $this->assertStringContainsString('™', $html);
        $this->assertStringContainsString('activeMega', $html);
        $this->assertStringContainsString('ds-story-ring', $html);
        $this->assertStringContainsString('id="new-arrivals"', $html);
        $this->assertStringContainsString('Shop By Iconic Print', $html);
        $this->assertStringContainsString('Jaipuri Handcrafted Cotton Bedsheets', $html);
        $this->assertStringContainsString('Shop By Occasion', $html);
        $this->assertStringContainsString('Voices of Dhansree™ Women', $html);
        $this->assertStringContainsString('Unlock Early Access', $html);
    }

    public function test_admin_can_manage_homepage_section_text_and_card_items(): void
    {
        $adminRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminSessionToken)
            ->get('/admin/homepage');
        $adminRes->assertStatus(200);
        $adminRes->assertSee('PRODUCT RAIL (FEATURED ETHNIC STYLES)');
        $adminRes->assertSee('Cards Displayed');
        $adminRes->assertSee('Product Cards to Display (Count)');

        $craftBlock = HomeBlock::where('type', HomeBlockType::CRAFT_GRID)->first();
        $this->assertNotNull($craftBlock);

        // Update section heading & image_url_direct
        $updateBlockRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminSessionToken)
            ->put("/admin/homepage/blocks/{$craftBlock->id}", [
                'eyebrow' => 'Updated Craft Eyebrow',
                'heading' => 'Heritage Prints Edited By Admin',
                'primary_label' => 'Shop Craft Prints',
                'primary_path' => '/jaipuri-bedsheets',
            ]);
        $updateBlockRes->assertRedirect();
        $this->assertEquals('Heritage Prints Edited By Admin', $craftBlock->fresh()->heading);

        // Add a card item
        $addItemRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminSessionToken)
            ->post("/admin/homepage/blocks/{$craftBlock->id}/items", [
                'label' => 'Admin Custom Print Card',
                'icon' => 'Limited Edition',
                'body' => 'Discover Now',
                'link_path' => '/kurta-set',
                'image_url_direct' => '/images/bedsheets/sanganeri_indigo.webp',
            ]);
        $addItemRes->assertRedirect();

        $createdItem = HomeBlockItem::where('block_id', $craftBlock->id)
            ->where('label', 'Admin Custom Print Card')
            ->first();
        $this->assertNotNull($createdItem);
        $this->assertStringContainsString('images/bedsheets/sanganeri_indigo.webp', (string) $createdItem->image_url);

        // Edit the card item
        $editItemRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminSessionToken)
            ->put("/admin/homepage/items/{$createdItem->id}", [
                'label' => 'Admin Edited Print Card',
                'icon' => 'Jaipur Heritage',
                'body' => 'View Edit',
                'link_path' => '/anarkali-kurta-sets',
            ]);
        $editItemRes->assertRedirect();
        $this->assertEquals('Admin Edited Print Card', $createdItem->fresh()->label);

        // Verify edited section and card render on storefront
        $storeRes = $this->get('/');
        $storeRes->assertStatus(200);
        $storeRes->assertSee('Heritage Prints Edited By Admin');
        $storeRes->assertSee('Admin Edited Print Card');

        // Delete the card item
        $delRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminSessionToken)
            ->delete("/admin/homepage/items/{$createdItem->id}");
        $delRes->assertRedirect();
        $this->assertNull(HomeBlockItem::find($createdItem->id));
    }

    public function test_listing_and_detail_pages_still_render_cleanly(): void
    {
        $category = Category::where('is_visible', true)->whereNull('archived_at')->first();
        if ($category) {
            $catRes = $this->get('/' . $category->slug);
            $catRes->assertStatus(200);
            $catRes->assertSee('logo-header.png');
            $catRes->assertSee('™');
        }

        $product = Product::where('status', ProductStatus::ACTIVE)->first();
        if ($product) {
            $prodRes = $this->get('/product/' . $product->slug);
            $prodRes->assertStatus(200);
            $prodRes->assertSee($product->name);
            $prodRes->assertSee('logo-header.png');
        }
    }

    public function test_trademark_symbol_appears_on_logo_footer_about_and_policy_pages(): void
    {
        $this->assertSame(
            'At Dhansree™ Trends (https://dhansree.com, info@dhansree.com, @dhansreetrends, #DhansreeStyle), we craft ethnic wear.',
            \App\Support\BrandText::formatTrademark('At Dhansree Trends (https://dhansree.com, info@dhansree.com, @dhansreetrends, #DhansreeStyle), we craft ethnic wear.')
        );
        $this->assertSame(
            '<p>Visit <a href="https://dhansree.com/about">Dhansree™</a> at Dhanshree™ Trends.</p>',
            \App\Support\BrandText::formatTrademarkHtml('<p>Visit <a href="https://dhansree.com/about">Dhansree</a> at Dhanshree Trends.</p>')
        );

        $homeRes = $this->get('/');
        $homeRes->assertStatus(200);
        $homeRes->assertSee('top-[31%]', false);
        $homeRes->assertSee('Dhansree™ Trends. All rights reserved.', false);
        $homeRes->assertSee('Dhansree™ brings authenticity', false);

        foreach (['/about', '/privacy-policy', '/shipping-policy', '/return-policy', '/terms', '/faq'] as $path) {
            $res = $this->get($path);
            if ($res->getStatusCode() === 200) {
                $res->assertSee('Dhansree™', false);
            }
        }
    }

    public function test_banner_upload_automatically_converts_png_and_jpg_to_webp(): void
    {
        $desktopTmp = tempnam(sys_get_temp_dir(), 'banner_d_') . '.png';
        $imD = imagecreatetruecolor(2172, 724);
        imagepng($imD, $desktopTmp);
        imagedestroy($imD);

        $mobileTmp = tempnam(sys_get_temp_dir(), 'banner_m_') . '.jpg';
        $imM = imagecreatetruecolor(1122, 1402);
        imagejpeg($imM, $mobileTmp, 90);
        imagedestroy($imM);

        $desktopFile = new \Illuminate\Http\UploadedFile($desktopTmp, 'hero-desktop.png', 'image/png', null, true);
        $mobileFile = new \Illuminate\Http\UploadedFile($mobileTmp, 'hero-mobile.jpg', 'image/jpeg', null, true);

        $res = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminSessionToken)
            ->post('/admin/banners', [
                'title' => 'WebP Auto Banner Test',
                'eyebrow' => 'New Season',
                'link_path' => '/kurta-set',
                'cta_label' => 'Shop Now',
                'word_mode' => 'ON_PICTURE',
                'desktop_image' => $desktopFile,
                'mobile_image' => $mobileFile,
                'is_active' => 1,
                'position' => 99,
            ]);

        @unlink($desktopTmp);
        @unlink($mobileTmp);

        $res->assertRedirect(route('admin.banners.index'));

        $banner = \App\Models\HomepageBanner::where('title', 'WebP Auto Banner Test')->latest('id')->first();
        $this->assertNotNull($banner);
        $this->assertStringEndsWith('.webp', (string) $banner->image_storage_key);
        $this->assertStringEndsWith('.webp', (string) $banner->mobile_storage_key);
        $this->assertSame(2172, $banner->image_width);
        $this->assertSame(724, $banner->image_height);
        $this->assertSame(1122, $banner->mobile_width);
        $this->assertSame(1402, $banner->mobile_height);

        if ($banner->image_storage_key) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('media/' . $banner->image_storage_key);
        }
        if ($banner->mobile_storage_key) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('media/' . $banner->mobile_storage_key);
        }
    }

    public function test_jaipur_heritage_footer_uses_server_image_and_preserves_links_and_newsletter(): void
    {
        $this->assertFileExists(public_path('images/heritage/hawa-mahal-footer.webp'));

        $res = $this->get('/');
        $res->assertStatus(200);
        $res->assertSee('ds-jpr-footer', false);
        $res->assertSee('images/heritage/hawa-mahal-footer.webp', false);
        $res->assertDontSee('upload.wikimedia.org', false);
        $res->assertDontSee('thumb.wikimedia.org', false);
        $res->assertSee('Handcrafted in Jaipur, Rajasthan', false);
        $res->assertSee('Jaipur Provenance', false);
        $res->assertSee('Jaipur Concierge', false);
        $res->assertSee('ds-jpr-mobile-accordions', false);
        $res->assertSee('CC BY-SA 4.0', false);
    }
}

