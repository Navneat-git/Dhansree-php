<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\ProductVideo;
use App\Models\StoreSettings;
use App\Services\Catalog\AiProductLearningService;
use App\Services\Catalog\AiProductSchemaRegistry;
use App\Services\Catalog\AmazonMainImageAiService;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Catalog\ProductImageService;
use App\Services\Catalog\ProductService;
use App\Services\Catalog\ProductVariantService;
use App\Services\VideoStudio\FfmpegService;
use App\Services\VideoStudio\VideoStudioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AdminProductWebController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly ProductVariantService $variantService,
        private readonly ProductImageService $imageService,
        private readonly CategoryTreeService $treeService,
        private readonly ?AiProductLearningService $learningService = null
    ) {}

    /**
     * Product catalog table list.
     */
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $rawCategoryId = $request->query('category_id');
        $categoryId = ($rawCategoryId === 'uncategorized')
            ? 'uncategorized'
            : ($rawCategoryId ? (int) $rawCategoryId : null);
        $search = $request->query('search');
        $stockStatus = $request->query('stock_status');
        $costStatus = $request->query('cost_status');
        $sort = $request->query('sort', 'updated');

        $products = $this->productService->list([
            'status' => $status,
            'category_id' => $categoryId,
            'search' => $search,
            'stock_status' => $stockStatus,
            'cost_status' => $costStatus,
            'sort' => $sort,
        ], 20);

        $categoryOptions = $this->treeService->toCategoryOptions();
        $parentMap = $this->treeService->getActiveParentMap();

        // Single aggregate query for category counts (respecting active Status tab)
        $countQuery = Product::query();
        if (!empty($status)) {
            $countQuery->where('status', $status);
        }
        $directCounts = $countQuery
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->all();

        $uncategorizedCount = (int) ($directCounts[''] ?? $directCounts[null] ?? 0);
        $statusTotalCount = array_sum(array_map('intval', $directCounts));

        foreach ($categoryOptions as &$opt) {
            $descIds = $this->treeService->descendantIds((int) $opt['id'], $parentMap);
            $sum = 0;
            foreach ($descIds as $did) {
                $sum += (int) ($directCounts[$did] ?? 0);
            }
            $opt['product_count'] = $sum;
        }
        unset($opt);

        // Build clean 1-click quick-filter pills for top-level categories (+ active root's populated children)
        $categoryQuickFilters = array_values(array_filter(
            $categoryOptions,
            fn(array $opt): bool => $opt['depth'] === 1 && ($opt['is_visible'] || $opt['product_count'] > 0)
        ));

        $selectedRootId = null;
        if (is_int($categoryId)) {
            $ancestors = $this->treeService->ancestorIds($categoryId, $parentMap);
            $selectedRootId = empty($ancestors) ? $categoryId : end($ancestors);
        }
        $subCategoryQuickFilters = $selectedRootId !== null
            ? array_values(array_filter(
                $categoryOptions,
                fn(array $opt): bool => (int) ($opt['parent_id'] ?? 0) === (int) $selectedRootId && $opt['product_count'] > 0
            ))
            : [];

        $missingCostFilter = function ($vq) {
            $vq->whereNull('archived_at')
               ->where(fn($cq) => $cq->whereNull('cost_paise')->orWhere('cost_paise', '<=', 0));
        };

        $counts = [
            'all' => Product::count(),
            'active' => Product::where('status', 'ACTIVE')->count(),
            'draft' => Product::where('status', 'DRAFT')->count(),
            'archived' => Product::where('status', 'ARCHIVED')->count(),
            'missing_cost' => Product::where('status', '!=', 'ARCHIVED')
                ->whereHas('variants', $missingCostFilter)
                ->count(),
            'missing_cost_active' => Product::where('status', 'ACTIVE')
                ->whereHas('variants', $missingCostFilter)
                ->count(),
            'status_total' => $statusTotalCount,
            'uncategorized' => $uncategorizedCount,
        ];

        return view('admin.catalog.products.index', [
            'products' => $products,
            'categoryOptions' => $categoryOptions,
            'categoryQuickFilters' => $categoryQuickFilters,
            'subCategoryQuickFilters' => $subCategoryQuickFilters,
            'selectedRootId' => $selectedRootId,
            'status' => $status,
            'categoryId' => $categoryId,
            'search' => $search,
            'stockStatus' => $stockStatus,
            'costStatus' => $costStatus,
            'sort' => $sort,
            'counts' => $counts,
        ]);
    }

    private function resolveDefaultCouponConfig(StoreSettings $store): ?array
    {
        $defaultCoupon = $store->getDefaultCoupon();
        if (!$defaultCoupon) {
            return null;
        }

        $isPct = $defaultCoupon->type === \App\Enums\CouponType::PERCENTAGE;
        $rawVal = (float) $defaultCoupon->value;
        $rate = $isPct ? ($rawVal / 10000) : 0.0;
        $percentLabel = $isPct ? rtrim(rtrim(number_format($rawVal / 100, 2), '0'), '.') : null;
        $fixedRupees = !$isPct ? ($rawVal / 100) : 0.0;

        return [
            'code' => $defaultCoupon->code,
            'type' => $isPct ? 'PERCENTAGE' : 'FIXED_AMOUNT',
            'rate' => $rate,
            'percent_label' => $percentLabel,
            'fixed_rupees' => $fixedRupees,
            'label' => $isPct ? "{$percentLabel}% OFF" : '₹' . number_format($fixedRupees, 0) . ' OFF',
        ];
    }

    /**
     * Fast product create form.
     */
    public function create(): View
    {
        $categoryOptions = $this->treeService->toCategoryOptions();
        $store = StoreSettings::current();

        return view('admin.catalog.products.create', [
            'categoryOptions' => $categoryOptions,
            'defaultGstRateBps' => $store->default_gst_rate_bps ?? 1800,
            'defaultCouponConfig' => $this->resolveDefaultCouponConfig($store),
            'defaultMarkup' => 1.7,
            'defaultMrpAddon' => 1200,
        ]);
    }

    /**
     * Download CSV template for AI-generated product drafts (Women Clothing or Bedsheets).
     */
    public function downloadAiTemplate(Request $request): StreamedResponse
    {
        $rawType = strtolower(trim((string) $request->query('type', 'women')));
        $type = match ($rawType) {
            'bedsheet', 'bedsheets' => 'bedsheet',
            'jewellery', 'jewelry' => 'jewellery',
            default => 'women',
        };

        $templates = [
            'women' => [
                'filename' => 'dhansree-women-clothing-ai-template.csv',
                'columns' => [
                    'name' => 'Women Cherry Embroidered Pure Cotton Farshi Salwar Suit Set with Dupatta',
                    'slug' => 'women-cherry-embroidered-cotton-farshi-salwar-suit-set',
                    'category_slug' => 'women-suit-set',
                    'brand' => 'Dhansree Trends',
                    'card_shape' => 'PORTRAIT',
                    'hsn_code' => '6204',
                    'gst_rate_bps' => '500',
                    'estimated_weight_grams' => '450',
                    'short_description' => 'Pure 60x60 Jaipur cotton farshi salwar suit set with cherry pintuck embroidery and breathable mulmul dupatta.',
                    'description' => "Elevate your ethnic wardrobe with this handcrafted cotton ensemble designed in Jaipur.\n\nKey Features:\n- Kurta Silhouette: Relaxed straight cut with pintuck yoke detailing.\n- Fabric: 100% breathable 60x60 pure cotton.\n- Bottom Wear: Comfort-fit farshi salwar with elasticated waist.\n- Dupatta: 2.25m soft mulmul cotton dupatta.",
                    'seo_title' => 'Cherry Embroidered Cotton Farshi Salwar Suit Set | Dhansree',
                    'seo_description' => 'Shop pure 60x60 cotton cherry embroidered farshi salwar suit set with pintuck detailing and soft dupatta. Handcrafted in Jaipur with COD across India.',
                    'color_options' => 'Pink',
                    'size_options' => 'M, L, XL, XXL',
                    'spec_fabric' => 'Pure Cotton 60x60',
                    'spec_style' => 'Farshi Salwar Suit Set with Dupatta',
                    'spec_pattern' => 'Cherry Embroidery with Pintuck Detailing',
                    'spec_neckline' => 'Round Keyhole Neck',
                    'spec_sleeves' => 'Three-Quarter Sleeves',
                    'spec_bottom_type' => 'Relaxed Farshi Salwar with Elasticated Waist',
                    'spec_dupatta' => '2.25m Soft Cotton Mulmul Dupatta',
                    'spec_color' => 'Pink',
                    'spec_occasion' => 'Festive Wear, Family Gatherings, Office & Everyday Styling',
                    'spec_wash_care' => 'Gentle Hand Wash Separately in Cold Water',
                    'spec_country_of_origin' => 'Jaipur, Rajasthan, India',
                    'faq_1_question' => 'Is the fabric 100% pure breathable cotton?',
                    'faq_1_answer' => 'Yes, this suit set is crafted from soft 60x60 pure cotton suited for Indian weather.',
                    'faq_2_question' => 'Does this suit set include a dupatta?',
                    'faq_2_answer' => 'Yes, it includes the embroidered kurta, matching bottom, and a coordinated cotton dupatta.',
                    'faq_3_question' => 'How should I wash this garment?',
                    'faq_3_answer' => 'Gentle hand wash separately in cold water with mild detergent and dry in shade.',
                ],
            ],
            'bedsheet' => [
                'filename' => 'dhansree-bedsheet-ai-template.csv',
                'columns' => [
                    'name' => 'Jaipuri Sanganeri Floral Pure Cotton King Size Bedsheet (100 x 108 Inches) with 2 Pillow Covers',
                    'slug' => 'jaipuri-sanganeri-floral-cotton-king-bedsheet-100x108',
                    'category_slug' => 'sanganeri-bedsheets',
                    'brand' => 'Dhansree',
                    'card_shape' => 'PORTRAIT',
                    'hsn_code' => '63022190',
                    'gst_rate_bps' => '500',
                    'estimated_weight_grams' => '1050',
                    'short_description' => '100% pure breathable cotton king size Jaipuri bedsheet (100 x 108 inches) in heritage Sanganeri floral print with 2 matching pillow covers.',
                    'description' => "Give your bedroom a serene Pink City makeover with this handcrafted Sanganeri floral cotton bedsheet.\n\nKey Highlights:\n- Generous King Size Fit: 100 x 108 inches with easy tuck-in.\n- Pure Cotton Weave: Soft, breathable, skin-friendly cotton for all-season comfort.\n- Complete Set: Includes 2 coordinated pillow covers.",
                    'seo_title' => 'Sanganeri Floral Cotton King Size Bedsheet 100x108 | Dhansree',
                    'seo_description' => 'Shop 100% pure cotton Jaipuri Sanganeri floral king size bedsheet (100x108 inches) with 2 matching pillow covers. Soft, breathable, and COD available.',
                    'design_options' => 'D1',
                    'size_options' => 'King Size (100x108)',
                    'spec_fabric' => '100% Pure Cotton (Jaipuri Cotton)',
                    'spec_craft_print' => 'Sanganeri Handblock Floral Print',
                    'spec_bedsheet_size' => '100 x 108 Inches (King Size)',
                    'spec_bedsheet_type' => 'Double / King Size Flat Bedsheet',
                    'spec_pillow_covers' => '2 Matching Pillow Covers (18 x 28 Inches)',
                    'spec_set_includes' => '1 King Bedsheet + 2 Pillow Covers',
                    'spec_usage' => 'Master Bedroom, Guest Room & Everyday Comfort',
                    'spec_wash_care' => 'Cold Gentle Wash Separately, Dry in Shade',
                    'spec_country_of_origin' => 'Jaipur, Rajasthan, India',
                    'faq_1_question' => 'What are the exact dimensions of the bedsheet and pillow covers?',
                    'faq_1_answer' => 'The bedsheet measures 100 x 108 inches (King Size) and comes with 2 matching 18 x 28 inch pillow covers.',
                    'faq_2_question' => 'Will the colors fade after washing?',
                    'faq_2_answer' => 'Wash gently in cold water separately on the first wash with mild detergent and dry in shade to preserve color vibrancy.',
                    'faq_3_question' => 'Is this 100% pure cotton?',
                    'faq_3_answer' => 'Yes, it is woven from breathable pure cotton suited for year-round comfort.',
                ],
            ],
            'jewellery' => [
                'filename' => 'dhansree-jewellery-ai-template.csv',
                'columns' => [
                    'name' => 'Royal Bridal Kundan & Pearl Meenakari Choker Necklace Set with Earrings',
                    'slug' => 'royal-bridal-kundan-pearl-choker-necklace-set',
                    'category_slug' => 'kundan-jewellery',
                    'brand' => 'Dhansree',
                    'card_shape' => 'PORTRAIT',
                    'hsn_code' => '7117',
                    'gst_rate_bps' => '300',
                    'estimated_weight_grams' => '110',
                    'short_description' => 'Handcrafted Rajasthani imitation Kundan & pearl choker necklace set in antique gold plating with matching jhumka earrings.',
                    'description' => "Complete your wedding and festive look with this exquisite handcrafted artificial Kundan choker set.\n\nKey Highlights:\n- Heritage Craftsmanship: Hand-set faux Kundan stones & lustrous pearl drops.\n- Skin-Friendly Plating: Nickel-free brass alloy in antique 24K matte gold finish.\n- Package Contents: 1 Choker Necklace + 1 Pair of Matching Earrings.",
                    'seo_title' => 'Bridal Kundan & Pearl Imitation Choker Set | Dhansree',
                    'seo_description' => 'Shop handcrafted artificial Kundan & pearl choker necklace set with matching earrings. Skin-friendly antique gold plating & Pan-India COD.',
                    'color_options' => 'Gold & Pearl White',
                    'size_options' => 'Free Size',
                    'spec_jewellery_type' => 'Imitation Kundan Choker Necklace Set',
                    'spec_base_metal' => 'Skin-Friendly Brass Alloy',
                    'spec_plating' => '24K Antique Matte Gold Plated',
                    'spec_stone_type' => 'Hand-Set Kundan & Faux Pearls',
                    'spec_closure_type' => 'Adjustable Silk Drawstring Dori & Push-Back Earrings',
                    'spec_color' => 'Gold & Pearl White',
                    'spec_occasion' => 'Wedding, Bridal, Sangeet & Festive Celebrations',
                    'spec_ideal_for' => 'Women & Girls',
                    'spec_care_instructions' => 'Keep away from perfume and moisture; wipe with dry cloth and store in zip pouch',
                    'spec_country_of_origin' => 'Jaipur, Rajasthan, India',
                    'faq_1_question' => 'Is this real gold or imitation jewellery?',
                    'faq_1_answer' => 'This is handcrafted artificial/imitation jewellery made from brass alloy with 24K antique gold-toned plating.',
                    'faq_2_question' => 'Is it safe for sensitive skin?',
                    'faq_2_answer' => 'Yes, our imitation jewellery is nickel-free, lead-free, and comfortable for long festive wear.',
                    'faq_3_question' => 'How should I store this jewellery set?',
                    'faq_3_answer' => 'Store in an airtight box or zip pouch away from water, sprays, and perfumes to maintain its shine.',
                ],
            ],
        ];

        $selected = $templates[$type];

        return response()->streamDownload(function () use ($selected) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_keys($selected['columns']));
            fputcsv($out, array_values($selected['columns']));
            fclose($out);
        }, $selected['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * AJAX live duplicate check for Product URL slug.
     */
    public function checkSlug(Request $request): JsonResponse
    {
        $rawSlug = trim((string) $request->query('slug', ''));
        $name = trim((string) $request->query('name', ''));
        $sku = trim((string) $request->query('sku', ''));
        $ignoreId = $request->query('ignore_id') ? (int) $request->query('ignore_id') : null;

        if ($rawSlug === '' && $name === '') {
            return response()->json([
                'slug' => '',
                'available' => true,
                'message' => '',
            ]);
        }

        $normalized = $rawSlug !== ''
            ? \App\Services\Catalog\SlugService::slugify($rawSlug)
            : \App\Services\Catalog\SlugService::slugWithSku($name, $sku);

        $conflict = Product::where('slug', $normalized)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->first(['id', 'name', 'slug']);

        return response()->json([
            'slug' => $normalized,
            'available' => $conflict === null,
            'url' => '/product/' . $normalized,
            'conflict_product_name' => $conflict?->name,
            'message' => $conflict
                ? "Duplicate URL! /product/{$normalized} is already used by \"{$conflict->name}\". Please change the SKU or URL slug."
                : "Unique URL available: /product/{$normalized}",
        ]);
    }

    /**
     * Fast product store.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'slug' => [
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $trimmed = trim((string) $value);
                    if ($trimmed === '') {
                        return;
                    }
                    $normalized = \App\Services\Catalog\SlugService::slugify($trimmed);
                    $existing = Product::where('slug', $normalized)->first(['id', 'name']);
                    if ($existing) {
                        $fail("The product URL '/product/{$normalized}' is already used by \"{$existing->name}\". Please choose a unique URL or SKU.");
                    }
                },
            ],
            'category_id' => 'required|integer|exists:categories,id',
            'card_shape' => 'nullable|string|in:PORTRAIT,SQUARE,portrait,square',
            'sku' => 'nullable|string|max:64',
            'price_rupees' => 'required|numeric|min:0',
            'mrp_rupees' => 'nullable|numeric|min:0',
            'cost_rupees' => 'nullable|numeric|min:0',
            'markup_multiplier' => 'nullable|numeric|min:0.1|max:50',
            'initial_stock' => 'nullable|integer|min:0',
            'hsn_code' => 'nullable|string|max:8',
            'gst_rate_bps' => 'nullable|integer',
            'brand' => 'nullable|string|max:80',
            'ranking' => 'nullable|integer|min:1|max:999999',
            'short_description' => 'nullable|string|max:300',
            'description' => 'nullable|string',
        ]);

        $adminUser = $request->attributes->get('admin_user');

        try {
            $product = $this->productService->create(
                $validated,
                $adminUser?->id,
                $request
            );

            return redirect()->route('admin.products.edit', $product)
                ->with('success', "Product '{$product->name}' created successfully as draft.");
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Comprehensive product edit dashboard.
     */
    public function edit(Product $product): View
    {
        $detail = $this->productService->detail($product->id);
        $categoryOptions = $this->treeService->toCategoryOptions();
        $store = StoreSettings::current();
        $productContent = \App\Models\ProductContent::where('product_id', $product->id)->first();
        $customFaqs = \App\Models\FaqEntry::where('product_id', $product->id)->orderBy('position')->get();
        $quickLinkGroups = \App\Models\QuickLinkGroup::where('is_visible', true)->orderBy('position')->get();

        return view('admin.catalog.products.edit', [
            'product' => $detail,
            'categoryOptions' => $categoryOptions,
            'store' => $store,
            'defaultCouponConfig' => $this->resolveDefaultCouponConfig($store),
            'suggestedBaseSku' => $this->variantService->suggestBaseSku($detail),
            'publishIssues' => $detail->publish_issues ?? [],
            'productContent' => $productContent,
            'customFaqs' => $customFaqs,
            'quickLinkGroups' => $quickLinkGroups,
        ]);
    }

    /**
     * Update product details & SEO.
     */
    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'slug' => [
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($product) {
                    $trimmed = trim((string) $value);
                    if ($trimmed === '') {
                        return;
                    }
                    $normalized = \App\Services\Catalog\SlugService::slugify($trimmed);
                    $existing = Product::where('slug', $normalized)
                        ->where('id', '!=', $product->id)
                        ->first(['id', 'name']);
                    if ($existing) {
                        $fail("The product URL '/product/{$normalized}' is already used by \"{$existing->name}\". Please choose a unique URL.");
                    }
                },
            ],
            'category_id' => 'nullable|integer|exists:categories,id',
            'card_shape' => 'nullable|string|in:PORTRAIT,SQUARE,portrait,square',
            'brand' => 'nullable|string|max:80',
            'ranking' => 'nullable|integer|min:1|max:999999',
            'short_description' => 'nullable|string|max:300',
            'description' => 'nullable|string',
            'hsn_code' => 'nullable|string|max:8',
            'gst_rate_bps' => 'nullable|integer',
            'seo_title' => 'nullable|string|max:120',
            'seo_description' => 'nullable|string|max:320',
            'version' => 'nullable|integer',
        ]);

        $adminUser = $request->attributes->get('admin_user');

        if (!empty($validated['description']) && preg_match('#</?(?:p|br|ul|ol|li|strong|b|em|i)\b[^>]*>#i', (string) $validated['description']) === 1) {
            $validated['description'] = AiProductSchemaRegistry::sanitizeDescriptionHtml((string) $validated['description']);
        }

        try {
            $updatedProduct = $this->productService->update(
                $product,
                $validated,
                $adminUser?->id,
                $request
            );

            ($this->learningService ?? app(AiProductLearningService::class))->syncFromUpdatedProduct($updatedProduct);

            return redirect()->route('admin.products.edit', $product)
                ->with('success', 'Product details updated successfully.');
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Quick update product ranking.
     */
    public function updateRanking(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ranking' => 'nullable|integer|min:1|max:999999',
        ]);

        $ranking = !empty($validated['ranking']) ? (int) $validated['ranking'] : null;
        $product->update(['ranking' => $ranking]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'ranking' => $ranking,
                'message' => 'Ranking updated successfully.',
            ]);
        }

        return back()->with('success', "Ranking updated for '{$product->name}'.");
    }

    /**
     * Publish product.
     */
    public function publish(Request $request, Product $product): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->productService->publish($product, $adminUser?->id, $request);
            return back()->with('success', "Product '{$product->name}' is now ACTIVE and visible on the storefront.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Unpublish product.
     */
    public function unpublish(Request $request, Product $product): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->productService->unpublish($product, $adminUser?->id, $request);
            return back()->with('success', "Product '{$product->name}' is now in DRAFT status.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Archive product.
     */
    public function archive(Request $request, Product $product): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->productService->archive($product, $adminUser?->id, $request);
            return redirect()->route('admin.products.index')
                ->with('success', "Product '{$product->name}' was archived.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Restore product.
     */
    public function restore(Request $request, Product $product): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->productService->restore($product, $adminUser?->id, $request);
            return back()->with('success', "Product '{$product->name}' was restored to DRAFT.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Add single variant.
     */
    public function storeVariant(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => 'nullable|string|max:64',
            'price_rupees' => 'required|numeric|min:0',
            'mrp_rupees' => 'nullable|numeric|min:0',
            'cost_rupees' => 'nullable|numeric|min:0',
            'weight_grams' => 'nullable|integer|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'option_value_ids' => 'nullable|array',
            'option_value_ids.*' => 'integer|exists:product_option_values,id',
        ]);

        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->variantService->createVariant($product, $validated, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', 'Variant added successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->withInput()
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Update single variant.
     */
    public function updateVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:64',
            'price_rupees' => 'required|numeric|min:0',
            'mrp_rupees' => 'nullable|numeric|min:0',
            'cost_rupees' => 'nullable|numeric|min:0',
            'weight_grams' => 'nullable|integer|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
        ]);

        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->variantService->updateVariant($variant, $validated, $adminUser?->id, $request);
            $fresh = $variant->fresh();
            return redirect()->route('admin.products.edit', ['product' => $variant->product_id, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "Variant '{$fresh->sku}' updated successfully (Stock on-hand: {$fresh->stock_on_hand}).");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $variant->product_id, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Delete single variant.
     */
    public function destroyVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');
        $productId = $variant->product_id;
        $sku = $variant->sku;

        try {
            $this->variantService->deleteVariant($variant, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "Variant '{$sku}' deleted successfully.");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Delete all variants of a product.
     */
    public function destroyAllVariants(Request $request, Product $product): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $count = $this->variantService->deleteAllVariants($product, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "All {$count} variant(s) deleted successfully. You can now generate the variant matrix with clean SKUs.");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Bulk update stock quantity across all variants of a product.
     */
    public function bulkStock(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'bulk_stock_quantity' => 'required|integer|min:0',
        ]);

        $adminUser = $request->attributes->get('admin_user');

        try {
            $count = $this->variantService->bulkUpdateStock($product, (int) $validated['bulk_stock_quantity'], $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "Stock set to {$validated['bulk_stock_quantity']} for all {$count} variant(s).");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Bulk update cost price across all live variants of a product.
     */
    public function bulkCost(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'bulk_cost_rupees' => 'nullable|numeric|min:0',
        ]);

        $adminUser = $request->attributes->get('admin_user');
        $costRupees = ($validated['bulk_cost_rupees'] !== null && $validated['bulk_cost_rupees'] !== '')
            ? (float) $validated['bulk_cost_rupees']
            : null;

        try {
            $count = $this->variantService->bulkUpdateCost($product, $costRupees, $adminUser?->id, $request);
            $costLabel = $costRupees !== null ? '₹' . number_format($costRupees, 2) : 'cleared';
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "Cost price updated ({$costLabel}) for all {$count} variant(s).");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Archive variant.
     */
    public function archiveVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->variantService->archiveVariant($variant, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $variant->product_id, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "Variant '{$variant->sku}' archived.");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $variant->product_id, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Restore variant.
     */
    public function restoreVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->variantService->restoreVariant($variant, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $variant->product_id, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "Variant '{$variant->sku}' restored.");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $variant->product_id, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Sync product options & values.
     */
    public function syncOptions(Request $request, Product $product): RedirectResponse
    {
        $rawOptions = $request->input('options', []);
        $formatted = [];

        foreach ($rawOptions as $opt) {
            $name = trim($opt['name'] ?? '');
            $valuesStr = $opt['values'] ?? '';
            $values = array_filter(array_map('trim', explode(',', (string) $valuesStr)));

            if ($name !== '' && !empty($values)) {
                $formatted[] = [
                    'name' => $name,
                    'values' => array_values($values),
                ];
            }
        }

        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->variantService->syncOptions($product, $formatted, $adminUser?->id, $request);
            $message = empty($formatted)
                ? 'Product options removed. Product configured without variations.'
                : 'Product options and values saved.';
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', $message);
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Auto-generate variant matrix.
     */
    public function generateVariants(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'price_rupees' => 'required|numeric|min:0',
            'mrp_rupees' => 'nullable|numeric|min:0',
            'cost_rupees' => 'nullable|numeric|min:0',
            'base_sku' => 'nullable|string|max:40',
            'default_stock' => 'nullable|integer|min:0',
        ]);

        $adminUser = $request->attributes->get('admin_user');
        $defaultStock = isset($validated['default_stock']) ? (int) $validated['default_stock'] : 0;
        $defaultCost = isset($validated['cost_rupees']) && $validated['cost_rupees'] !== '' && $validated['cost_rupees'] !== null
            ? (float) $validated['cost_rupees']
            : null;

        try {
            $created = $this->variantService->generateVariantMatrix(
                $product,
                (float) $validated['price_rupees'],
                (float) ($validated['mrp_rupees'] ?: $validated['price_rupees']),
                $validated['base_sku'] ?? null,
                $adminUser?->id,
                $request,
                $defaultStock,
                $defaultCost
            );

            $count = count($created);
            $stockMsg = $defaultStock > 0 ? " with stock initialized to {$defaultStock}" : "";
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('success', "{$count} variant(s) generated successfully{$stockMsg}.");
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'variants'])
                ->with('active_tab', 'variants')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Upload product image.
     */
    public function uploadImage(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'images' => 'nullable|array',
            'images.*' => 'file|max:10240', // 10 MB per image
            'image' => 'nullable|file|max:10240', // Backwards compatibility
            'alt_text' => 'nullable|string|max:160',
            'variant_ids' => 'nullable|array',
            'variant_ids.*' => 'integer|exists:product_variants,id',
            'option_value_ids' => 'nullable|array',
            'option_value_ids.*' => 'integer|exists:product_option_values,id',
            'is_actual_product_image' => 'nullable|boolean',
        ]);

        $files = [];
        if ($request->hasFile('images')) {
            $files = array_filter((array) $request->file('images'));
        } elseif ($request->hasFile('image')) {
            $single = $request->file('image');
            if ($single) {
                $files = [$single];
            }
        }

        if (empty($files)) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', 'Please select at least one valid image file to upload.');
        }

        $adminUser = $request->attributes->get('admin_user');
        $altText = $request->input('alt_text', $product->name);
        $variantIds = $request->input('variant_ids', []);
        $optionValueIds = $request->input('option_value_ids', []);
        $isActualProductImage = $request->boolean('is_actual_product_image');
        $isAmazonMainImage = $request->boolean('is_amazon_main_image');

        try {
            $uploadedCount = 0;
            foreach ($files as $file) {
                if ($file && $file->isValid()) {
                    $this->imageService->addImage(
                        $product,
                        $file,
                        $altText,
                        $variantIds,
                        $optionValueIds,
                        $adminUser?->id,
                        $request,
                        $isActualProductImage,
                        $isAmazonMainImage
                    );
                    $uploadedCount++;
                }
            }

            $message = $uploadedCount === 1
                ? 'Product image uploaded successfully.'
                : "{$uploadedCount} product images uploaded successfully.";

            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', $message);
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Update product image assignments (alt text, variants, and option values).
     */
    public function updateImage(Request $request, ProductImage $image): RedirectResponse
    {
        $request->validate([
            'alt_text' => 'nullable|string|max:160',
            'variant_ids' => 'nullable|array',
            'variant_ids.*' => 'integer|exists:product_variants,id',
            'option_value_ids' => 'nullable|array',
            'option_value_ids.*' => 'integer|exists:product_option_values,id',
            'is_actual_product_image' => 'nullable|boolean',
        ]);

        $adminUser = $request->attributes->get('admin_user');
        $product = Product::findOrFail($image->product_id);

        try {
            $variantIds = array_map('intval', $request->input('variant_ids', []));
            $optionValueIds = array_map('intval', $request->input('option_value_ids', []));
            $isActualProductImage = $request->boolean('is_actual_product_image');

            $this->imageService->updateImage(
                $image,
                (string) $request->input('alt_text', $image->alt_text ?? ''),
                $variantIds,
                $optionValueIds,
                $adminUser?->id,
                $request,
                $isActualProductImage
            );

            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Image variant and color assignments saved successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Delete product image (supports AJAX JSON to avoid page reload / scroll reset, or redirect fallback).
     */
    public function deleteImage(Request $request, ProductImage $image): RedirectResponse|JsonResponse
    {
        $adminUser = $request->attributes->get('admin_user');
        $productId = $image->product_id;
        $deletedId = $image->id;

        try {
            $this->imageService->deleteImage($image, $adminUser?->id, $request);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Product image deleted.',
                    'deleted_ids' => [$deletedId],
                    'remaining_count' => ProductImage::where('product_id', $productId)->count(),
                ]);
            }

            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Product image deleted.');
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Bulk delete multiple product images at once without losing scroll position.
     */
    public function bulkDeleteImages(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'image_ids' => ['required', 'array', 'min:1'],
            'image_ids.*' => ['integer', 'min:1'],
        ]);

        $adminUser = $request->attributes->get('admin_user');

        try {
            $deletedIds = $this->imageService->bulkDeleteImages(
                $product,
                $validated['image_ids'],
                $adminUser?->id,
                $request
            );
            $count = count($deletedIds);
            $msg = $count . ' product ' . \Illuminate\Support\Str::plural('image', $count) . ' deleted.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'deleted_ids' => $deletedIds,
                    'remaining_count' => ProductImage::where('product_id', $product->id)->count(),
                ]);
            }

            return redirect()->route('admin.products.edit', ['product' => $product->id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', $msg);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()->route('admin.products.edit', ['product' => $product->id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Set product image as primary.
     */
    public function setPrimaryImage(Request $request, ProductImage $image): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user');
        $productId = $image->product_id;

        try {
            $this->imageService->setPrimary($image, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Primary image updated.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Move product image position up or down.
     */
    public function moveImage(Request $request, ProductImage $image, string $direction): RedirectResponse
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            abort(400, 'Invalid move direction.');
        }

        $adminUser = $request->attributes->get('admin_user');
        $productId = $image->product_id;

        try {
            $this->imageService->movePosition($image, $direction, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Image order updated successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Generate an Amazon-compliant pure #FFFFFF white-background main image via AI from a single ProductImage.
     */
    public function generateAmazonMainImage(Request $request, ProductImage $image, AmazonMainImageAiService $aiService): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'provider' => 'nullable|string|in:auto,gemini,openai',
            'mode' => 'nullable|string|in:model_studio,white_bg_clean',
            'quality' => 'nullable|string|in:low,medium,high',
            'custom_prompt' => 'nullable|string|max:600',
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $adminUser = $request->attributes->get('admin_user');
        $product = Product::findOrFail($image->product_id);

        try {
            $res = $aiService->generateFromProductImage(
                product: $product,
                sourceImage: $image,
                provider: (string) ($validated['provider'] ?? 'auto'),
                mode: (string) ($validated['mode'] ?? 'model_studio'),
                customPrompt: (string) ($validated['custom_prompt'] ?? ''),
                adminUserId: $adminUser?->id,
                request: $request,
                quality: (string) ($validated['quality'] ?? 'medium')
            );

            $generated = $res['image'];
            $msg = "Amazon White-BG main image generated ({$generated->width}×{$generated->height} px via {$res['provider']} / {$res['model']}).";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'image_id' => $generated->id,
                    'url' => $generated->url,
                    'width' => $generated->width,
                    'height' => $generated->height,
                ]);
            }

            return redirect()->route('admin.products.edit', ['product' => $product->id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', $msg);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()->route('admin.products.edit', ['product' => $product->id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', 'AI image generation failed: ' . $e->getMessage());
        }
    }

    /**
     * Generate missing Amazon pure-white-background main images via AI for all color variations of a product.
     */
    public function generateAmazonMissingImages(Request $request, Product $product, AmazonMainImageAiService $aiService): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'provider' => 'nullable|string|in:auto,gemini,openai',
            'mode' => 'nullable|string|in:model_studio,white_bg_clean',
            'quality' => 'nullable|string|in:low,medium,high',
            'custom_prompt' => 'nullable|string|max:600',
            'force' => 'nullable|boolean',
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $adminUser = $request->attributes->get('admin_user');
        $result = $aiService->generateMissingForProduct(
            product: $product,
            provider: (string) ($validated['provider'] ?? 'auto'),
            mode: (string) ($validated['mode'] ?? 'model_studio'),
            customPrompt: (string) ($validated['custom_prompt'] ?? ''),
            force: (bool) ($validated['force'] ?? false),
            adminUserId: $adminUser?->id,
            request: $request,
            quality: (string) ($validated['quality'] ?? 'medium')
        );

        $count = count($result['generated']);
        $errText = implode(' ', $result['errors']);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $count > 0 || empty($result['errors']),
                'generated_count' => $count,
                'skipped' => $result['skipped'],
                'errors' => $result['errors'],
            ], $count === 0 && !empty($result['errors']) ? 422 : 200);
        }

        $redirect = redirect()->route('admin.products.edit', ['product' => $product->id, 'tab' => 'media'])
            ->with('active_tab', 'media');

        if ($count > 0) {
            $msg = "Generated {$count} Amazon Pure White-BG main " . Str::plural('image', $count) . ($result['skipped'] > 0 ? " ({$result['skipped']} color(s) already ready)." : '.');
            if ($errText !== '') {
                $msg .= ' Warnings: ' . $errText;
            }
            return $redirect->with('success', $msg);
        }

        if ($errText !== '') {
            return $redirect->with('error', 'AI image generation failed: ' . $errText);
        }

        return $redirect->with('success', 'All colors on this product already have Amazon White-BG main images.');
    }

    /**
     * Update product attributes / specifications.
     */
    public function updateAttributes(Request $request, Product $product): RedirectResponse
    {
        $rawAttrs = $request->input('attributes', []);
        $adminUser = $request->attributes->get('admin_user');

        try {
            $this->productService->setAttributes($product, $rawAttrs, $adminUser?->id, $request);
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'attributes'])
                ->with('active_tab', 'attributes')
                ->with('success', 'Product specifications saved successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'attributes'])
                ->with('active_tab', 'attributes')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Update product FAQs (mode and custom question-answer pairs).
     */
    public function updateFaqs(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'faq_mode' => 'required|string|in:INHERIT,CUSTOM,CUSTOM_PLUS_GLOBAL,HIDE,NONE',
            'faqs' => 'nullable|array',
            'faqs.*.question' => 'nullable|string|max:200',
            'faqs.*.answer' => 'nullable|string',
            'faqs.*.position' => 'nullable|integer|min:0',
        ]);

        $mode = $validated['faq_mode'] === 'NONE' ? 'HIDE' : $validated['faq_mode'];

        try {
            \App\Models\ProductContent::updateOrCreate(
                ['product_id' => $product->id],
                ['faq_mode' => $mode]
            );

            if ($mode === 'CUSTOM') {
                \App\Models\FaqEntry::where('product_id', $product->id)->delete();

                $faqs = $validated['faqs'] ?? [];
                foreach ($faqs as $idx => $faq) {
                    $q = trim($faq['question'] ?? '');
                    $a = trim($faq['answer'] ?? '');
                    if ($q !== '' && $a !== '') {
                        \App\Models\FaqEntry::create([
                            'product_id' => $product->id,
                            'group_id' => null,
                            'question' => $q,
                            'answer' => $a,
                            'position' => (int) ($faq['position'] ?? $idx),
                            'is_visible' => true,
                        ]);
                    }
                }
            }

            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'faqs'])
                ->with('active_tab', 'faqs')
                ->with('success', 'Product FAQs updated successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'faqs'])
                ->with('active_tab', 'faqs')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Update product Quick Links configuration.
     */
    public function updateQuickLinks(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'quick_links_mode' => 'required|string|in:INHERIT,CUSTOM,CUSTOM_PLUS_GLOBAL,HIDE,NONE',
            'quick_link_group_id' => 'nullable|integer|exists:quick_link_groups,id',
        ]);

        $mode = $validated['quick_links_mode'] === 'NONE' ? 'HIDE' : $validated['quick_links_mode'];

        try {
            \App\Models\ProductContent::updateOrCreate(
                ['product_id' => $product->id],
                [
                    'quick_links_mode' => $mode,
                    'quick_link_group_id' => $mode === 'CUSTOM' ? ($validated['quick_link_group_id'] ?? null) : null,
                ]
            );

            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'quick-links'])
                ->with('active_tab', 'quick-links')
                ->with('success', 'Product Quick Links updated successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'quick-links'])
                ->with('active_tab', 'quick-links')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Upload product video (MP4/WebM) and optionally pin to color/variant.
     */
    public function uploadVideo(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        if (empty($_POST) && empty($_FILES) && (int) ($request->server('CONTENT_LENGTH') ?? 0) > 0) {
            $postMax = ini_get('post_max_size') ?: '8M';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => "The uploaded video exceeds server's post_max_size ({$postMax}).",
                ], 422);
            }
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', "The uploaded video exceeds server's post_max_size ({$postMax}).");
        }

        if (isset($_FILES['video']['error']) && $_FILES['video']['error'] === UPLOAD_ERR_INI_SIZE) {
            $uploadMax = ini_get('upload_max_filesize') ?: '2M';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => "The video exceeds upload_max_filesize ({$uploadMax}).",
                ], 422);
            }
            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', "The video exceeds upload_max_filesize ({$uploadMax}).");
        }

        $request->validate([
            'video' => 'required|file|mimes:mp4,mov,webm,quicktime|max:61440',
            'title' => 'nullable|string|max:150',
            'is_primary' => 'nullable|boolean',
            'is_ai_generated' => 'nullable|boolean',
            'option_value_ids' => 'nullable|array',
            'option_value_ids.*' => 'integer|exists:product_option_values,id',
            'variant_ids' => 'nullable|array',
            'variant_ids.*' => 'integer|exists:product_variants,id',
        ], [
            'video.required' => 'Please select a video file (MP4 or WebM).',
            'video.mimes' => 'The video must be a file of type: mp4, mov, webm, quicktime.',
            'video.max' => 'The video file size cannot exceed 60MB.',
        ]);

        try {
            $file = $request->file('video');
            $adminUser = $request->attributes->get('admin_user');
            $optionValueIds = array_map('intval', (array) $request->input('option_value_ids', []));
            $variantIds = array_map('intval', (array) $request->input('variant_ids', []));

            $storageDir = config('video_studio.storage_dir', 'video-studio');
            $disk = config('video_studio.disk', 'public');

            $ext = strtolower($file->getClientOriginalExtension() ?: 'mp4');
            $filename = 'videos/prod_' . $product->id . '_' . Str::random(12) . '.' . $ext;
            $videoPath = "{$storageDir}/{$filename}";

            Storage::disk($disk)->put($videoPath, File::get($file->getRealPath()));

            $thumbRelativePath = null;
            $webmRelativePath = null;
            $videoDimensions = ['width' => 1080, 'height' => 1920, 'duration' => 10];
            $ffmpeg = app(FfmpegService::class);

            if ($ffmpeg->isAvailable()) {
                $localVideo = file_exists(Storage::disk($disk)->path($videoPath))
                    ? Storage::disk($disk)->path($videoPath)
                    : $file->getRealPath();

                $videoDimensions = $ffmpeg->getVideoDimensions($localVideo);

                // Extract lightweight WebP poster thumbnail to save storage & speed up initial page load
                $tempThumb = storage_path('app/temp/thumb_' . Str::uuid() . '.webp');
                File::ensureDirectoryExists(dirname($tempThumb));
                try {
                    $ffmpeg->extractThumbnail($localVideo, $tempThumb);
                    if (file_exists($tempThumb) && filesize($tempThumb) > 0) {
                        $thumbRelativePath = "{$storageDir}/thumbnails/thumb_" . Str::uuid() . '.webp';
                        Storage::disk($disk)->put($thumbRelativePath, File::get($tempThumb));
                        @unlink($tempThumb);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Thumbnail extraction failed for {$videoPath}: " . $e->getMessage());
                }

                // Automatically transcode uploaded MP4/MOV into high-efficiency WebM (VP9)
                if (in_array($ext, ['mp4', 'mov', 'quicktime', 'm4v'])) {
                    $tempWebm = storage_path('app/temp/webm_' . Str::uuid() . '.webm');
                    try {
                        $w = $videoDimensions['width'] ?: 1080;
                        $h = $videoDimensions['height'] ?: 1920;
                        $ffmpeg->renderCleanWebm($localVideo, $tempWebm, $w, $h);
                        if (file_exists($tempWebm) && filesize($tempWebm) > 0) {
                            $webmRelativePath = "{$storageDir}/videos/clean_" . Str::uuid() . '.webm';
                            Storage::disk($disk)->put($webmRelativePath, File::get($tempWebm));
                            @unlink($tempWebm);
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("WebM transcoding failed for {$videoPath}: " . $e->getMessage());
                    }
                } elseif ($ext === 'webm') {
                    $webmRelativePath = $videoPath;
                }
            }

            if (!$thumbRelativePath) {
                $thumbRelativePath = $product->primaryImage?->storage_key;
            }

            $isPrimary = $request->boolean('is_primary') || $product->videos()->count() === 0;

            if ($isPrimary) {
                ProductVideo::where('product_id', $product->id)->update(['is_primary' => false]);
            }

            $isAiGenerated = $request->has('is_ai_generated') ? $request->boolean('is_ai_generated') : true;

            $renderSettings = [
                'export_preset' => 'clean_storefront',
                'is_ai_generated' => $isAiGenerated,
            ];
            if ($webmRelativePath) {
                $renderSettings['webm_path'] = $webmRelativePath;
            }

            ProductVideo::create([
                'product_id' => $product->id,
                'title' => $request->input('title') ?: ($product->name . ' Showcase Video'),
                'video_type' => 'imported_branded',
                'template' => 'clean_showcase',
                'aspect_ratio' => ($videoDimensions['width'] > $videoDimensions['height']) ? '16:9' : (($videoDimensions['width'] === $videoDimensions['height']) ? '1:1' : '9:16'),
                'width' => $videoDimensions['width'] ?: 1080,
                'height' => $videoDimensions['height'] ?: 1920,
                'duration_seconds' => $videoDimensions['duration'] ?: 10,
                'status' => 'completed',
                'approval_status' => 'approved',
                'progress' => 100,
                'video_path' => $videoPath,
                'thumbnail_path' => $thumbRelativePath,
                'file_size_bytes' => $file->getSize(),
                'is_primary' => $isPrimary,
                'pinned_option_value_ids' => $optionValueIds,
                'pinned_variant_ids' => $variantIds,
                'render_settings' => $renderSettings,
                'created_by' => $adminUser?->id,
                'completed_at' => now(),
            ]);

            session()->flash('success', 'Product video uploaded and pinned successfully.');

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Product video uploaded and pinned successfully.',
                    'redirect' => route('admin.products.edit', ['product' => $product, 'tab' => 'media']),
                ]);
            }

            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Product video uploaded and pinned successfully.');
        } catch (Throwable $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Video upload failed: ' . $e->getMessage(),
                ], 422);
            }

            return redirect()->route('admin.products.edit', ['product' => $product, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', 'Video upload failed: ' . $e->getMessage());
        }
    }

    /**
     * Update product video pins (color assignments, variant SKUs, primary status).
     */
    public function updateVideo(Request $request, ProductVideo $video): RedirectResponse
    {
        $request->validate([
            'title' => 'nullable|string|max:150',
            'is_primary' => 'nullable|boolean',
            'is_ai_generated' => 'nullable|boolean',
            'option_value_ids' => 'nullable|array',
            'option_value_ids.*' => 'integer|exists:product_option_values,id',
            'variant_ids' => 'nullable|array',
            'variant_ids.*' => 'integer|exists:product_variants,id',
        ]);

        try {
            $isPrimary = $request->boolean('is_primary');
            if ($isPrimary) {
                ProductVideo::where('product_id', $video->product_id)
                    ->where('id', '!=', $video->id)
                    ->update(['is_primary' => false]);
            }

            $optionValueIds = array_map('intval', (array) $request->input('option_value_ids', []));
            $variantIds = array_map('intval', (array) $request->input('variant_ids', []));

            $renderSettings = $video->render_settings ?? [];
            if ($request->has('is_ai_generated')) {
                $renderSettings['is_ai_generated'] = $request->boolean('is_ai_generated');
            }

            $video->update([
                'title' => $request->input('title', $video->title),
                'is_primary' => $isPrimary,
                'pinned_option_value_ids' => $optionValueIds,
                'pinned_variant_ids' => $variantIds,
                'render_settings' => $renderSettings,
            ]);

            return redirect()->route('admin.products.edit', ['product' => $video->product_id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Video color and variation pins saved successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $video->product_id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Set a video as the primary storefront video for this product.
     */
    public function setPrimaryVideo(Request $request, ProductVideo $video): RedirectResponse
    {
        try {
            ProductVideo::where('product_id', $video->product_id)->update(['is_primary' => false]);
            $video->update(['is_primary' => true]);

            return redirect()->route('admin.products.edit', ['product' => $video->product_id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Primary video updated successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $video->product_id, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Delete product video.
     */
    public function deleteVideo(Request $request, ProductVideo $video): RedirectResponse
    {
        $productId = $video->product_id;
        $wasPrimary = (bool) $video->is_primary;

        try {
            app(VideoStudioService::class)->delete($video);

            if ($wasPrimary && $productId) {
                $next = ProductVideo::where('product_id', $productId)->latest('id')->first();
                $next?->update(['is_primary' => true]);
            }

            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('success', 'Product video deleted successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.products.edit', ['product' => $productId, 'tab' => 'media'])
                ->with('active_tab', 'media')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Download Watch in Motion vertical 9:16 Reel MP4 for Instagram/Facebook.
     * Matches the frontend product detail page "Watch in Motion" popup exactly.
     */
    public function downloadReel(Request $request, ProductVideo $video): BinaryFileResponse|RedirectResponse|JsonResponse
    {
        try {
            $videoStudioService = app(VideoStudioService::class);
            $absolutePath = $videoStudioService->getOrGenerateWatchInMotionReel($video);

            $cleanTitle = Str::slug($video->product?->name ?: ($video->title ?: 'dhansree-reel'));
            $downloadName = "Dhansree-{$cleanTitle}-watch-in-motion-reel.mp4";

            return response()->download($absolutePath, $downloadName, [
                'Content-Type' => 'video/mp4',
                'Access-Control-Expose-Headers' => 'Content-Disposition',
            ]);
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Failed to generate Watch in Motion Reel for ProductVideo #{$video->id}: " . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not generate Watch in Motion Reel: ' . $e->getMessage(),
                ], 500);
            }
            return back()->with('error', 'Could not generate Watch in Motion Reel: ' . $e->getMessage());
        }
    }
}
