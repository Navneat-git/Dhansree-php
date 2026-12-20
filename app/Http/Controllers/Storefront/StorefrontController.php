<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSettings;
use App\Services\Catalog\SeoRedirectService;
use App\Services\Storefront\CatalogBrowsingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function __construct(
        protected CatalogBrowsingService $catalogService,
        protected SeoRedirectService $seoRedirectService,
        protected \App\Services\Review\ReviewService $reviewService,
    ) {}

    /**
     * Hub 1: Women's Fashion & Ethnic Kurties Homepage
     */
    public function home(): View
    {
        try {
            $data = $this->catalogService->getWomenFashionHomeData();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Storefront home page error: ' . $e->getMessage(), ['exception' => $e]);
            try {
                \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                $data = $this->catalogService->getWomenFashionHomeData();
            } catch (\Throwable $e2) {
                $store = \App\Models\StoreSettings::current();
                $data = [
                    'categories' => \App\Models\Category::whereNull('archived_at')->where('is_visible', true)->orderBy('position')->get(),
                    'featuredProducts' => \App\Models\Product::with(['primaryImage', 'defaultVariant'])
                        ->where('status', \App\Enums\ProductStatus::ACTIVE)
                        ->whereDoesntHave('category', fn($q) => $q->whereIn('slug', array_merge(['jaipuri-bedsheets', 'bedsheets'], CatalogBrowsingService::JEWELLERY_SLUGS))->orWhere('slug', 'like', '%bedsheet%'))
                        ->where('slug', 'not like', '%bedsheet%')
                        ->take(16)->get(),
                    'featuredBlock' => null,
                    'smartLivingCategories' => collect(),
                    'banners' => \App\Models\HomepageBanner::where('is_active', true)->orderBy('position')->get(),
                    'store' => $store,
                    'heroBlock' => null,
                    'quickLinksData' => null,
                    'instagramBlock' => null,
                    'instagramFeed' => collect(),
                    'homeBlocks' => collect(),
                    'homeTabDefs' => [],
                    'homeTabCollections' => [],
                    'bedsheetSpotlightProducts' => collect(),
                    'jewellerySpotlightProducts' => collect(),
                    'categoryImageMap' => [],
                    'homeReviews' => collect(),
                ];
            }
        }

        $homeOgImage = collect($data['banners'] ?? [])->first(fn($b) => !empty($b->image_url))?->image_url
            ?: ($data['store']?->home_hero_image_url ?: null)
            ?: collect($data['featuredProducts'] ?? [])->first()?->primary_image_url
            ?: \App\Support\Seo\SchemaBuilder::defaultOgImage($data['store'] ?? null);

        return view('store.home', [
            'homeBlocks' => $data['homeBlocks'] ?? collect(),
            'categories' => $data['categories'],
            'featuredProducts' => $data['featuredProducts'],
            'featuredBlock' => $data['featuredBlock'] ?? null,
            'homeTabDefs' => $data['homeTabDefs'] ?? [],
            'homeTabCollections' => $data['homeTabCollections'] ?? [],
            'bedsheetSpotlightProducts' => $data['bedsheetSpotlightProducts'] ?? collect(),
            'jewellerySpotlightProducts' => $data['jewellerySpotlightProducts'] ?? collect(),
            'categoryImageMap' => $data['categoryImageMap'] ?? [],
            'homeReviews' => $data['homeReviews'] ?? collect(),
            'smartLivingCategories' => $data['smartLivingCategories'],
            'banners' => $data['banners'],
            'store' => $data['store'],
            'heroBlock' => $data['heroBlock'] ?? null,
            'quickLinksData' => $data['quickLinksData'] ?? null,
            'instagramBlock' => $data['instagramBlock'] ?? null,
            'instagramFeed' => $data['instagramFeed'] ?? collect(),
            'isSmartLivingHub' => false,
            'seoImage' => $homeOgImage,
            'seoTitle' => 'Dhansree Trends — Ethnic Elegance Timeless You',
            'seoDescription' => 'Explore premium handcrafted women kurties, suit sets, and elegant ethnic co-ords. Pure fabrics, exquisite embroidery, and fast shipping across India.',
        ]);
    }

    /**
     * Dedicated Jaipuri Bedsheets Collection Page
     */
    public function jaipuriBedsheets(Request $request, ?string $subcategorySlug = null): View
    {
        $rootCategory = Category::whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])->first();
        $targetCategory = $rootCategory;
        $isSubcat = false;

        $slugToMatch = $subcategorySlug ?: $request->query('category');
        if ($slugToMatch && !in_array($slugToMatch, ['jaipuri-bedsheets', 'bedsheets', 'jaipuri-cotton-bedsheets'], true)) {
            $foundSub = Category::where('slug', $slugToMatch)->whereNull('archived_at')->first();
            if ($foundSub) {
                $targetCategory = $foundSub;
                $isSubcat = true;
            }
        }

        $allBedsheetCatIds = Category::whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])
            ->orWhere('parent_id', $rootCategory?->id)
            ->pluck('id')
            ->filter()
            ->all();
        if ($rootCategory && !in_array($rootCategory->id, $allBedsheetCatIds)) {
            $allBedsheetCatIds[] = $rootCategory->id;
        }

        $store = StoreSettings::current();
        $bedsheetSizes = $store->getBedsheetSizes();

        $allProducts = Product::where('status', \App\Enums\ProductStatus::ACTIVE)
            ->where(function($q) use ($allBedsheetCatIds) {
                if (!empty($allBedsheetCatIds)) {
                    $q->whereIn('category_id', $allBedsheetCatIds);
                }
                $q->orWhere('slug', 'like', '%bedsheet%');
            })
            ->whereDoesntHave('category', function($q) {
                $q->whereIn('slug', ['home-essentials', 'smart-gadgets', 'mobile-accessories', 'car-accessories', 'kitchen-essentials', 'home-and-lifestyle'])
                  ->where('slug', 'not like', '%bedsheet%');
            })
            ->with([
                'category',
                'options.values',
                'variants.optionValues.option',
                'variants.inventoryLevels',
                'images',
            ])
            ->orderBy('ranking')
            ->orderByDesc('id')
            ->get();

        $products = $allProducts;
        $activeSubcatBadge = null;

        if ($isSubcat && $targetCategory) {
            $subProducts = $allProducts->filter(function($p) use ($targetCategory) {
                if ($p->category_id === $targetCategory->id) {
                    return true;
                }
                $tSlug = str_replace('-bedsheets', '', $targetCategory->slug);
                $keywords = array_filter(explode('-', $tSlug));
                $search = strtolower($p->name . ' ' . $p->slug . ' ' . ($p->short_description ?? ''));
                foreach ($keywords as $kw) {
                    if (strlen($kw) > 3 && str_contains($search, $kw)) {
                        return true;
                    }
                }
                return false;
            });

            if ($subProducts->isNotEmpty()) {
                $products = $subProducts;
                $activeSubcatBadge = $targetCategory->name;
            } else {
                $activeSubcatBadge = $targetCategory->name . ' • Fresh Designs Arriving Soon';
            }
        }

        $productCards = $this->catalogService->expandProductsForListing($products);

        // When viewing all bedsheet sizes, interleave cards across sizes (Super Jumbo, King, Queen)
        // so customers see all size types in parallel right from the first few rows
        if (!$isSubcat && $productCards->isNotEmpty()) {
            $productCards = $this->interleaveBedsheetCards($productCards, $bedsheetSizes);
        }

        $bedsheetCat = $targetCategory ?? $rootCategory;
        $bedsheetOgImage = $productCards->first()?->primaryImageUrl
            ?: $products->first()?->primary_image_url
            ?: asset('images/bedsheets/royal_jaipuri_hero.jpg');

        $bedsheetExplore = $this->catalogService->resolveExploreBedsheetCategories($bedsheetCat);

        return view('store.jaipuri-bedsheets', [
            'category' => $bedsheetCat,
            'rootCategory' => $rootCategory,
            'isSubcat' => $isSubcat,
            'activeSubcatBadge' => $activeSubcatBadge,
            'products' => $products,
            'productCards' => $productCards,
            'store' => $store,
            'bedsheetSizes' => $bedsheetSizes,
            'quickLinksData' => $this->catalogService->resolveQuickLinksForCategory($bedsheetCat)
                ?? $this->catalogService->resolveGlobalQuickLinks(),
            'exploreCategories' => $bedsheetExplore['categories'],
            'exploreProductCards' => $bedsheetExplore['productCards'],
            'exploreMeta' => $bedsheetExplore['meta'] ?? null,
            'bottomSeoData' => $bedsheetCat ? $this->catalogService->resolveBottomContentForCategory($bedsheetCat) : null,
            'seoImage' => $bedsheetOgImage,
            'seoTitle' => $targetCategory?->seo_title ?: 'Authentic Jaipuri Pure Cotton Bedsheets | Dhansree Trends',
            'seoDescription' => $targetCategory?->seo_description ?: 'Shop 100% pure cotton handcrafted Jaipuri bedsheets online. Discover traditional Sanganeri & Bagru handblock prints, 210 TC softness, king & queen sizes with matching pillow covers. Free shipping & COD.',
        ]);
    }

    private function isJewelleryCategory(?Category $category): bool
    {
        if (!$category) {
            return false;
        }
        $slug = (string) $category->slug;
        if (in_array($slug, CatalogBrowsingService::JEWELLERY_SLUGS, true) || str_contains($slug, 'jewel')) {
            return true;
        }
        $category->loadMissing('parent');
        $parentSlug = (string) ($category->parent?->slug ?? '');

        return $parentSlug !== ''
            && (in_array($parentSlug, CatalogBrowsingService::JEWELLERY_SLUGS, true) || str_contains($parentSlug, 'jewel'));
    }

    /**
     * Dedicated Imitation & Bridal Jewellery Boutique Page (supports Admin Preview when hidden).
     */
    public function jewellery(Request $request, ?string $subcategorySlug = null): Response
    {
        $store = StoreSettings::current();
        $isLive = $store->isJewelleryEnabled();
        $isAdmin = auth('admin')->check();

        if (!$isLive && !$isAdmin) {
            abort(404);
        }

        $rootCategory = Category::whereNull('archived_at')
            ->whereIn('slug', ['jewellery', 'artificial-jewellery'])
            ->first();
        $targetCategory = $rootCategory;
        $isSubcat = false;

        $slugToMatch = $subcategorySlug ?: $request->query('category');
        if ($slugToMatch && !in_array($slugToMatch, ['jewellery', 'jewelry', 'artificial-jewellery', 'imitation-jewellery'], true)) {
            $foundSub = Category::where('slug', $slugToMatch)->whereNull('archived_at')->first();
            if ($foundSub) {
                $targetCategory = $foundSub;
                $isSubcat = true;
            }
        }

        $subcategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->where(function ($q) use ($rootCategory) {
                if ($rootCategory) {
                    $q->where('parent_id', $rootCategory->id);
                }
                $q->orWhereIn('slug', array_values(array_diff(
                    CatalogBrowsingService::JEWELLERY_SLUGS,
                    ['jewellery', 'jewelry', 'artificial-jewellery', 'imitation-jewellery']
                )));
            })
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->unique('slug')
            ->values();

        $allJewelleryCatIds = $subcategories->pluck('id')->filter()->all();
        if ($rootCategory && !in_array($rootCategory->id, $allJewelleryCatIds, true)) {
            $allJewelleryCatIds[] = $rootCategory->id;
        }

        $allProducts = !empty($allJewelleryCatIds)
            ? Product::where('status', \App\Enums\ProductStatus::ACTIVE)
                ->whereIn('category_id', $allJewelleryCatIds)
                ->with([
                    'category',
                    'options.values',
                    'variants.optionValues.option',
                    'variants.inventoryLevels',
                    'images',
                    'productAttributes',
                ])
                ->orderBy('ranking')
                ->orderByDesc('id')
                ->get()
            : collect();

        $products = $allProducts;
        $activeSubcatBadge = null;

        if ($isSubcat && $targetCategory) {
            $subProducts = $allProducts->filter(function ($p) use ($targetCategory) {
                if ((int) $p->category_id === (int) $targetCategory->id) {
                    return true;
                }
                $search = strtolower($p->name . ' ' . $p->slug . ' ' . ($p->short_description ?? ''));
                $words = array_filter(explode('-', str_replace('ladies-', '', $targetCategory->slug)), fn($w) => strlen($w) > 3);
                foreach ($words as $kw) {
                    if (str_contains($search, $kw)) {
                        return true;
                    }
                }
                return false;
            })->values();

            $products = $subProducts;
            $activeSubcatBadge = $targetCategory->name;
        }

        $categoryCounts = [];
        foreach ($subcategories as $sub) {
            $categoryCounts[$sub->slug] = $allProducts->where('category_id', $sub->id)->count();
        }

        $productCards = $this->catalogService->expandProductsForListing($products);
        $jewelleryCat = $targetCategory ?? $rootCategory;
        $jewelleryOgImage = $productCards->first()?->primaryImageUrl
            ?: $products->first()?->primary_image_url
            ?: \App\Support\Seo\SchemaBuilder::defaultOgImage($store);

        $jewelleryExplore = $this->catalogService->resolveExploreJewelleryCategories($jewelleryCat);

        $response = response()->view('store.jewellery', [
            'category' => $jewelleryCat,
            'rootCategory' => $rootCategory,
            'subcategories' => $subcategories,
            'categoryCounts' => $categoryCounts,
            'isSubcat' => $isSubcat,
            'isAdminPreview' => !$isLive && $isAdmin,
            'activeSubcatBadge' => $activeSubcatBadge,
            'products' => $products,
            'productCards' => $productCards,
            'allProductsCount' => $allProducts->count(),
            'store' => $store,
            'quickLinksData' => $this->catalogService->resolveQuickLinksForCategory($jewelleryCat)
                ?? $this->catalogService->resolveGlobalQuickLinks(),
            'exploreCategories' => $jewelleryExplore['categories'],
            'exploreProductCards' => $jewelleryExplore['productCards'],
            'exploreMeta' => $jewelleryExplore['meta'] ?? null,
            'bottomSeoData' => $jewelleryCat ? $this->catalogService->resolveBottomContentForCategory($jewelleryCat) : null,
            'seoImage' => $jewelleryOgImage,
            'seoRobots' => !$isLive ? 'noindex, nofollow' : null,
            'seoTitle' => $targetCategory?->seo_title ?: 'Artificial & Imitation Jewellery | Kundan & AD Sets | Dhansree',
            'seoDescription' => $targetCategory?->seo_description ?: 'Shop handcrafted imitation jewellery — Kundan sets, American Diamond necklaces, bridal chokers, earrings, mangalsutras, bangles & rings. Skin-friendly alloy with 24K & rose-gold plating.',
        ]);

        if (!$isLive) {
            $response->header('X-Robots-Tag', 'noindex, nofollow')
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        return $response;
    }

    /**
     * Legacy Smart Living Hub: Permanently redirect to Women's Ethnic Fashion homepage
     */
    public function smartLiving(): RedirectResponse
    {
        return redirect()->to('/', 301);
    }

    /**
     * Category collection page
     */
    public function category(string $slug, Request $request): View|RedirectResponse|Response
    {
        // 1. Check for SEO 301 redirects
        $redirect = $this->seoRedirectService->findRedirect('/' . $slug);
        if ($redirect) {
            return redirect()->to($redirect->destination_path, $redirect->status_code ?? 301);
        }

        // Dedicated handler for Jaipuri Bedsheets & all bedsheet subcategories
        $bedsheetRoot = Category::whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])->first();
        $isBedsheetCategory = in_array($slug, ['jaipuri-bedsheets', 'bedsheets', 'jaipuri-cotton-bedsheets'], true);
        if (!$isBedsheetCategory && $bedsheetRoot) {
            $cat = Category::where('slug', $slug)->first();
            if ($cat && ($cat->parent_id === $bedsheetRoot->id || str_contains($cat->slug, 'bedsheet'))) {
                $isBedsheetCategory = true;
            }
        }
        if ($isBedsheetCategory) {
            return $this->jaipuriBedsheets($request, $slug);
        }

        // Dedicated handler for Imitation Jewellery & all jewellery subcategories
        $cat = Category::where('slug', $slug)->first();
        if (in_array($slug, CatalogBrowsingService::JEWELLERY_SLUGS, true) || str_contains($slug, 'jewel') || $this->isJewelleryCategory($cat)) {
            return $this->jewellery($request, $slug);
        }

        // 2. Redirect non-women's fashion categories to homepage (only direct product links remain accessible)
        if (in_array($slug, CatalogBrowsingService::SMART_LIVING_SLUGS, true)) {
            return redirect()->to('/', 301);
        }

        $data = $this->catalogService->getCategoryPageData($slug, $request->all());
        $category = $data['category'];
        $qlMode = strtoupper((string) ($data['categoryContent']?->quick_links_mode ?? 'INHERIT'));
        $catQuickLinks = in_array($qlMode, ['HIDE', 'NONE'], true)
            ? null
            : ($data['quickLinksData'] ?? $this->catalogService->resolveGlobalQuickLinks());

        $catOgImage = collect($data['productCards'] ?? [])->first()?->primaryImageUrl
            ?: collect($data['products']?->items() ?? [])->first()?->primary_image_url
            ?: \App\Support\Seo\SchemaBuilder::defaultOgImage();

        return view('store.category', [
            'category' => $category,
            'categoryContent' => $data['categoryContent'] ?? null,
            'products' => $data['products'],
            'productCards' => $data['productCards'] ?? null,
            'isSmartLivingHub' => $data['isSmartLiving'],
            'filters' => $data['filters'],
            'availableOptions' => $data['availableOptions'] ?? [],
            'selectedOptions' => $data['selectedOptions'] ?? [],
            'quickLinksData' => $catQuickLinks,
            'bottomSeoData' => $data['bottomSeoData'] ?? null,
            'faqs' => $data['faqs'] ?? collect(),
            'exploreCategories' => $data['exploreCategories'] ?? collect(),
            'exploreProductCards' => $data['exploreProductCards'] ?? collect(),
            'store' => StoreSettings::current(),
            'seoImage' => $catOgImage,
            'seoTitle' => $category->seo_title ?: "{$category->name} | Dhansree",
            'seoDescription' => $category->seo_description ?: $category->description ?: "Shop our latest {$category->name} collection.",
        ]);
    }

    /**
     * Curated collection page (gathers products from multiple categories)
     */
    public function collection(string $slug, Request $request): View|RedirectResponse
    {
        // 1. Check for SEO 301 redirects
        $redirect = $this->seoRedirectService->findRedirect('/collections/' . $slug);
        if ($redirect) {
            return redirect()->to($redirect->destination_path, $redirect->status_code ?? 301);
        }

        $data = $this->catalogService->getCollectionPageData($slug, $request->all());
        $collection = $data['collection'];
        $colOgImage = collect($data['productCards'] ?? [])->first()?->primaryImageUrl
            ?: collect($data['products']?->items() ?? [])->first()?->primary_image_url
            ?: \App\Support\Seo\SchemaBuilder::defaultOgImage();

        return view('store.collection', [
            'collection' => $collection,
            'products' => $data['products'],
            'productCards' => $data['productCards'] ?? null,
            'isSmartLivingHub' => $data['isSmartLiving'],
            'filters' => $data['filters'],
            'availableOptions' => $data['availableOptions'] ?? [],
            'selectedOptions' => $data['selectedOptions'] ?? [],
            'quickLinksData' => $data['quickLinksData'] ?? $this->catalogService->resolveGlobalQuickLinks(),
            'bottomSeoData' => $data['bottomSeoData'] ?? null,
            'faqs' => $data['faqs'] ?? collect(),
            'exploreCategories' => $data['exploreCategories'] ?? collect(),
            'exploreProductCards' => $data['exploreProductCards'] ?? collect(),
            'store' => StoreSettings::current(),
            'seoImage' => $colOgImage,
            'seoTitle' => $collection->seo_title ?: "{$collection->name} | Dhansree",
            'seoDescription' => $collection->seo_description ?: $collection->intro ?: "Shop our latest {$collection->name} collection.",
        ]);
    }

    /**
     * Main catalog / shop page (defaults to curated women fashion collection).
     */
    public function shop(Request $request): View|RedirectResponse
    {
        return $this->collection('women-fashion', $request);
    }

    /**
     * Product detail page
     */
    public function product(Request $request, string $slug): \Illuminate\Http\Response|RedirectResponse
    {
        // 1. Check for SEO 301 redirects
        $redirect = $this->seoRedirectService->findRedirect('/product/' . $slug);
        if ($redirect) {
            return redirect()->to($redirect->destination_path, $redirect->status_code ?? 301);
        }

        $data = $this->catalogService->getProductDetailPageData($slug);
        $product = $data['product'];
        $product->loadMissing('category.parent');
        $isHiddenJewelleryProduct = $this->isJewelleryCategory($product->category) && !($data['store']?->isJewelleryEnabled() ?? false);
        if ($isHiddenJewelleryProduct && !auth('admin')->check()) {
            abort(404);
        }

        $googleDiscountService = app(\App\Services\Marketing\GoogleAutomatedDiscountService::class);
        $capturedGoogleDiscount = $googleDiscountService->captureFromRequest($request, $product, $data['store']);
        $googleVariantDiscounts = $googleDiscountService->getActiveDiscountsForProduct($product);

        $reviewsData = $this->reviewService->publicForProduct($product->id, 1, 5);

        $customerReviewState = null;
        if (auth('customer')->check()) {
            /** @var \App\Models\Customer $loggedCustomer */
            $loggedCustomer = auth('customer')->user();
            $customerReviewState = $this->reviewService->customerProductReviewState($loggedCustomer, $product->id);
        }

        $response = response()->view('store.product', [
            'product' => $product,
            'relatedProducts' => $data['relatedProducts'],
            'sizeChart' => $data['sizeChart'] ?? null,
            'isSmartLivingHub' => $data['isSmartLiving'],
            'store' => $data['store'],
            'googleVariantDiscounts' => $googleVariantDiscounts,
            'capturedGoogleDiscount' => $capturedGoogleDiscount,
            'quickLinksData' => $data['quickLinksData'] ?? $this->catalogService->resolveGlobalQuickLinks(),
            'bottomSeoData' => $product->category ? $this->catalogService->resolveBottomContentForCategory($product->category) : null,
            'faqs' => $data['faqs'] ?? collect(),
            'reviewSummary' => $reviewsData['summary'],
            'initialReviews' => $reviewsData['reviews'],
            'reviewsTotal' => $reviewsData['total_items'],
            'reviewsLastPage' => $reviewsData['last_page'],
            'customerReviewState' => $customerReviewState,
            'seoImage' => $product->primary_image_url,
            'seoRobots' => $isHiddenJewelleryProduct ? 'noindex, nofollow' : null,
            'seoTitle' => $product->seo_title ?: "{$product->name} | Dhansree",
            'seoDescription' => $product->seo_description ?: $product->short_description ?: $product->description,
        ]);

        if ($isHiddenJewelleryProduct) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($isHiddenJewelleryProduct || $request->has('pv2') || !empty($googleVariantDiscounts)) {
            $response->header('Cache-Control', 'private, no-store, max-age=0');
        }

        return $response;
    }

    /**
     * Search page
     */
    public function search(Request $request): View
    {
        $query = trim((string) $request->input('q', ''));
        $products = !empty($query)
            ? $this->catalogService->search($query, $request->all())
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 16);

        $productCards = $this->catalogService->expandProductsForListing($products->items());
        $searchOgImg = collect($productCards)->first()?->primaryImageUrl
            ?: collect($products->items())->first()?->primary_image_url
            ?: \App\Support\Seo\SchemaBuilder::defaultOgImage();
        $explore = $this->catalogService->resolveExploreOtherCategories();

        return view('store.search', [
            'query' => $query,
            'products' => $products,
            'productCards' => $productCards,
            'isSmartLivingHub' => false,
            'store' => StoreSettings::current(),
            'quickLinksData' => $this->catalogService->resolveGlobalQuickLinks(),
            'exploreCategories' => $explore['categories'],
            'exploreProductCards' => $explore['productCards'],
            'bottomSeoData' => [
                'eyebrow' => 'Dhansree Collection Explorer',
                'heading' => "Shop Pure Cotton Women's Ethnic Wear & Heritage Bedsheets",
                'body' => "Explore handcrafted Jaipur kurta sets, flattering 3-piece suit sets with dupatta, breezy pure cotton co-ord sets, festive Anarkalis, and 100% pure cotton Jaipuri bedsheets — delivered with Cash on Delivery across India.",
                'highlights' => ['100% Pure Cotton Fabrics', 'COD Available Across India', 'Free Shipping Above ₹999', '7-Day Easy Exchanges'],
            ],
            'faqs' => $this->catalogService->resolveStoreFaqs(8),
            'seoImage' => $searchOgImg,
            'seoTitle' => $query !== '' ? "Search results for '{$query}' | Dhansree" : 'Search Products | Dhansree',
            'seoDescription' => $query !== '' ? "Explore matching women's ethnic wear and Jaipuri bedsheets for '{$query}' at Dhansree Trends." : 'Search handcrafted ethnic kurtas, suit sets, co-ords, and Jaipuri cotton bedsheets at Dhansree Trends.',
        ]);
    }

    /**
     * Render Content Page from database
     */
    protected function renderContentPage(string $key): View
    {
        $page = \App\Models\ContentPage::with(['contentPageSections' => fn($q) => $q->orderBy('position')])
            ->where('key', $key)
            ->where('is_visible', true)
            ->firstOrFail();

        $store = StoreSettings::current();

        return view('store.pages.content', [
            'page' => $page,
            'store' => $store,
            'isSmartLivingHub' => false,
            'quickLinksData' => $this->catalogService->resolveGlobalQuickLinks(),
            'faqs' => $this->catalogService->resolveStoreFaqs(6),
            'bottomSeoData' => [
                'eyebrow' => 'The Dhansree Promise',
                'heading' => 'Authentic Jaipur Craftsmanship, Direct-to-You Value',
                'body' => "Every Dhansree garment and home textile is carefully inspected before dispatch from our Jaipur studio. Enjoy secure prepaid and Cash on Delivery checkout, fast 3–5 day metro delivery, and responsive WhatsApp & email support.",
                'highlights' => ['Direct from Jaipur', 'Verified Fabrics', 'Free Express Shipping > ₹999', 'Responsive Support'],
            ],
            'seoImage' => \App\Support\Seo\SchemaBuilder::defaultOgImage($store),
            'seoTitle' => $page->seo_title ?: "{$page->title} | Dhansree",
            'seoDescription' => $page->seo_description ?: \Illuminate\Support\Str::limit(strip_tags((string) ($page->intro ?? '')), 160),
        ]);
    }

    /**
     * Static Policy and Info Pages
     */
    public function about(): View
    {
        return $this->renderContentPage('ABOUT');
    }

    public function contact(): View
    {
        return $this->renderContentPage('CONTACT');
    }

    public function faq(): View
    {
        $faqGroups = \App\Models\FaqGroup::with(['faqEntries' => fn($q) => $q->where('is_visible', true)->orderBy('position')])
            ->where('is_visible', true)
            ->where('show_on_faq_page', true)
            ->orderBy('position')
            ->get();

        $ungroupedEntries = \App\Models\FaqEntry::where('is_visible', true)
            ->whereNull('group_id')
            ->orderBy('position')
            ->get();

        $page = \App\Models\ContentPage::with(['contentPageSections' => fn($q) => $q->orderBy('position')])
            ->where('key', 'FAQ')
            ->where('is_visible', true)
            ->first();

        $store = StoreSettings::current();

        return view('store.pages.faq', [
            'page' => $page,
            'faqGroups' => $faqGroups,
            'ungroupedEntries' => $ungroupedEntries,
            'store' => $store,
            'isSmartLivingHub' => false,
            'quickLinksData' => $this->catalogService->resolveGlobalQuickLinks(),
            'seoImage' => \App\Support\Seo\SchemaBuilder::defaultOgImage($store),
            'seoTitle' => 'Frequently Asked Questions (FAQ) | Dhansree',
            'seoDescription' => 'Find instant answers to questions regarding orders, payments, shipping times, returns, exchanges, and sizing for Dhansree Trends.',
        ]);
    }

    public function sitemap(): Response
    {
        $jewelleryEnabled = StoreSettings::current()->isJewelleryEnabled();
        $products = \App\Models\Product::with('category.parent')->where('status', 'ACTIVE')->orderBy('updated_at', 'desc')->get();
        $categories = \App\Models\Category::with('parent')->where('is_visible', true)->whereNull('archived_at')->orderBy('position')->get();

        if (!$jewelleryEnabled) {
            $categories = $categories->reject(fn(Category $cat) => $this->isJewelleryCategory($cat))->values();
            $products = $products->reject(fn(Product $prod) => $this->isJewelleryCategory($prod->category))->values();
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        // Core Static & Hub Pages
        $staticRoutes = [
            ['url' => url('/'), 'priority' => '1.0', 'freq' => 'daily'],
            ['url' => url('/shop'), 'priority' => '0.9', 'freq' => 'daily'],
            ['url' => url('/collections/women-fashion'), 'priority' => '0.9', 'freq' => 'daily'],
            ['url' => url('/jaipuri-bedsheets'), 'priority' => '0.9', 'freq' => 'daily'],
            ['url' => url('/catalogue'), 'priority' => '0.8', 'freq' => 'weekly'],
            ['url' => url('/instagram'), 'priority' => '0.7', 'freq' => 'weekly'],
            ['url' => url('/faq'), 'priority' => '0.7', 'freq' => 'weekly'],
            ['url' => url('/about'), 'priority' => '0.6', 'freq' => 'monthly'],
            ['url' => url('/contact'), 'priority' => '0.6', 'freq' => 'monthly'],
            ['url' => url('/privacy-policy'), 'priority' => '0.5', 'freq' => 'monthly'],
            ['url' => url('/terms-of-service'), 'priority' => '0.5', 'freq' => 'monthly'],
            ['url' => url('/returns-and-exchanges'), 'priority' => '0.5', 'freq' => 'monthly'],
            ['url' => url('/shipping-policy'), 'priority' => '0.5', 'freq' => 'monthly'],
        ];
        if ($jewelleryEnabled) {
            $staticRoutes[] = ['url' => url('/jewellery'), 'priority' => '0.9', 'freq' => 'daily'];
        }

        foreach ($staticRoutes as $r) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($r['url']) . "</loc>\n";
            $xml .= '    <changefreq>' . $r['freq'] . "</changefreq>\n";
            $xml .= '    <priority>' . $r['priority'] . "</priority>\n";
            $xml .= "  </url>\n";
        }

        // Categories
        foreach ($categories as $cat) {
            $loc = $this->isJewelleryCategory($cat) && !in_array($cat->slug, ['jewellery', 'artificial-jewellery'], true)
                ? url('/jewellery/' . $cat->slug)
                : url('/' . $cat->slug);
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($loc) . "</loc>\n";
            $xml .= '    <lastmod>' . ($cat->updated_at ? $cat->updated_at->toAtomString() : now()->toAtomString()) . "</lastmod>\n";
            $xml .= "    <changefreq>weekly</changefreq>\n";
            $xml .= "    <priority>0.8</priority>\n";
            $xml .= "  </url>\n";
        }

        // Active Products
        foreach ($products as $prod) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars(url('/product/' . $prod->slug)) . "</loc>\n";
            $xml .= '    <lastmod>' . ($prod->updated_at ? $prod->updated_at->toAtomString() : now()->toAtomString()) . "</lastmod>\n";
            $xml .= "    <changefreq>weekly</changefreq>\n";
            $xml .= "    <priority>0.9</priority>\n";
            if ($prod->primary_image_url) {
                $xml .= "    <image:image>\n";
                $xml .= '      <image:loc>' . htmlspecialchars($prod->primary_image_url) . "</image:loc>\n";
                $xml .= '      <image:title>' . htmlspecialchars($prod->name) . "</image:title>\n";
                $xml .= "    </image:image>\n";
            }
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
        ]);
    }

    public function robots(): Response
    {
        $txt = "User-agent: *\n";
        $txt .= "Allow: /\n";
        $txt .= "Disallow: /admin/\n";
        $txt .= "Disallow: /checkout\n";
        $txt .= "Disallow: /account/\n";
        $txt .= "Disallow: /order-confirmed/\n";

        if (!StoreSettings::current()->isJewelleryEnabled()) {
            $txt .= "Disallow: /jewellery\n";
            $txt .= "Disallow: /jewellery/\n";
            $txt .= "Disallow: /artificial-jewellery\n";
            $txt .= "Disallow: /artificial-jewellery/\n";
            foreach (CatalogBrowsingService::JEWELLERY_SLUGS as $jSlug) {
                if (!in_array($jSlug, ['jewellery', 'artificial-jewellery'], true)) {
                    $txt .= "Disallow: /{$jSlug}\n";
                }
            }
        }

        $txt .= "\n" . 'Sitemap: ' . url('/sitemap.xml') . "\n";

        return response($txt, 200, [
            'Content-Type' => 'text/plain',
        ]);
    }

    public function privacyPolicy(): View
    {
        return $this->renderContentPage('PRIVACY_POLICY');
    }

    public function returnPolicy(): View
    {
        return $this->renderContentPage('RETURN_POLICY');
    }

    public function shippingPolicy(): View
    {
        return $this->renderContentPage('SHIPPING_POLICY');
    }

    public function terms(): View
    {
        return $this->renderContentPage('TERMS');
    }

    /**
     * Interleaves bedsheet listing cards across different size buckets (e.g. 120x120, 100x108, 90x100)
     * so that customers see various sizes in parallel rather than scrolling past one size entirely.
     *
     * @param \Illuminate\Support\Collection<int, \App\Support\Catalog\ProductListingCard> $cards
     * @param array<int, array> $sizesList
     * @return \Illuminate\Support\Collection<int, \App\Support\Catalog\ProductListingCard>
     */
    private function interleaveBedsheetCards(\Illuminate\Support\Collection $cards, array $sizesList): \Illuminate\Support\Collection
    {
        if ($cards->count() <= 1) {
            return $cards;
        }

        $buckets = [];
        foreach ($cards as $card) {
            $search = strtolower(
                $card->name . ' ' .
                ($card->product->short_description ?? '') . ' ' .
                $card->slug . ' ' .
                ($card->selectedVariant?->size_option ?? '') . ' ' .
                ($card->product->primaryVariant?->size_option ?? '')
            );

            $matchedKey = null;

            // 1. Direct key match from configured bedsheet sizes (e.g. 120x120, 100x108, 90x100)
            foreach ($sizesList as $s) {
                $k = strtolower($s['key'] ?? '');
                $kClean = str_replace(['x', 'X', ' ', '-'], '', $k);
                if (
                    str_contains($search, $k) ||
                    str_contains(str_replace([' ', '×', '*'], ['x', 'x', 'x'], $search), $k) ||
                    str_contains($search, $kClean)
                ) {
                    $matchedKey = $s['key'];
                    break;
                }
            }

            // 2. Keyword/dimension heuristic
            if (!$matchedKey) {
                if (str_contains($search, '120') || str_contains($search, 'jumbo')) {
                    $matchedKey = '120x120';
                } elseif (str_contains($search, '100') || str_contains($search, '108') || str_contains($search, 'king')) {
                    $matchedKey = '100x108';
                } elseif (str_contains($search, '90') || str_contains($search, 'queen')) {
                    $matchedKey = '90x100';
                } else {
                    $matchedKey = 'other_' . $card->product->id;
                }
            }

            $buckets[$matchedKey][] = $card;
        }

        // If only one size bucket exists, nothing to interleave
        if (count($buckets) <= 1) {
            return $cards;
        }

        $interleaved = collect();
        $keys = array_keys($buckets);
        $maxItems = max(array_map('count', $buckets));

        for ($i = 0; $i < $maxItems; $i++) {
            foreach ($keys as $k) {
                if (isset($buckets[$k][$i])) {
                    $interleaved->push($buckets[$k][$i]);
                }
            }
        }

        return $interleaved;
    }
}
