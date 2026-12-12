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
        } finally {
            @unlink($webpPath);
            @unlink($mediaDir . '/sample.jpeg');
            @rmdir($mediaDir);
        }
    }
}
