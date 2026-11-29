<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\MarketplaceTemplate;
use App\Models\Product;
use App\Models\ProductMarketplaceValue;
use App\Models\VariantMarketplaceValue;
use App\Services\Marketplace\MarketplaceListingService;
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
        $products = Product::where('status', '!=', ProductStatus::ARCHIVED)
            ->with(['variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position'), 'images'])
            ->orderBy('name')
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

        $rawProductIds = $request->input('product_ids', []);
        if (is_string($rawProductIds)) {
            $rawProductIds = explode(',', $rawProductIds);
        }
        if (empty($rawProductIds) && $request->filled('product_id')) {
            $rawProductIds = [$request->input('product_id')];
        }
        $productIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawProductIds))));

        if (empty($productIds)) {
            return back()->with('error', 'Please select at least one product from your catalogue.');
        }

        $products = Product::whereIn('id', $productIds)
            ->with([
                'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position')->with(['optionValues.option', 'inventoryLevels']),
                'images' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues.optionValue']),
                'category',
            ])
            ->get();

        if ($products->isEmpty()) {
            return back()->with('error', 'The selected products could not be found.');
        }

        $siteUrl = rtrim(config('app.url') ?: 'https://dhansree.com', '/');
        if (str_contains($siteUrl, 'localhost') || str_contains($siteUrl, '127.0.0.1')) {
            $siteUrl = 'https://dhansree.com';
        }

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

            // Gather product image URLs (ensuring absolute HTTPS & .jpeg extension for Flipkart)
            $imageUrls = [];
            foreach ($product->images as $img) {
                $url = $img->url;
                if (!empty($url)) {
                    if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
                        $url = $siteUrl . '/' . ltrim($url, '/');
                    } elseif (str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
                        $path = parse_url($url, PHP_URL_PATH);
                        $url = $siteUrl . ($path ?: '');
                    }
                    $url = preg_replace('/\.(webp|png)$/i', '.jpeg', $url);
                    if (!in_array($url, $imageUrls, true)) {
                        $imageUrls[] = $url;
                    }
                }
            }

            if (empty($imageUrls)) {
                $fallback = $product->primary_image_url;
                if ($fallback) {
                    if (!str_starts_with($fallback, 'http://') && !str_starts_with($fallback, 'https://')) {
                        $fallback = $siteUrl . '/' . ltrim($fallback, '/');
                    }
                    $fallback = preg_replace('/\.(webp|png)$/i', '.jpeg', $fallback);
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
                $brand = 'Dhanshree Trends';
            }

            $firstSku = $product->variants->first()?->sku;
            $baseStyleCode = $firstSku ? preg_replace('/-(XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE)$/i', '', $firstSku) : ('DSICF-' . $product->id);
            if (empty($baseStyleCode)) {
                $baseStyleCode = 'DSICF-' . $product->id;
            }

            $variantsPayload = [];

            foreach ($product->variants as $variant) {
                $size = $variant->size_option ?: $variant->display_option_label;
                if (empty($size) || $size === 'Standard') {
                    $size = 'Free Size';
                }

                $stock = max(10, $variant->stock_on_hand);
                $price = $variant->price_rupees > 0 ? $variant->price_rupees : 1499.0;
                $mrp = $variant->mrp_rupees > 0 ? $variant->mrp_rupees : round($price * 1.5);
                if ($mrp <= $price) {
                    $mrp = round($price * 1.3);
                }

                $sku = $variant->sku ?: ("DSICF-" . $product->id . "-" . $variant->id);
                $variantStyleCode = preg_replace('/-(XS|S|M|L|XL|XXL|2XL|3XL|4XL|5XL|FREE)$/i', '', $sku);
                if (empty($variantStyleCode)) {
                    $variantStyleCode = $baseStyleCode;
                }

                // Variant-specific color resolution
                $variantColorName = null;
                foreach ($variant->optionValues as $ov) {
                    $optName = strtolower($ov->option?->name ?? '');
                    if (in_array($optName, ['color', 'colour', 'shade'])) {
                        $variantColorName = $ov->value;
                        break;
                    }
                }
                if (!$variantColorName) {
                    $standardSizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', '3XL', '4XL', '5XL', 'FREE'];
                    foreach ($variant->optionValues as $ov) {
                        if (!in_array(strtoupper($ov->value), $standardSizes)) {
                            $variantColorName = $ov->value;
                            break;
                        }
                    }
                }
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

                $variantImageUrls = [];
                foreach ($matchedImages as $mImg) {
                    $mUrl = $mImg->url;
                    if (!empty($mUrl)) {
                        if (!str_starts_with($mUrl, 'http://') && !str_starts_with($mUrl, 'https://')) {
                            $mUrl = $siteUrl . '/' . ltrim($mUrl, '/');
                        } elseif (str_contains($mUrl, 'localhost') || str_contains($mUrl, '127.0.0.1')) {
                            $path = parse_url($mUrl, PHP_URL_PATH);
                            $mUrl = $siteUrl . ($path ?: '');
                        }
                        $mUrl = preg_replace('/\.(webp|png)$/i', '.jpeg', $mUrl);
                        if (!in_array($mUrl, $variantImageUrls, true)) {
                            $variantImageUrls[] = $mUrl;
                        }
                    }
                }
                if (empty($variantImageUrls)) {
                    $variantImageUrls = $imageUrls;
                }

                $variantsPayload[] = [
                    'sku' => $sku,
                    'size' => $size,
                    'color' => $fkColor,
                    'brand_color' => $brandColor,
                    'style_code' => $variantStyleCode,
                    'images' => $variantImageUrls,
                    'price' => (float) $price,
                    'mrp' => (float) $mrp,
                    'stock' => (float) $stock,
                    'weight_kg' => $variant->weight_grams ? round($variant->weight_grams / 1000, 2) : 0.25,
                ];
            }

            $description = strip_tags((string) ($product->description ?: $product->short_description ?: ''));
            $description = trim(preg_replace('/\s+/', ' ', $description));
            if (strlen($description) < 50) {
                $description = "Upgrade your ethnic wardrobe with this elegant {$product->name}, beautifully designed with intricate craftsmanship and premium breathable cotton fabric. Perfect for festive celebrations, family gatherings, and everyday elegance with effortless style.";
            }

            $productsPayload[] = [
                'product' => [
                    'id' => $product->id,
                    'name' => mb_substr($product->name, 0, 95),
                    'brand' => $brand,
                    'color' => $productColor,
                    'brand_color' => $productColor,
                    'style_code' => $baseStyleCode,
                    'hsn' => $product->hsn_code ?: '6204',
                    'description' => $description,
                    'keywords' => 'women kurta set::anarkali suit set with dupatta::cotton printed kurta pant set::dhansree ethnic wear::festive party wear suit set',
                    'key_features' => 'Premium Pure Cotton 60x60 Breathable Fabric::Authentic Jaipur Handcrafted Detailing::Comfortable All-Day Fit with Matching Bottom::Dupatta with Elegant Borders and Styling::Ideal for Festive, Casual and Everyday Wear',
                ],
                'variants' => $variantsPayload,
                'images' => $imageUrls,
            ];
        }

        if (empty($productsPayload)) {
            return back()->with('error', 'None of the selected products have active variants.');
        }

        $payload = [
            'products' => $productsPayload,
            // Backwards compatibility for single product consumers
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
        $tempJsonPath = $tempDir . '/' . $uniquePrefix . '.json';

        $file->move($tempDir, basename($tempExcelPath));
        file_put_contents($tempJsonPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $scriptPath = base_path('app/Services/Marketplace/scripts/populate_flipkart_template.py');
        $command = "python3 " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempExcelPath) . " " . escapeshellarg($tempJsonPath) . " 2>&1";

        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);
        $outputStr = implode("\n", $output);

        @unlink($tempJsonPath);

        if ($returnCode !== 0 || !str_contains($outputStr, 'SUCCESS')) {
            Log::error('Flipkart Template Auto-Populate Error', [
                'output' => $outputStr,
                'return_code' => $returnCode,
                'product_ids' => $productIds,
            ]);
            @unlink($tempExcelPath);
            return back()->with('error', 'Failed to populate Flipkart template: ' . ($outputStr ?: 'Execution failed'));
        }

        return response()->download($tempExcelPath, $originalFilename, [
            'Content-Type' => 'application/vnd.ms-excel',
        ])->deleteFileAfterSend(true);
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
}
