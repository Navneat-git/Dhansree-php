<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\ContentPage;
use App\Models\FaqEntry;
use App\Models\FaqGroup;
use App\Models\InventoryLevel;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalog\ProductVariantService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SeoSchemaQuickLinksTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Extract and decode all JSON-LD scripts from an HTML response.
     *
     * @return array<int, array<string, mixed>>
     */
    private function extractJsonLdBlocks(string $html): array
    {
        preg_match_all('/<script\s+type="application\/ld\+json">(.*?)<\/script>/is', $html, $matches);
        $decoded = [];
        foreach ($matches[1] ?? [] as $raw) {
            $data = json_decode(trim($raw), true);
            $this->assertEquals(JSON_ERROR_NONE, json_last_error(), 'Invalid JSON-LD block: ' . trim($raw));
            if (is_array($data)) {
                $decoded[] = $data;
            }
        }
        return $decoded;
    }

    /**
     * Assert H1 appears first in body outline and there is exactly one H1.
     */
    private function assertH1FirstInBody(string $html): void
    {
        preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $bodyMatch);
        $body = $bodyMatch[1] ?? $html;

        preg_match_all('/<(h[1-6])\b[^>]*>/i', $body, $headingMatches);
        $tags = array_map('strtolower', $headingMatches[1] ?? []);

        $this->assertNotEmpty($tags, 'Expected at least one heading tag in body.');
        $this->assertSame('h1', $tags[0], 'First heading in body must be h1, got sequence: ' . implode(' -> ', array_slice($tags, 0, 8)));

        $h1Count = count(array_filter($tags, fn (string $t) => $t === 'h1'));
        $this->assertSame(1, $h1Count, 'Expected exactly one h1 on page, found ' . $h1Count);
    }

    /**
     * Assert exactly one og:image, twitter:image, and thumbnail meta tag exist.
     */
    private function assertOgAndThumbnailMeta(string $html): void
    {
        preg_match_all('/<meta\s+property="og:image"\s+content="([^"]+)"/i', $html, $ogMatches);
        $this->assertCount(1, $ogMatches[1] ?? [], 'Expected exactly one og:image meta tag.');
        $this->assertStringStartsWith('http', $ogMatches[1][0]);

        $this->assertMatchesRegularExpression('/<meta\s+name="twitter:image"\s+content="https?:\/\/[^"]+"/i', $html);
        $this->assertMatchesRegularExpression('/<meta\s+name="thumbnail"\s+content="https?:\/\/[^"]+"/i', $html);
    }

    private function createActiveProductWithVariant(Category $category, string $suffix = ''): Product
    {
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Handcrafted Kurta Set ' . $suffix,
            'slug' => 'handcrafted-kurta-set-' . strtolower($suffix) . '-' . uniqid(),
            'status' => ProductStatus::ACTIVE,
            'short_description' => 'Pure cotton handcrafted ethnic set from Jaipur.',
            'published_at' => now(),
        ]);

        ProductImage::create([
            'product_id' => $product->id,
            'storage_key' => 'https://assets.dhansree.com/test/kurta-' . uniqid() . '.jpg',
            'position' => 0,
            'alt_text' => $product->name,
            'width' => 800,
            'height' => 1000,
            'byte_size' => 100000,
        ]);

        $location = InventoryLocation::where('is_default', true)->first()
            ?? InventoryLocation::firstOrCreate(
                ['code' => 'SEO-TEST-WH'],
                ['name' => 'SEO Test Warehouse', 'is_active' => true, 'is_default' => false]
            );

        $variantService = app(ProductVariantService::class);
        $variantService->syncOptions($product, [
            ['name' => 'Size', 'values' => ['M']],
        ]);
        $product->refresh();
        $mVal = $product->options->firstWhere('name', 'Size')->values->firstWhere('value', 'M');

        $variant = $variantService->createVariant($product, [
            'sku' => 'SEO-SKU-' . strtoupper(uniqid()),
            'price_rupees' => 1199.00,
            'mrp_rupees' => 1999.00,
            'option_value_ids' => [$mVal->id],
        ]);
        InventoryLevel::updateOrCreate(
            ['variant_id' => $variant->id, 'location_id' => $location->id],
            ['on_hand' => 5, 'reserved' => 0]
        );

        return $product->fresh(['category', 'images', 'variants']);
    }

    public function test_home_page_has_clean_title_og_image_schemas_h1_first_and_quick_links(): void
    {
        $res = $this->get('/');
        $res->assertStatus(200);

        $html = $res->getContent();
        $res->assertSee('<title>Dhansree Trends — Ethnic Elegance Timeless You</title>', false);
        $res->assertDontSee('Dhansree Trends — Ethnic Elegance. Timeless You.', false);

        $this->assertOgAndThumbnailMeta($html);
        $this->assertH1FirstInBody($html);

        $schemas = $this->extractJsonLdBlocks($html);
        $types = array_column($schemas, '@type');
        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);
        $this->assertContains('WebPage', $types);

        $res->assertSee('Shop by category');
    }

    public function test_category_search_bedsheets_catalogue_faq_and_content_pages_have_schemas_og_h1_first_and_quick_links(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'kurta-set'],
            ['name' => 'Women Kurta Set', 'position' => 1, 'is_visible' => true]
        );
        $this->createActiveProductWithVariant($category, 'CAT' . uniqid());

        // Category listing page
        $catRes = $this->get('/' . $category->slug);
        $catRes->assertStatus(200);
        $catHtml = $catRes->getContent();
        $this->assertOgAndThumbnailMeta($catHtml);
        $this->assertH1FirstInBody($catHtml);
        $catTypes = array_column($this->extractJsonLdBlocks($catHtml), '@type');
        $this->assertContains('CollectionPage', $catTypes);
        $this->assertContains('BreadcrumbList', $catTypes);
        $catRes->assertSee('/women-fashion');

        // Jaipuri Bedsheets page
        $bedRes = $this->get('/jaipuri-bedsheets');
        $bedRes->assertStatus(200);
        $bedHtml = $bedRes->getContent();
        $this->assertOgAndThumbnailMeta($bedHtml);
        $this->assertH1FirstInBody($bedHtml);
        $bedTypes = array_column($this->extractJsonLdBlocks($bedHtml), '@type');
        $this->assertContains('CollectionPage', $bedTypes);
        $this->assertContains('BreadcrumbList', $bedTypes);
        $this->assertContains('FAQPage', $bedTypes);
        $bedRes->assertSee('All Jaipuri Bedsheets');

        // Search results page
        $searchRes = $this->get('/search?q=Kurta');
        $searchRes->assertStatus(200);
        $searchHtml = $searchRes->getContent();
        $this->assertOgAndThumbnailMeta($searchHtml);
        $this->assertH1FirstInBody($searchHtml);
        $searchTypes = array_column($this->extractJsonLdBlocks($searchHtml), '@type');
        $this->assertContains('SearchResultsPage', $searchTypes);
        $this->assertContains('BreadcrumbList', $searchTypes);
        $searchRes->assertSee('Shop by category');

        // Digital Catalogue page
        $catalogueRes = $this->get('/catalogue');
        $catalogueRes->assertStatus(200);
        $catalogueHtml = $catalogueRes->getContent();
        $this->assertOgAndThumbnailMeta($catalogueHtml);
        $this->assertH1FirstInBody($catalogueHtml);
        $catalogueTypes = array_column($this->extractJsonLdBlocks($catalogueHtml), '@type');
        $this->assertContains('CollectionPage', $catalogueTypes);
        $this->assertContains('BreadcrumbList', $catalogueTypes);
        $catalogueRes->assertSee('Shop by category');

        // FAQ page
        $faqRes = $this->get('/faq');
        $faqRes->assertStatus(200);
        $faqHtml = $faqRes->getContent();
        $this->assertOgAndThumbnailMeta($faqHtml);
        $this->assertH1FirstInBody($faqHtml);
        $faqTypes = array_column($this->extractJsonLdBlocks($faqHtml), '@type');
        $this->assertContains('BreadcrumbList', $faqTypes);
        $this->assertContains('WebPage', $faqTypes);
        $faqRes->assertSee('Shop by category');

        // About content page
        ContentPage::firstOrCreate(
            ['key' => 'ABOUT'],
            ['title' => 'About Dhansree Trends', 'is_visible' => true, 'intro' => 'Authentic Jaipur fashion.']
        );
        $aboutRes = $this->get('/about');
        $aboutRes->assertStatus(200);
        $aboutHtml = $aboutRes->getContent();
        $this->assertOgAndThumbnailMeta($aboutHtml);
        $this->assertH1FirstInBody($aboutHtml);
        $aboutTypes = array_column($this->extractJsonLdBlocks($aboutHtml), '@type');
        $this->assertContains('AboutPage', $aboutTypes);
        $this->assertContains('BreadcrumbList', $aboutTypes);
        $aboutRes->assertSee('Shop by category');
    }

    public function test_product_detail_page_has_product_breadcrumb_faq_schemas_og_image_and_h1_first(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'kurta-set'],
            ['name' => 'Women Kurta Set', 'position' => 1, 'is_visible' => true]
        );
        $product = $this->createActiveProductWithVariant($category, 'DET');

        $group = FaqGroup::firstOrCreate(
            ['slug' => 'general-shipping-faqs'],
            ['name' => 'General Shipping FAQs', 'position' => 0, 'is_visible' => true, 'show_on_faq_page' => true, 'show_on_product' => true]
        );
        FaqEntry::create([
            'group_id' => $group->id,
            'product_id' => null,
            'category_id' => null,
            'question' => 'Is pure cotton washable at home?',
            'answer' => 'Yes, gentle cold hand wash is recommended.',
            'position' => 0,
            'is_visible' => true,
        ]);

        $res = $this->get('/product/' . $product->slug);
        $res->assertStatus(200);
        $html = $res->getContent();

        $this->assertOgAndThumbnailMeta($html);
        $this->assertH1FirstInBody($html);

        $schemas = $this->extractJsonLdBlocks($html);
        $types = array_column($schemas, '@type');
        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);
        $this->assertContains('Product', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertContains('FAQPage', $types);

        $productSchema = collect($schemas)->firstWhere('@type', 'Product');
        $this->assertNotEmpty($productSchema['image']);
        $this->assertEquals('INR', $productSchema['offers']['priceCurrency']);
        $this->assertGreaterThan(0, (float) $productSchema['offers']['price']);

        $res->assertSee('Shop by category');
    }

    public function test_mega_menu_category_pages_render_explore_other_categories_bottom_seo_faqs_and_quick_links(): void
    {
        $womenRoot = Category::firstOrCreate(
            ['slug' => 'women-fashion'],
            ['name' => 'Women Fashion', 'position' => 0, 'is_visible' => true]
        );
        $kurtaCat = Category::firstOrCreate(
            ['slug' => 'kurta-set'],
            ['name' => 'Women Kurta Set', 'parent_id' => $womenRoot->id, 'position' => 1, 'is_visible' => true]
        );
        $suitCat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'parent_id' => $womenRoot->id, 'position' => 2, 'is_visible' => true]
        );
        $anarkaliCat = Category::firstOrCreate(
            ['slug' => 'anarkali-kurta-sets'],
            ['name' => 'Anarkali Kurta Sets', 'parent_id' => $womenRoot->id, 'position' => 3, 'is_visible' => true]
        );

        $kurtaProd = $this->createActiveProductWithVariant($kurtaCat, 'KURTA1');
        $suitProd = $this->createActiveProductWithVariant($suitCat, 'SUIT1');
        $anarkaliProd = $this->createActiveProductWithVariant($anarkaliCat, 'ANARKALI1');

        // Run bottom SEO & FAQ migration
        $migration = require database_path('migrations/2026_12_05_180000_populate_category_bottom_seo_and_quick_links.php');
        $migration->up();

        // Check Kurta Set page (mega-menu item)
        $kurtaRes = $this->get('/kurta-set');
        $kurtaRes->assertStatus(200);
        $kurtaHtml = $kurtaRes->getContent();
        $this->assertH1FirstInBody($kurtaHtml);

        // Explore Other Categories + Sibling Trending Products shown after grid
        $kurtaRes->assertSee('Explore Other Ethnic Collections');
        $kurtaRes->assertSee('Trending Across Similar Categories');
        $kurtaRes->assertSee($suitCat->name);
        $kurtaRes->assertSee($anarkaliCat->name);
        $kurtaRes->assertSee($suitProd->name);
        $kurtaRes->assertSee($anarkaliProd->name);

        // Bottom SEO Content + Category FAQs + Quick Links + FAQPage schema
        $kurtaRes->assertSee('Handcrafted Pure Cotton Kurta Sets for Daily Elegance');
        $kurtaRes->assertSee('Frequently Asked Questions');
        $kurtaRes->assertSee('What fabric are Dhansree Kurta Sets made from?');
        $kurtaRes->assertSee('Shop by category');

        $schemas = $this->extractJsonLdBlocks($kurtaHtml);
        $types = array_column($schemas, '@type');
        $this->assertContains('FAQPage', $types);
        $this->assertContains('CollectionPage', $types);
        $this->assertContains('BreadcrumbList', $types);

        // Check All Ethnic Wear (/women-fashion) also gets sub-category explore, bottom SEO, FAQs, and quick links
        $rootRes = $this->get('/women-fashion');
        $rootRes->assertStatus(200);
        $this->assertH1FirstInBody($rootRes->getContent());
        $rootRes->assertSee('Explore Other Ethnic Collections');
        $rootRes->assertSee("Shop Pure Cotton Women's Ethnic Wear Online — Dhansree Trends");
        $rootRes->assertSee('Frequently Asked Questions');
        $rootRes->assertSee('Shop by category');
    }

    public function test_bedsheet_category_bottom_explore_section_shows_bedsheet_collections_and_products_not_women_suits(): void
    {
        $womenRoot = Category::firstOrCreate(
            ['slug' => 'women-fashion'],
            ['name' => 'Women Fashion', 'position' => 0, 'is_visible' => true]
        );
        $suitCat = Category::firstOrCreate(
            ['slug' => 'women-suit-set'],
            ['name' => 'Women Suit Set', 'parent_id' => $womenRoot->id, 'position' => 2, 'is_visible' => true]
        );
        $suitProd = $this->createActiveProductWithVariant($suitCat, 'WSS99');
        $suitProd->update(['name' => 'Maroon Chanderi Suit Set UniqueMarker']);

        $bedRoot = Category::firstOrCreate(
            ['slug' => 'jaipuri-bedsheets'],
            ['name' => 'Jaipuri Bedsheets', 'position' => 4, 'is_visible' => true]
        );
        $kingCat = Category::firstOrCreate(
            ['slug' => 'king-size-bedsheets'],
            ['name' => 'King Size (100x108) Bedsheets', 'parent_id' => $bedRoot->id, 'position' => 1, 'is_visible' => true]
        );
        $jumboCat = Category::firstOrCreate(
            ['slug' => 'super-jumbo-bedsheets'],
            ['name' => 'Super Jumbo (120x120) Bedsheets', 'parent_id' => $bedRoot->id, 'position' => 2, 'is_visible' => true]
        );

        $jumboProd = $this->createActiveProductWithVariant($bedRoot, 'JUMBO1');
        $jumboProd->update([
            'name' => 'Royal Super Jumbo 120x120 Pure Cotton Bedsheet',
            'slug' => 'royal-super-jumbo-120x120-pure-cotton-bedsheet',
        ]);
        $kingProd = $this->createActiveProductWithVariant($kingCat, 'KING1');
        $kingProd->update([
            'name' => 'Gulmohar King Size 100x108 Cotton Bedsheet',
            'slug' => 'gulmohar-king-size-100x108-cotton-bedsheet',
        ]);

        // 1. Main /jaipuri-bedsheets page bottom explore section
        $bedRes = $this->get('/jaipuri-bedsheets');
        $bedRes->assertStatus(200);
        $bedRes->assertSee('Shop Jaipuri Bedsheets by Style & Size');
        $bedRes->assertSee('Popular Jaipuri Cotton Bedsheets');
        $bedRes->assertSee('View All Bedsheets');
        $bedRes->assertDontSee('Explore Other Ethnic Collections');
        $bedRes->assertDontSee('Trending Across Similar Categories');
        $bedRes->assertDontSee('Maroon Chanderi Suit Set UniqueMarker');

        $html = $bedRes->getContent();
        $explorePos = strpos($html, 'id="explore-other-categories-heading"');
        $this->assertNotFalse($explorePos, 'Bottom explore section should render on /jaipuri-bedsheets');
        $exploreSection = substr($html, $explorePos);

        $this->assertStringContainsString($kingCat->name, $exploreSection);
        $this->assertStringContainsString($jumboCat->name, $exploreSection);
        $this->assertStringContainsString($jumboProd->name, $exploreSection);
        $this->assertStringContainsString($kingProd->name, $exploreSection);
        $this->assertStringNotContainsString($suitCat->name, $exploreSection);
        $this->assertStringNotContainsString('Maroon Chanderi Suit Set UniqueMarker', $exploreSection);
        $this->assertStringNotContainsString('View All Ethnic Wear', $exploreSection);

        // 2. Bedsheet subcategory page (/king-size-bedsheets) bottom explore section
        $subRes = $this->get('/king-size-bedsheets');
        $subRes->assertStatus(200);
        $subRes->assertSee('Explore Other Bedsheet Collections');
        $subRes->assertSee('Popular Jaipuri Cotton Bedsheets');
        $subRes->assertDontSee('Explore Other Ethnic Collections');
        $subRes->assertDontSee('Maroon Chanderi Suit Set UniqueMarker');
    }
}
