<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\MarketplaceProductSync;
use App\Models\MarketplaceTemplate;
use App\Models\Product;
use App\Models\ProductMarketplaceValue;
use App\Models\StoreSettings;
use App\Models\VariantMarketplaceValue;
use App\Services\Catalog\AmazonMainImageAiService;
use App\Services\Marketplace\AmazonXlsmPopulatorService;
use App\Services\Marketplace\FlipkartInventorySyncService;
use App\Services\Marketplace\MarketplaceListingService;
use App\Services\Marketplace\MeeshoXlsxPopulatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminMarketplaceWebController extends Controller
{
    public function __construct(
        private readonly MarketplaceListingService $marketplaceService
    ) {}

    /**
     * Show marketplace listings dashboard.
     */
    public function listings(Request $request): View
    {
        $templates = $this->marketplaceService->getTemplates();

        $selectedTemplateId = (int) $request->input('template', $templates->first()?->id);
        $selectedTemplate = $templates->firstWhere('id', $selectedTemplateId) ?? $templates->first();

        $filters = [
            'category_id' => $request->input('category_id'),
            'search' => $request->input('q'),
        ];

        $listingData = $selectedTemplate
            ? $this->marketplaceService->resolveListing($selectedTemplate->id, $filters)
            : ['columns' => collect(), 'rows' => [], 'total_rows' => 0, 'ready_count' => 0];

        $categories = Category::orderBy('name')->get();
        $products = Product::where('status', ProductStatus::ACTIVE)
            ->with([
                'category',
                'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position'),
                'images',
                'amazonImages',
                'marketplaceSyncs' => fn($q) => $q->where('platform', 'FLIPKART'),
            ])
            ->orderBy('name')
            ->get();

        $flipkartSyncMap = MarketplaceProductSync::where('platform', 'FLIPKART')
            ->get()
            ->keyBy('product_id');

        $flipkartDraftProducts = Product::where('status', ProductStatus::DRAFT)
            ->whereHas('marketplaceSyncs', fn($q) => $q->where('platform', 'FLIPKART'))
            ->with([
                'category',
                'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position'),
                'images',
                'marketplaceSyncs' => fn($q) => $q->where('platform', 'FLIPKART'),
            ])
            ->orderByDesc('id')
            ->get();

        return view('admin.marketplace.listings', [
            'templates' => $templates,
            'selectedTemplate' => $selectedTemplate,
            'columns' => $listingData['columns'],
            'rows' => $listingData['rows'],
            'totalRows' => $listingData['total_rows'],
            'readyCount' => $listingData['ready_count'],
            'categories' => $categories,
            'products' => $products,
            'flipkartSyncMap' => $flipkartSyncMap,
            'flipkartDraftProducts' => $flipkartDraftProducts,
            'filters' => $filters,
        ]);
    }

    /**
     * Export listing to CSV for the marketplace.
     */
    public function export(Request $request): Response
    {
        $templates = $this->marketplaceService->getTemplates();
        $templateId = (int) $request->input('template', $templates->first()?->id);
        $template = $templates->firstWhere('id', $templateId) ?? $templates->firstOrFail();

        $filters = [
            'category_id' => $request->input('category_id'),
            'search' => $request->input('q'),
        ];

        $csv = $this->marketplaceService->generateCsv($template->id, $filters);
        $date = now()->format('Y-m-d');
        $platformSlug = strtolower($template->platform);
        $filename = "dhansree-{$platformSlug}-listing-{$date}.csv";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    /**
     * Download pre-filled Flipkart Bulk Listing Template (.xls)
     */
    public function downloadFlipkartTemplate(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $search = trim((string) $request->input('q', ''));
        $path = storage_path('app/marketplace/flipkart_women_kurta_set_template.xls');

        if (!empty($search) && str_contains($search, '211126')) {
            $p54Path = storage_path('app/marketplace/flipkart_p54_template.xls');
            if (file_exists($p54Path)) {
                $path = $p54Path;
            }
        }

        if (!file_exists($path)) {
            abort(404, 'Flipkart bulk template file not found.');
        }

        $filename = 'C_salwar-kurta-dupatta_6403496b84624b0a_2811-1726FK_REQ6L638QNFIH.xls';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.ms-excel',
        ]);
    }

    /**
     * Auto-populate and download a Flipkart bulk listing template (.xls) for a selected product.
     */
    public function populateFlipkartTemplate(Request $request)
    {
        $request->validate([
            'template_kind' => 'nullable|in:kurti,bedsheet',
            'product_id' => 'nullable|integer|exists:products,id',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:products,id',
            'template_file' => 'required|file|max:30720',
        ]);

        $file = $request->file('template_file');
        $originalFilename = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension !== 'xls') {
            return back()->with('error', 'Please upload a valid Flipkart Excel template (.xls file).');
        }

        $productIds = $this->parseProductIds($request);

        if (empty($productIds)) {
            return back()->with('error', 'Please select at least one product from your catalogue.');
        }

        $products = Product::whereIn('id', $productIds)
            ->where('status', ProductStatus::ACTIVE)
            ->with([
                'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position')->with(['optionValues.option', 'inventoryLevels']),
                'images' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues.optionValue']),
                'category',
                'productAttributes',
            ])
            ->get();

        if ($products->isEmpty()) {
            return back()->with('error', 'No Active products were found in your selection. Draft or Archived products cannot be exported.');
        }

        $kind = (string) $request->input('template_kind', '');
        if ($kind === '') {
            $firstCatText = strtolower(($products->first()?->category?->slug ?? '') . ' ' . ($products->first()?->name ?? '') . ' ' . $originalFilename);
            $kind = str_contains($firstCatText, 'bedsheet') ? 'bedsheet' : 'kurti';
        }

        $siteUrl = $this->marketplaceSiteUrl();

        $allowedColors = [
            'Beige', 'Black', 'Blue', 'Brown', 'Dark Blue', 'Dark Green', 'Gold', 'Green', 'Grey',
            'Light Blue', 'Light Green', 'Maroon', 'Multicolor', 'Orange', 'Pink', 'Purple', 'Red', 'Silver', 'White', 'Yellow'
        ];

        $knownColors = [
            'White' => ['white', 'off-white', 'cream', 'ivory'],
            'Black' => ['black'],
            'Blue' => ['blue', 'navy', 'sky blue', 'indigo', 'royal blue'],
            'Red' => ['red', 'maroon', 'crimson', 'wine', 'burgundy'],
            'Pink' => ['pink', 'rose', 'magenta', 'fuchsia', 'baby pink'],
            'Yellow' => ['yellow', 'mustard', 'lemon', 'gold'],
            'Green' => ['green', 'olive', 'emerald', 'mint', 'sage'],
            'Orange' => ['orange', 'peach', 'rust', 'coral'],
            'Purple' => ['purple', 'lavender', 'violet', 'lilac'],
            'Grey' => ['grey', 'gray'],
            'Brown' => ['brown', 'beige', 'tan', 'khaki'],
        ];

        $productsPayload = [];

        foreach ($products as $product) {
            if ($product->variants->isEmpty()) {
                continue;
            }

            $imageUrls = [];
            foreach ($product->images as $img) {
                $resolved = MarketplaceListingService::marketplaceImageUrl($img->url, $siteUrl);
                if ($resolved !== '' && !in_array($resolved, $imageUrls, true)) {
                    $imageUrls[] = $resolved;
                }
            }

            if (empty($imageUrls)) {
                $fallback = MarketplaceListingService::marketplaceImageUrl($product->primary_image_url, $siteUrl);
                if ($fallback !== '') {
                    $imageUrls[] = $fallback;
                }
            }

            // Detect color from title or variants
            $productColor = 'Multicolor';
            $titleLower = strtolower($product->name);
            foreach ($knownColors as $colorName => $keywords) {
                foreach ($keywords as $kw) {
                    if (str_contains($titleLower, $kw)) {
                        $productColor = $colorName;
                        break 2;
                    }
                }
            }

            $brand = $product->brand;
            if (empty($brand) || in_array(strtolower($brand), ['generic', 'dhansree', 'dhansree trends'], true)) {
                $brand = $kind === 'bedsheet' ? 'Dhansree' : 'Dhanshree Trends';
            }

            $firstSku = $product->variants->first()?->sku;
            $baseStyleCode = $firstSku ? preg_replace('/-(XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE|KNG|QEN|KING|QUEEN|SINGLE|DOUBLE)$/i', '', $firstSku) : ('DSICF-' . $product->id);
            if (empty($baseStyleCode)) {
                $baseStyleCode = 'DSICF-' . $product->id;
            }

            $attrs = $this->productAttributeMap($product);
            $variantsPayload = [];

            foreach ($product->variants as $variant) {
                $rawSize = trim((string) ($variant->size_option ?: $variant->display_option_label ?: ''));
                if ($rawSize === '' || strcasecmp($rawSize, 'Standard') === 0) {
                    $rawSize = $kind === 'bedsheet' ? ($attrs['bedsheet variation'] ?? $attrs['bedsheet size'] ?? 'Double') : 'Free Size';
                }

                $size = $rawSize;
                $sizeContext = strtolower($rawSize . ' ' . ($attrs['bedsheet variation'] ?? '') . ' ' . ($attrs['dimensions (inches)'] ?? '') . ' ' . ($attrs['bedsheet size'] ?? '') . ' ' . $product->name);
                if ($kind === 'bedsheet') {
                    if (str_contains($sizeContext, 'super king') || str_contains($sizeContext, '120') || (str_contains($sizeContext, '100') && str_contains($sizeContext, '108'))) {
                        $size = 'Super King';
                    } elseif (str_contains($sizeContext, 'king') || str_contains($sizeContext, '108x108') || str_contains($sizeContext, '108 x 108')) {
                        $size = 'King';
                    } elseif (str_contains($sizeContext, 'queen')) {
                        $size = 'Queen';
                    } elseif (str_contains($sizeContext, 'double') || str_contains($sizeContext, '90x108') || str_contains($sizeContext, '90 x 108') || str_contains($sizeContext, '90x100')) {
                        $size = 'Double';
                    } elseif (str_contains($sizeContext, 'single') || str_contains($sizeContext, '60x90')) {
                        $size = 'Single';
                    } elseif (str_contains($sizeContext, 'crib')) {
                        $size = 'Crib';
                    } else {
                        $size = 'Double';
                    }
                }

                $stock = max(10, $variant->stock_on_hand);
                $price = $variant->price_rupees > 0 ? $variant->price_rupees : ($kind === 'bedsheet' ? 899.0 : 1499.0);
                $mrp = $variant->mrp_rupees > 0 ? $variant->mrp_rupees : round($price * 1.5);
                if ($mrp <= $price) {
                    $mrp = round($price * 1.3);
                }

                $sku = $variant->sku ?: ("DSICF-" . $product->id . "-" . $variant->id);
                $variantStyleCode = preg_replace('/-(XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE|KNG|QEN|KING|QUEEN|SINGLE|DOUBLE)$/i', '', $sku);
                if (empty($variantStyleCode)) {
                    $variantStyleCode = $baseStyleCode;
                }

                $variantColorName = $this->resolveVariantColorName($variant);
                if (!$variantColorName && preg_match('/-([A-Z]{2,5})-(?:XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE)$/i', $sku, $cm)) {
                    $code = strtoupper($cm[1]);
                    $codeMap = [
                        'RED' => 'Red', 'YLW' => 'Yellow', 'MRN' => 'Maroon', 'TEA' => 'Teal',
                        'GRN' => 'Dark Green', 'OFWHT' => 'Off White', 'WHT' => 'White', 'BLK' => 'Black',
                        'BLU' => 'Blue', 'PNK' => 'Pink', 'PRP' => 'Purple', 'MST' => 'Mustard'
                    ];
                    $variantColorName = $codeMap[$code] ?? null;
                }

                $fkColor = $this->mapToFlipkartColor($variantColorName, $productColor, $allowedColors);
                $brandColor = $variantColorName ?: $fkColor;

                // Disambiguate design-based bedsheet variants (e.g., D20 / D21) sharing same normalized size & color
                if ($kind === 'bedsheet' && $rawSize !== '' && !preg_match('/^(crib|single|double|queen|king|super king|\d+\s*[x×*]\s*\d+)/i', $rawSize)) {
                    if (stripos($brandColor, $rawSize) === false) {
                        $brandColor = trim($brandColor . ' - ' . $rawSize);
                    }
                }

                // Match variant-specific images
                $matchedImages = $product->images->filter(function ($img) use ($variant, $variantColorName) {
                    if ($img->productImageVariants->contains('variant_id', $variant->id)) {
                        return true;
                    }
                    if ($variantColorName) {
                        return $img->productImageOptionValues->contains(fn($iov) => strcasecmp($iov->optionValue?->value ?? '', $variantColorName) === 0);
                    }
                    return false;
                })->values();

                if ($matchedImages->isEmpty()) {
                    $matchedImages = $product->images;
                }

                $variantImageUrls = $this->collectVariantImageUrls($product, $matchedImages, $imageUrls, $siteUrl);

                $variantsPayload[] = [
                    'sku' => $sku,
                    'size' => $size,
                    'raw_size' => $rawSize,
                    'color' => $fkColor,
                    'brand_color' => $brandColor,
                    'style_code' => $variantStyleCode,
                    'images' => $variantImageUrls,
                    'price' => (float) $price,
                    'mrp' => (float) $mrp,
                    'stock' => (float) $stock,
                    'weight_kg' => $variant->weight_grams ? round($variant->weight_grams / 1000, 2) : ($kind === 'bedsheet' ? 0.85 : 0.25),
                ];
            }

            $description = $this->plainMarketplaceDescription(
                $product,
                $kind === 'bedsheet'
                    ? "Refresh your bedroom with {$product->name}, crafted from soft cotton fabric with traditional Jaipur prints and matching pillow covers."
                    : "Upgrade your ethnic wardrobe with this {$product->name}, crafted with fine detailing and comfortable fabric. Ideal for festive celebrations, family gatherings, and everyday styling."
            );
            $keywords = $attrs['search keywords'] ?? (
                $kind === 'bedsheet'
                    ? 'cotton bedsheet::jaipuri double bedsheet::king size cotton bedsheet with pillow covers::dhansree bedsheets'
                    : 'women kurta set::anarkali suit set with dupatta::cotton printed kurta pant set::dhansree ethnic wear::festive party wear suit set'
            );
            $keyFeatures = $attrs['key features'] ?? (
                $kind === 'bedsheet'
                    ? 'Soft Pure Cotton Fabric::Traditional Jaipur Printed Design::Includes Matching Pillow Covers::Easy Machine & Hand Wash Care'
                    : 'Authentic Jaipur Craftsmanship & Detailing::Comfortable All-Day Fit with Matching Bottom::Dupatta with Graceful Styling::Ideal for Festive, Casual and Everyday Wear'
            );

            $productsPayload[] = [
                'product' => [
                    'id' => $product->id,
                    'name' => mb_substr($product->name, 0, 95),
                    'brand' => $brand,
                    'color' => $productColor,
                    'brand_color' => $productColor,
                    'style_code' => $baseStyleCode,
                    'hsn' => $product->hsn_code ?: ($kind === 'bedsheet' ? '630221' : '6204'),
                    'gst_rate_bps' => (int) ($product->gst_rate_bps ?? 500),
                    'dimensions' => $attrs['dimensions (inches)'] ?? $attrs['bedsheet size'] ?? '',
                    'description' => $description,
                    'keywords' => $keywords,
                    'key_features' => $keyFeatures,
                    'attributes' => (object) $attrs,
                ],
                'attributes' => (object) $attrs,
                'variants' => $variantsPayload,
                'images' => $imageUrls,
            ];
        }

        if (empty($productsPayload)) {
            return back()->with('error', 'None of the selected active products have active variants.');
        }

        $payload = [
            'template_kind' => $kind,
            'products' => $productsPayload,
            'product' => $productsPayload[0]['product'],
            'variants' => $productsPayload[0]['variants'],
            'images' => $productsPayload[0]['images'],
        ];

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0777, true);
        }

        $uniquePrefix = 'fk_' . time() . '_' . uniqid();
        $tempExcelPath = $tempDir . '/' . $uniquePrefix . '_' . $originalFilename;
        $file->move($tempDir, basename($tempExcelPath));

        $err = $this->runPythonPopulator('populate_flipkart_template.py', $tempExcelPath, $payload, $productIds);
        if ($err !== null) {
            @unlink($tempExcelPath);
            return back()->with('error', 'Failed to populate Flipkart template: ' . $err);
        }

        return response()->download($tempExcelPath, $originalFilename, [
            'Content-Type' => 'application/vnd.ms-excel',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Upload Flipkart Seller Hub active listings (.xls / .xlsx) to cross-validate SKUs,
     * mark already-uploaded products, and optionally create DRAFT products for missing SKUs.
     */
    public function syncFlipkartListings(Request $request, FlipkartInventorySyncService $syncService): RedirectResponse
    {
        $request->validate([
            'listings_file' => 'required|file|max:20480',
            'create_drafts' => 'nullable|boolean',
        ]);

        $file = $request->file('listings_file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['xls', 'xlsx'], true)) {
            return back()->with('error', 'Please upload a valid Flipkart inventory file (.xls or .xlsx).');
        }

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0777, true);
        }

        $tempPath = $tempDir . '/fk_sync_' . time() . '_' . uniqid() . '.' . $ext;
        $file->move($tempDir, basename($tempPath));

        try {
            $rows = $syncService->parseFile($tempPath);
            $createDrafts = $request->boolean('create_drafts', false);
            $result = $syncService->syncFromParsedRows(
                $rows,
                createDrafts: $createDrafts,
                adminUserId: $request->user()?->id,
                request: $request
            );

            $matchedCount = count($result['matched_products']);
            $missingCount = count($result['unmatched_groups']);
            $createdCount = count(array_filter($result['created_drafts'], fn($d) => ($d['action'] ?? '') === 'created'));

            $msg = "Flipkart sync complete: {$matchedCount} catalog product(s) marked as uploaded across {$result['total_rows']} Flipkart SKUs.";
            if ($missingCount > 0) {
                $msg .= $createDrafts
                    ? " Created {$createdCount} Draft listing(s) for missing Flipkart items."
                    : " Found {$missingCount} missing Flipkart product(s) not in our catalog.";
            }

            return back()
                ->with('success', $msg)
                ->with('flipkart_sync_report', $result);
        } catch (\Throwable $e) {
            Log::error('Flipkart listings sync failed', ['error' => $e->getMessage()]);
            return back()->with('error', 'Failed to process Flipkart listings file: ' . $e->getMessage());
        } finally {
            @unlink($tempPath);
        }
    }

    /**
     * Download blank official Meesho bulk listing template (.xlsx) for Kurtis or Bedsheets.
     */
    public function downloadMeeshoTemplate(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $kind = strtolower((string) $request->input('type', 'kurti')) === 'bedsheet' ? 'bedsheet' : 'kurti';
        [$path, $downloadName] = $this->resolveMeeshoTemplateFile($kind);

        if ($path === null || !file_exists($path)) {
            abort(404, 'Meesho bulk template file not found.');
        }

        return response()->download($path, $downloadName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Auto-populate and download an official Meesho bulk listing template (.xlsx) for selected products.
     */
    public function populateMeeshoTemplate(Request $request)
    {
        $request->validate([
            'template_kind' => 'required|in:kurti,bedsheet',
            'product_id' => 'nullable|integer|exists:products,id',
            'product_ids' => 'nullable',
            'return_discount' => 'nullable|numeric|min:0|max:500',
            'template_file' => 'nullable|file|max:30720',
        ]);

        $kind = $request->input('template_kind', 'kurti');
        $productIds = $this->parseProductIds($request);
        if (empty($productIds)) {
            return back()->with('error', 'Please select at least one product to generate the Meesho feed.');
        }

        $products = Product::whereIn('id', $productIds)
            ->where('status', ProductStatus::ACTIVE)
            ->with([
                'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position')->with(['optionValues.option', 'inventoryLevels']),
                'images' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues.optionValue']),
                'category',
                'productAttributes',
            ])
            ->get();

        if ($products->isEmpty()) {
            return back()->with('error', 'No active products were found for your selection.');
        }

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0777, true);
        }

        $uniquePrefix = 'meesho_' . $kind . '_' . time() . '_' . uniqid();
        $date = now()->format('Y-m-d');
        $downloadName = $kind === 'bedsheet'
            ? "Dhansree-Meesho-Bedsheets-12776-{$date}.xlsx"
            : "Dhansree-Meesho-Kurti-Set-11217-{$date}.xlsx";

        if ($request->hasFile('template_file')) {
            $uploaded = $request->file('template_file');
            if (strtolower($uploaded->getClientOriginalExtension()) !== 'xlsx') {
                return back()->with('error', 'Meesho bulk templates must be in .xlsx format.');
            }
            $downloadName = $uploaded->getClientOriginalName() ?: $downloadName;
            $tempExcelPath = $tempDir . '/' . $uniquePrefix . '.xlsx';
            $uploaded->move($tempDir, basename($tempExcelPath));
        } else {
            [$builtInPath] = $this->resolveMeeshoTemplateFile($kind);
            if ($builtInPath === null || !file_exists($builtInPath)) {
                return back()->with('error', 'Built-in Meesho .xlsx template file is missing on the server.');
            }
            $tempExcelPath = $tempDir . '/' . $uniquePrefix . '.xlsx';
            if (!@copy($builtInPath, $tempExcelPath)) {
                return back()->with('error', 'Unable to prepare temporary Meesho Excel file.');
            }
        }

        $siteUrl = $this->marketplaceSiteUrl();
        $storeSettings = StoreSettings::current();
        $sellerAddr = trim((string) ($storeSettings->address_line1 ?: 'C-197 Murlipura Scheme, Jaipur, Rajasthan'));
        $sellerPin = trim((string) ($storeSettings->postal_code ?: '302039'));
        $defaultDiscount = $request->filled('return_discount')
            ? (float) $request->input('return_discount')
            : ($kind === 'bedsheet' ? 16.0 : 36.0);

        $productsPayload = [];

        foreach ($products as $product) {
            if ($product->variants->isEmpty()) {
                continue;
            }

            $attrs = $this->productAttributeMap($product);
            $imageUrls = [];
            foreach ($product->images as $img) {
                $resolved = MarketplaceListingService::marketplaceImageUrl($img->url, $siteUrl);
                if ($resolved !== '' && !in_array($resolved, $imageUrls, true)) {
                    $imageUrls[] = $resolved;
                }
            }
            if (empty($imageUrls)) {
                $fallback = MarketplaceListingService::marketplaceImageUrl($product->primary_image_url, $siteUrl);
                if ($fallback !== '') {
                    $imageUrls[] = $fallback;
                }
            }

            $sizeSuffixRegex = '/-(XXS|XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE|KNG|QEN|KING|QUEEN|SINGLE|DOUBLE)$/i';
            $firstSku = $product->variants->first()?->sku;
            $baseStyleCode = $firstSku
                ? preg_replace($sizeSuffixRegex, '', $firstSku)
                : ('DS-' . $product->id);
            $gstPercent = (string) round((($product->gst_rate_bps ?? $storeSettings->default_gst_rate_bps ?? 500) / 100));

            $colorStyleMap = [];
            $variantsPayload = [];
            foreach ($product->variants as $vIdx => $variant) {
                $size = $variant->size_option ?: $variant->display_option_label ?: 'Free Size';
                $designName = $this->resolveVariantDesignName($variant);
                $colorName = $this->resolveVariantColorName($variant) ?: ($attrs['color'] ?? 'Multicolor');

                // Meesho requires different Color/Design variants to have distinct Product ID / Style ID,
                // while different Sizes of the same Color share the same Product ID / Style ID.
                $colorDesignKey = strtolower(trim(($designName !== null ? $designName . '|' : '') . $colorName));
                if (!isset($colorStyleMap[$colorDesignKey])) {
                    $rawSku = trim((string) ($variant->sku ?: ('DS-' . $product->id . '-' . $variant->id)));
                    $stripped = preg_replace($sizeSuffixRegex, '', $rawSku) ?: $rawSku;
                    if (in_array($stripped, $colorStyleMap, true)) {
                        $stripped .= '-C' . (count($colorStyleMap) + 1);
                    }
                    $colorStyleMap[$colorDesignKey] = $stripped;
                }
                $variantStyleCode = $colorStyleMap[$colorDesignKey];

                $matchedImages = $product->images->filter(function ($img) use ($variant, $colorName, $designName) {
                    if ($img->productImageVariants->contains('variant_id', $variant->id)) {
                        return true;
                    }
                    return $img->productImageOptionValues->contains(function ($iov) use ($colorName, $designName) {
                        $val = (string) ($iov->optionValue?->value ?? '');
                        return ($colorName !== '' && strcasecmp($val, $colorName) === 0)
                            || ($designName !== null && $designName !== '' && strcasecmp($val, $designName) === 0);
                    });
                })->values();
                if ($matchedImages->isEmpty()) {
                    $matchedImages = $product->images;
                }

                $variantImages = $this->collectVariantImageUrls($product, $matchedImages, $imageUrls, $siteUrl);
                $sp = $variant->price_rupees > 0 ? $variant->price_rupees : ($kind === 'bedsheet' ? 799.0 : 1299.0);
                $mrp = $variant->mrp_rupees > $sp ? $variant->mrp_rupees : round($sp * 1.4);

                $variantsPayload[] = [
                    'sku' => $variant->sku ?: ('DS-' . $product->id . '-' . $variant->id),
                    'size' => $size,
                    'color' => $colorName,
                    'design' => $designName ?? '',
                    'style_code' => $variantStyleCode,
                    'price' => (float) $sp,
                    'mrp' => (float) $mrp,
                    'stock' => max(1, (int) $variant->stock_on_hand),
                    'weight_grams' => $variant->weight_grams ?: ($kind === 'bedsheet' ? 850 : 350),
                    'return_discount' => $defaultDiscount,
                    'images' => $variantImages,
                ];
            }

            $description = $this->plainMarketplaceDescription(
                $product,
                $kind === 'bedsheet'
                    ? "{$product->name} crafted by Dhansree in Jaipur. Soft, durable everyday comfort for your bedroom."
                    : "{$product->name} crafted by Dhansree in Jaipur. Comfortable ethnic wear tailored for festive & daily occasions."
            );

            $brand = trim((string) ($product->brand ?: 'Dhansree'));
            if (in_array(strtolower($brand), ['generic', 'dhanshree', 'dhansree trends', 'dhanshree trends'], true)) {
                $brand = 'Dhansree';
            }

            $productsPayload[] = [
                'product' => [
                    'id' => $product->id,
                    'name' => mb_substr($product->name, 0, 150),
                    'brand' => $brand,
                    'gst_percent' => $gstPercent,
                    'hsn' => $product->hsn_code ?: ($kind === 'bedsheet' ? '6304' : '6204'),
                    'color' => $attrs['color'] ?? 'Multicolor',
                    'style_code' => $baseStyleCode,
                    'description' => $description,
                ],
                'attributes' => (object) $attrs,
                'variants' => $variantsPayload,
                'images' => $imageUrls,
            ];
        }

        if (empty($productsPayload)) {
            @unlink($tempExcelPath);
            return back()->with('error', 'None of the selected products have active variants.');
        }

        $payload = [
            'template_kind' => $kind,
            'seller' => [
                'company_name' => $storeSettings->store_name ?: 'Dhansree',
                'address' => $sellerAddr,
                'pincode' => $sellerPin,
            ],
            'products' => $productsPayload,
        ];

        try {
            app(MeeshoXlsxPopulatorService::class)->populate($tempExcelPath, $payload);
        } catch (\Throwable $e) {
            @unlink($tempExcelPath);
            Log::error('Marketplace Template Auto-Populate Error', [
                'service' => MeeshoXlsxPopulatorService::class,
                'error' => $e->getMessage(),
                'product_ids' => $productIds,
            ]);

            return back()->with('error', 'Failed to populate Meesho template: ' . $e->getMessage());
        }

        return response()->download($tempExcelPath, $downloadName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Download blank official Amazon Seller Central bulk listing template (.xlsm).
     */
    public function downloadAmazonTemplate(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $kind = strtolower((string) $request->input('type', 'salwar_suit')) === 'bedsheet' ? 'bedsheet' : 'salwar_suit';
        [$path, $downloadName] = $this->resolveAmazonTemplateFile($kind);

        if ($path === null || !file_exists($path)) {
            abort(404, 'Amazon bulk template file not found.');
        }

        return response()->download($path, $downloadName, [
            'Content-Type' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        ]);
    }

    /**
     * Auto-populate and download an official Amazon Seller Central bulk template (.xlsm).
     */
    public function populateAmazonTemplate(Request $request)
    {
        $request->validate([
            'template_kind' => 'required|in:salwar_suit,bedsheet',
            'brand_mode' => 'nullable|in:generic,dhansree',
            'shipping_template' => 'nullable|string|max:100',
            'product_id' => 'nullable|integer|exists:products,id',
            'product_ids' => 'nullable',
            'template_file' => 'nullable|file|max:30720',
        ]);

        $kind = $request->input('template_kind', 'salwar_suit');
        $productIds = $this->parseProductIds($request);
        if (empty($productIds)) {
            return back()->with('error', 'Please select at least one product to generate the Amazon feed.');
        }

        $products = Product::whereIn('id', $productIds)
            ->where('status', ProductStatus::ACTIVE)
            ->with([
                'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position')->with(['optionValues.option', 'inventoryLevels']),
                'images' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues.optionValue']),
                'amazonImages' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues.optionValue']),
                'category',
                'productAttributes',
            ])
            ->get();

        if ($products->isEmpty()) {
            return back()->with('error', 'No active products were found for your selection.');
        }

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0777, true);
        }

        $uniquePrefix = 'amazon_' . $kind . '_' . time() . '_' . uniqid();
        $date = now()->format('Y-m-d');
        $downloadName = $kind === 'bedsheet'
            ? "Dhansree-Amazon-Bedsheets-{$date}.xlsm"
            : "Dhansree-Amazon-Salwar-Suit-Set-{$date}.xlsm";

        if ($request->hasFile('template_file')) {
            $uploaded = $request->file('template_file');
            $ext = strtolower($uploaded->getClientOriginalExtension());
            if (!in_array($ext, ['xlsm', 'xlsx'], true)) {
                return back()->with('error', 'Amazon bulk templates must be in .xlsm or .xlsx format.');
            }
            $downloadName = $uploaded->getClientOriginalName() ?: $downloadName;
            $tempExcelPath = $tempDir . '/' . $uniquePrefix . '.' . $ext;
            $uploaded->move($tempDir, basename($tempExcelPath));
        } else {
            [$builtInPath] = $this->resolveAmazonTemplateFile($kind);
            if ($builtInPath === null || !file_exists($builtInPath)) {
                return back()->with('error', 'Built-in Amazon .xlsm template file is missing on the server.');
            }
            $tempExcelPath = $tempDir . '/' . $uniquePrefix . '.xlsm';
            if (!@copy($builtInPath, $tempExcelPath)) {
                return back()->with('error', 'Unable to prepare temporary Amazon Excel file.');
            }
        }

        $siteUrl = $this->marketplaceSiteUrl();
        $storeSettings = StoreSettings::current();
        $sizeSuffixRegex = '/-(XXS|XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE|KNG|QEN|KING|QUEEN|SINGLE|DOUBLE)$/i';
        $productsPayload = [];

        foreach ($products as $product) {
            if ($product->variants->isEmpty()) {
                continue;
            }

            $attrs = $this->productAttributeMap($product);
            $imageUrls = [];
            foreach ($product->images as $img) {
                $resolved = MarketplaceListingService::marketplaceImageUrl($img->url, $siteUrl);
                if ($resolved !== '' && !in_array($resolved, $imageUrls, true)) {
                    $imageUrls[] = $resolved;
                }
            }
            if (empty($imageUrls)) {
                $fallback = MarketplaceListingService::marketplaceImageUrl($product->primary_image_url, $siteUrl);
                if ($fallback !== '') {
                    $imageUrls[] = $fallback;
                }
            }

            $amazonProductUrls = [];
            foreach ($product->amazonImages as $aImg) {
                $resolved = MarketplaceListingService::marketplaceImageUrl($aImg->url, $siteUrl);
                if ($resolved !== '' && !in_array($resolved, $amazonProductUrls, true)) {
                    $amazonProductUrls[] = $resolved;
                }
            }
            $productLevelImages = array_values(array_unique(array_merge($amazonProductUrls, $imageUrls)));

            $firstSku = $product->variants->first()?->sku;
            $baseStyleCode = $firstSku
                ? preg_replace($sizeSuffixRegex, '', $firstSku)
                : ('DS-' . $product->id);

            $brand = trim((string) ($product->brand ?: 'Dhansree'));
            if (in_array(strtolower($brand), ['generic', 'dhanshree', 'dhansree trends', 'dhanshree trends'], true)) {
                $brand = 'Dhansree';
            }

            $description = $this->plainMarketplaceDescription(
                $product,
                $kind === 'bedsheet'
                    ? "{$product->name} crafted by Dhansree in Jaipur. Soft, breathable everyday cotton comfort for your bedroom."
                    : "{$product->name} crafted by Dhansree in Jaipur. Comfortable ethnic wear tailored for festive and daily occasions."
            );

            $rawKeywords = (string) ($attrs['search keywords'] ?? $attrs['keywords'] ?? '');
            $keywords = array_values(array_filter(array_map(
                'trim',
                preg_split('/::|,|\n/', $rawKeywords) ?: []
            )));

            $rawFeatures = (string) ($attrs['key features'] ?? $attrs['highlights'] ?? '');
            $keyFeatures = array_values(array_filter(array_map(
                'trim',
                preg_split('/::|\n/', $rawFeatures) ?: []
            )));

            $variantsPayload = [];
            foreach ($product->variants as $variant) {
                $rawSize = $variant->size_option ?: $variant->display_option_label ?: ($kind === 'bedsheet' ? 'Double' : 'Free Size');
                $designName = $this->resolveVariantDesignName($variant);
                $colorName = $this->resolveVariantColorName($variant) ?: ($attrs['color'] ?? 'Multicolor');

                $rawSku = trim((string) ($variant->sku ?: ('DS-' . $product->id . '-' . $variant->id)));
                $variantStyleCode = preg_replace($sizeSuffixRegex, '', $rawSku) ?: $baseStyleCode;

                $matchedImages = $product->images->filter(function ($img) use ($variant, $colorName, $designName) {
                    if ($img->productImageVariants->contains('variant_id', $variant->id)) {
                        return true;
                    }
                    return $img->productImageOptionValues->contains(function ($iov) use ($colorName, $designName) {
                        $val = (string) ($iov->optionValue?->value ?? '');
                        return ($colorName !== '' && strcasecmp($val, $colorName) === 0)
                            || ($designName !== null && $designName !== '' && strcasecmp($val, $designName) === 0);
                    });
                })->values();
                if ($matchedImages->isEmpty()) {
                    $matchedImages = $product->images;
                }

                $variantImages = $this->collectVariantImageUrls($product, $matchedImages, $imageUrls, $siteUrl);

                // Prioritize matching Amazon Pure White-BG main images as Image #0 (main_product_image_locator)
                // while preserving storefront photos as secondary images (other_product_image_locator_1..8).
                if ($product->amazonImages->isNotEmpty()) {
                    $matchedAmazon = $product->amazonImages->filter(function ($img) use ($variant, $colorName, $designName) {
                        if ($img->productImageVariants->contains('variant_id', $variant->id)) {
                            return true;
                        }
                        return $img->productImageOptionValues->contains(function ($iov) use ($colorName, $designName) {
                            $val = (string) ($iov->optionValue?->value ?? '');
                            return ($colorName !== '' && strcasecmp($val, $colorName) === 0)
                                || ($designName !== null && $designName !== '' && strcasecmp($val, $designName) === 0);
                        });
                    })->values();

                    if ($matchedAmazon->isEmpty()) {
                        $matchedAmazon = $product->amazonImages;
                    }

                    $amazonUrls = [];
                    foreach ($matchedAmazon as $aImg) {
                        $resolved = MarketplaceListingService::marketplaceImageUrl($aImg->url, $siteUrl);
                        if ($resolved !== '' && !in_array($resolved, $amazonUrls, true)) {
                            $amazonUrls[] = $resolved;
                        }
                    }

                    if (!empty($amazonUrls)) {
                        $variantImages = array_values(array_unique(array_merge($amazonUrls, $variantImages)));
                    }
                }

                $sp = $variant->price_rupees > 0 ? $variant->price_rupees : ($kind === 'bedsheet' ? 899.0 : 1299.0);
                $mrp = $variant->mrp_rupees > $sp ? $variant->mrp_rupees : round($sp * 1.4);
                $weightGrams = $variant->weight_grams ?: ($kind === 'bedsheet' ? 850 : 350);

                $variantsPayload[] = [
                    'sku' => $rawSku,
                    'size' => $rawSize,
                    'raw_size' => $rawSize,
                    'color' => $colorName,
                    'brand_color' => $designName ?: $colorName,
                    'style_code' => $variantStyleCode,
                    'price' => (float) $sp,
                    'mrp' => (float) $mrp,
                    'stock' => max(1, (int) $variant->stock_on_hand),
                    'weight_kg' => round($weightGrams / 1000, 3),
                    'images' => $variantImages,
                ];
            }

            $dimensions = trim((string) ($attrs['dimensions (inches)'] ?? $attrs['dimensions'] ?? $attrs['bedsheet size'] ?? ''));

            $productsPayload[] = [
                'product' => [
                    'id' => $product->id,
                    'name' => mb_substr($product->name, 0, 200),
                    'brand' => $brand,
                    'color' => $attrs['color'] ?? 'Multicolor',
                    'style_code' => $baseStyleCode,
                    'hsn' => $product->hsn_code ?: ($kind === 'bedsheet' ? '63041910' : '62041200'),
                    'gst_rate_bps' => (int) ($product->gst_rate_bps ?? $storeSettings->default_gst_rate_bps ?? 500),
                    'dimensions' => $dimensions,
                    'description' => $description,
                    'keywords' => $keywords,
                    'key_features' => $keyFeatures,
                ],
                'attributes' => (object) $attrs,
                'variants' => $variantsPayload,
                'images' => $productLevelImages,
            ];
        }

        if (empty($productsPayload)) {
            @unlink($tempExcelPath);
            return back()->with('error', 'None of the selected products have active variants.');
        }

        $brandMode = strtolower((string) $request->input('brand_mode', 'dhansree'));
        $shippingTemplate = trim((string) ($request->input('shipping_template') ?: 'Migrated Template'));

        $payload = [
            'template_kind' => $kind,
            'brand_override' => $brandMode === 'generic' ? 'Generic' : '',
            'shipping_template' => $shippingTemplate,
            'products' => $productsPayload,
        ];

        try {
            app(AmazonXlsmPopulatorService::class)->populate($tempExcelPath, $payload);
        } catch (\Throwable $e) {
            @unlink($tempExcelPath);
            Log::error('Marketplace Template Auto-Populate Error', [
                'service' => AmazonXlsmPopulatorService::class,
                'error' => $e->getMessage(),
                'product_ids' => $productIds,
            ]);

            return back()->with('error', 'Failed to populate Amazon template: ' . $e->getMessage());
        }

        return response()->download($tempExcelPath, $downloadName, [
            'Content-Type' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Generate missing Amazon pure-white-background main images via AI for a single product (AJAX from Amazon tab).
     */
    public function generateAmazonWhiteBg(Request $request, Product $product, AmazonMainImageAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'provider' => 'nullable|string|in:auto,gemini,openai',
            'mode' => 'nullable|string|in:model_studio,white_bg_clean',
            'quality' => 'nullable|string|in:low,medium,high',
            'custom_prompt' => 'nullable|string|max:600',
            'force' => 'nullable|boolean',
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(240);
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

        $totalAmazon = $product->amazonImages()->count();

        return response()->json([
            'success' => empty($result['errors']) || !empty($result['generated']),
            'product_id' => $product->id,
            'generated_count' => count($result['generated']),
            'skipped' => $result['skipped'],
            'errors' => $result['errors'],
            'amazon_images_count' => $totalAmazon,
            'generated_urls' => collect($result['generated'])->map(fn($img) => $img->url)->values()->all(),
        ], !empty($result['errors']) && empty($result['generated']) ? 422 : 200);
    }

    /**
     * Get TSV for clipboard copy.
     */
    public function copyTsv(Request $request): Response
    {
        $templates = $this->marketplaceService->getTemplates();
        $templateId = (int) $request->input('template', $templates->first()?->id);
        $template = $templates->firstWhere('id', $templateId) ?? $templates->firstOrFail();

        $filters = [
            'category_id' => $request->input('category_id'),
            'search' => $request->input('q'),
        ];

        $tsv = $this->marketplaceService->generateTsv($template->id, $filters);

        return response($tsv, 200, [
            'Content-Type' => 'text/tab-separated-values; charset=UTF-8',
        ]);
    }

    /**
     * Save product custom marketplace values.
     */
    public function saveProductValues(Request $request, Product $product): RedirectResponse
    {
        $templateId = (int) $request->input('template_id');
        $productValues = $request->input('product_values', []);
        $variantValues = $request->input('variant_values', []);

        // Save product-scoped values
        foreach ($productValues as $columnId => $value) {
            if ($value !== null && $value !== '') {
                ProductMarketplaceValue::updateOrCreate(
                    ['product_id' => $product->id, 'column_id' => (int) $columnId],
                    ['value' => (string) $value]
                );
            } else {
                ProductMarketplaceValue::where('product_id', $product->id)
                    ->where('column_id', (int) $columnId)
                    ->delete();
            }
        }

        // Save variant-scoped values
        foreach ($variantValues as $variantId => $cols) {
            foreach ($cols as $columnId => $value) {
                if ($value !== null && $value !== '') {
                    VariantMarketplaceValue::updateOrCreate(
                        ['variant_id' => (int) $variantId, 'column_id' => (int) $columnId],
                        ['value' => (string) $value]
                    );
                } else {
                    VariantMarketplaceValue::where('variant_id', (int) $variantId)
                        ->where('column_id', (int) $columnId)
                        ->delete();
                }
            }
        }

        return back()->with('success', 'Marketplace listing attributes saved.');
    }

    /**
     * Map raw color string to Flipkart allowed standard colors.
     */
    private function mapToFlipkartColor(?string $rawColor, string $defaultColor, array $allowed): string
    {
        if (empty($rawColor)) {
            return in_array($defaultColor, $allowed, true) ? $defaultColor : 'Multicolor';
        }
        foreach ($allowed as $ac) {
            if (strcasecmp($rawColor, $ac) === 0) {
                return $ac;
            }
        }
        $c = strtolower($rawColor);
        if (str_contains($c, 'yellow')) return 'Yellow';
        if (str_contains($c, 'maroon')) return 'Maroon';
        if (str_contains($c, 'red')) return 'Red';
        if (str_contains($c, 'teal')) return 'Blue';
        if (str_contains($c, 'dark green')) return 'Dark Green';
        if (str_contains($c, 'light green') || str_contains($c, 'mint') || str_contains($c, 'sage')) return 'Light Green';
        if (str_contains($c, 'green') || str_contains($c, 'olive')) return 'Green';
        if (str_contains($c, 'navy') || str_contains($c, 'dark blue')) return 'Dark Blue';
        if (str_contains($c, 'sky') || str_contains($c, 'light blue')) return 'Light Blue';
        if (str_contains($c, 'blue') || str_contains($c, 'indigo')) return 'Blue';
        if (str_contains($c, 'pink') || str_contains($c, 'rose')) return 'Pink';
        if (str_contains($c, 'white') || str_contains($c, 'ivory')) return 'White';
        if (str_contains($c, 'beige') || str_contains($c, 'cream')) return 'Beige';
        if (str_contains($c, 'brown') || str_contains($c, 'tan')) return 'Brown';
        if (str_contains($c, 'grey') || str_contains($c, 'gray')) return 'Grey';
        if (str_contains($c, 'orange') || str_contains($c, 'peach') || str_contains($c, 'rust')) return 'Orange';
        if (str_contains($c, 'purple') || str_contains($c, 'lavender')) return 'Purple';

        return in_array($defaultColor, $allowed, true) ? $defaultColor : 'Multicolor';
    }

    /**
     * @return array<int, int>
     */
    private function parseProductIds(Request $request): array
    {
        $rawProductIds = $request->input('product_ids', []);
        if (is_string($rawProductIds)) {
            $rawProductIds = explode(',', $rawProductIds);
        }
        if (empty($rawProductIds) && $request->filled('product_id')) {
            $rawProductIds = [$request->input('product_id')];
        }

        return array_values(array_unique(array_filter(array_map('intval', (array) $rawProductIds))));
    }

    private function marketplaceSiteUrl(): string
    {
        $siteUrl = rtrim((string) (config('app.url') ?: 'https://dhansree.com'), '/');
        if (str_contains($siteUrl, 'localhost') || str_contains($siteUrl, '127.0.0.1')) {
            return 'https://dhansree.com';
        }
        return $siteUrl;
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function resolveMeeshoTemplateFile(string $kind): array
    {
        $isBedsheet = $kind === 'bedsheet';
        $downloadName = $isBedsheet
            ? 'Bedsheets-12776-EXTERNAL-MeeshoTemplate2PricesGSTIN.xlsx'
            : 'Kurti-With-Dupatta---Bottomwear-11217-EXTERNAL-MeeshoTemplate2PricesGSTIN.xlsx';

        $candidates = $isBedsheet
            ? [
                storage_path('app/marketplace/meesho_bedsheets_template.xlsx'),
                resource_path('templates/marketplace/bedsheets_meesho.xlsx'),
            ]
            : [
                storage_path('app/marketplace/meesho_kurti_dupatta_bottomwear_template.xlsx'),
                resource_path('templates/marketplace/kurti_dupatta_bottomwear_meesho.xlsx'),
            ];

        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return [$candidate, $downloadName];
            }
        }

        return [null, $downloadName];
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function resolveAmazonTemplateFile(string $kind): array
    {
        $isBedsheet = $kind === 'bedsheet';
        $downloadName = $isBedsheet
            ? 'BED_LINEN_SET.xlsm'
            : 'BED_LINEN_SET_SALWAR_SUIT_SET.xlsm';

        $candidates = $isBedsheet
            ? [
                storage_path('app/marketplace/amazon_bedsheets_template.xlsm'),
                resource_path('templates/marketplace/amazon_bedsheets_template.xlsm'),
            ]
            : [
                storage_path('app/marketplace/amazon_salwar_suit_template.xlsm'),
                resource_path('templates/marketplace/amazon_salwar_suit_template.xlsm'),
            ];

        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return [$candidate, $downloadName];
            }
        }

        return [null, $downloadName];
    }

    /**
     * @return array<string, string>
     */
    private function productAttributeMap(Product $product): array
    {
        $map = [];
        foreach ($product->productAttributes as $attr) {
            $k = strtolower(trim((string) $attr->label));
            $v = trim((string) $attr->value);
            if ($k !== '' && $v !== '') {
                $map[$k] = $v;
            }
        }
        return $map;
    }

    private function plainMarketplaceDescription(Product $product, string $fallback): string
    {
        $raw = (string) ($product->description ?: $product->short_description ?: '');
        $plain = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(
            ['<br>', '<br/>', '<br />', '</p>', '</li>'],
            [" ", " ", " ", " ", " "],
            $raw
        )))));

        return mb_strlen($plain) >= 35 ? $plain : $fallback;
    }

    /**
     * @param \Illuminate\Support\Collection<int, \App\Models\ProductImage> $matchedImages
     * @param array<int, string> $fallbackUrls
     * @return array<int, string>
     */
    private function collectVariantImageUrls(Product $product, $matchedImages, array $fallbackUrls, string $siteUrl): array
    {
        $variantImageUrls = [];
        foreach ($matchedImages as $mImg) {
            $resolved = MarketplaceListingService::marketplaceImageUrl($mImg->url, $siteUrl);
            if ($resolved !== '' && !in_array($resolved, $variantImageUrls, true)) {
                $variantImageUrls[] = $resolved;
            }
        }

        return !empty($variantImageUrls) ? $variantImageUrls : $fallbackUrls;
    }

    private function resolveVariantDesignName(\App\Models\ProductVariant $variant): ?string
    {
        foreach ($variant->optionValues as $ov) {
            $optName = strtolower(trim((string) ($ov->option?->name ?? '')));
            if (in_array($optName, ['design', 'pattern', 'style', 'variant'], true)) {
                return trim((string) $ov->value);
            }
        }

        return null;
    }

    private function resolveVariantColorName(\App\Models\ProductVariant $variant): ?string
    {
        foreach ($variant->optionValues as $ov) {
            $optName = strtolower(trim((string) ($ov->option?->name ?? '')));
            if (in_array($optName, ['color', 'colour', 'shade'], true)) {
                return trim((string) $ov->value);
            }
        }

        $standardSizes = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', '3XL', '4XL', '5XL', 'FREE', 'FREE SIZE', 'SINGLE', 'DOUBLE', 'QUEEN', 'KING'];
        foreach ($variant->optionValues as $ov) {
            $optName = strtolower(trim((string) ($ov->option?->name ?? '')));
            if (in_array($optName, ['size', 'dimension', 'dimensions', 'bedsheet size'], true)) {
                continue;
            }
            $val = trim((string) $ov->value);
            $upper = strtoupper($val);
            if ($val === '' || in_array($upper, $standardSizes, true) || preg_match('/\d+\s*[x×*]\s*\d+/i', $val) || preg_match('/^D\d+$/i', $val)) {
                continue;
            }
            return $val;
        }

        $skuUpper = strtoupper((string) ($variant->sku ?? ''));
        $skuColorTokens = [
            'BLU' => 'Blue', 'BLUE' => 'Blue',
            'GRN' => 'Green', 'GREEN' => 'Green',
            'PNK' => 'Pink', 'PINK' => 'Pink',
            'RED' => 'Red',
            'YLW' => 'Yellow', 'YELLOW' => 'Yellow',
            'PPL' => 'Purple', 'PURPLE' => 'Purple',
            'ORG' => 'Orange', 'ORANGE' => 'Orange',
            'BRW' => 'Brown', 'BROWN' => 'Brown',
            'WHT' => 'White', 'OFWHT' => 'Off White', 'WHITE' => 'White',
            'BLK' => 'Black', 'BLACK' => 'Black',
            'GRY' => 'Grey', 'GRE' => 'Grey', 'GREY' => 'Grey',
            'PCH' => 'Peach', 'PEACH' => 'Peach',
            'MHR' => 'Maroon', 'MRN' => 'Maroon', 'MAROON' => 'Maroon',
            'BEG' => 'Beige', 'BEIGE' => 'Beige',
        ];
        if ($skuUpper !== '' && preg_match_all('/(?:^|[-_])([A-Z]+)(?=$|[-_])/', $skuUpper, $matches)) {
            foreach ($matches[1] as $tok) {
                if (isset($skuColorTokens[$tok])) {
                    return $skuColorTokens[$tok];
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, int> $productIds
     */
    private function runPythonPopulator(string $scriptName, string $excelPath, array $payload, array $productIds): ?string
    {
        if (!function_exists('exec')) {
            return 'Legacy binary .xls generation requires Python/LibreOffice execution (disabled on this hosting environment).';
        }

        $tempJsonPath = preg_replace('/\.(xlsx|xlsm|xls)$/i', '', $excelPath) . '.json';
        file_put_contents($tempJsonPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $scriptPath = base_path('app/Services/Marketplace/scripts/' . $scriptName);
        $command = 'python3 ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg($excelPath) . ' ' . escapeshellarg($tempJsonPath) . ' 2>&1';

        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);
        $outputStr = implode("\n", $output);

        @unlink($tempJsonPath);

        if ($returnCode !== 0 || !str_contains($outputStr, 'SUCCESS')) {
            Log::error('Marketplace Template Auto-Populate Error', [
                'script' => $scriptName,
                'output' => $outputStr,
                'return_code' => $returnCode,
                'product_ids' => $productIds,
            ]);
            return $outputStr ?: 'Execution failed';
        }

        return null;
    }
}
