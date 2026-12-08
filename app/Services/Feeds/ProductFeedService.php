<?php

declare(strict_types=1);

namespace App\Services\Feeds;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\SizeChart;
use App\Models\StoreSettings;
use App\Services\Storefront\CatalogBrowsingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProductFeedService
{
    public const META_FILENAME = 'meta_catalog.csv';
    public const GOOGLE_FILENAME = 'google_merchant.csv';

    /**
     * Column headers for Meta Product Catalog (Facebook & Instagram Shop).
     */
    public const META_COLUMNS = [
        'id',
        'title',
        'description',
        'availability',
        'condition',
        'price',
        'link',
        'image_link',
        'additional_image_link',
        'brand',
        'google_product_category',
        'fb_product_category',
        'quantity_to_sell_on_facebook',
        'sale_price',
        'sale_price_effective_date',
        'item_group_id',
        'gender',
        'color',
        'size',
        'age_group',
        'material',
        'pattern',
        'shipping',
        'shipping_weight',
        'product_type',
        'custom_label_0',
        'custom_label_1',
        'size_chart',
        'offer_disclaimer',
        'offer_disclaimer_url',
        'video[0].url',
        'video[0].tag[0]',
        'gtin',
        'product_tags[0]',
        'product_tags[1]',
        'style[0]',
    ];

    /**
     * Column headers for Google Merchant Center Product Feed.
     */
    public const GOOGLE_COLUMNS = [
        'id',
        'title',
        'description',
        'link',
        'image_link',
        'additional_image_link',
        'availability',
        'price',
        'sale_price',
        'google_product_category',
        'product_type',
        'brand',
        'gtin',
        'mpn',
        'identifier_exists',
        'condition',
        'adult',
        'gender',
        'age_group',
        'color',
        'size',
        'item_group_id',
        'shipping',
        'shipping_weight',
        'custom_label_0',
        'custom_label_1',
        'cost_of_goods_sold',
        'auto_pricing_min_price',
    ];

    /**
     * Generate both feeds and save them to the public folder.
     */
    public function generateAllFeeds(): array
    {
        $metaContent = $this->generateMetaCatalogCsv(save: false);
        $googleContent = $this->generateGoogleMerchantCsv(save: false);

        return [
            'meta' => $this->saveFeed(self::META_FILENAME, $metaContent, ['meta-catalog.csv']),
            'google' => $this->saveFeed(self::GOOGLE_FILENAME, $googleContent, ['google-merchant.csv']),
        ];
    }

    /**
     * Generate CSV content for Meta Business Catalog.
     */
    public function generateMetaCatalogCsv(bool $save = true): string
    {
        $products = $this->getActiveProducts();
        $stream = fopen('php://temp', 'r+');

        // Write CSV header
        fputcsv($stream, self::META_COLUMNS);

        $rowCount = 0;
        foreach ($products as $product) {
            $items = $this->extractProductFeedItems($product);
            foreach ($items as $item) {
                $row = [
                    $item['id'],
                    $item['title'],
                    $item['description'],
                    $item['meta_availability'],
                    $item['condition'],
                    $item['price'],
                    $item['link'],
                    $item['image_link'],
                    $item['meta_additional_image_link'],
                    $item['brand'],
                    $item['google_product_category'],
                    $item['fb_product_category'],
                    $item['quantity_to_sell_on_facebook'],
                    $item['sale_price'],
                    $item['sale_price_effective_date'],
                    $item['item_group_id'],
                    $item['gender'],
                    $item['color'],
                    $item['size'],
                    $item['age_group'],
                    $item['material'],
                    $item['pattern'],
                    $item['shipping'],
                    $item['shipping_weight'],
                    $item['product_type'],
                    $item['custom_label_0'],
                    $item['custom_label_1'],
                    $item['size_chart'],
                    $item['offer_disclaimer'],
                    $item['offer_disclaimer_url'],
                    $item['video_url'],
                    $item['video_tag'],
                    $item['gtin'],
                    $item['product_tags'][0] ?? '',
                    $item['product_tags'][1] ?? '',
                    $item['style'],
                ];
                fputcsv($stream, $row);
                $rowCount++;
            }
        }

        rewind($stream);
        $csvContent = stream_get_contents($stream);
        fclose($stream);

        if ($save) {
            $this->saveFeed(self::META_FILENAME, $csvContent, ['meta-catalog.csv']);
        }

        return $csvContent;
    }

    /**
     * Generate CSV content for Google Merchant Center.
     */
    public function generateGoogleMerchantCsv(bool $save = true): string
    {
        $products = $this->getActiveProducts();
        $stream = fopen('php://temp', 'r+');

        // Write CSV header
        fputcsv($stream, self::GOOGLE_COLUMNS);

        $rowCount = 0;
        foreach ($products as $product) {
            $items = $this->extractProductFeedItems($product);
            foreach ($items as $item) {
                $row = [
                    $item['id'],
                    $item['title'],
                    $item['description'],
                    $item['link'],
                    $item['image_link'],
                    $item['additional_image_link'],
                    $item['google_availability'],
                    $item['price'],
                    $item['sale_price'],
                    $item['google_product_category'],
                    $item['product_type'],
                    $item['brand'],
                    $item['gtin'],
                    $item['mpn'],
                    $item['identifier_exists'],
                    $item['condition'],
                    $item['adult'],
                    $item['gender'],
                    $item['age_group'],
                    $item['color'],
                    $item['size'],
                    $item['item_group_id'],
                    $item['shipping_google'],
                    $item['shipping_weight_google'],
                    $item['custom_label_0'],
                    $item['custom_label_1'],
                    $item['cost_of_goods_sold'],
                    $item['auto_pricing_min_price'],
                ];
                fputcsv($stream, $row);
                $rowCount++;
            }
        }

        rewind($stream);
        $csvContent = stream_get_contents($stream);
        fclose($stream);

        if ($save) {
            $this->saveFeed(self::GOOGLE_FILENAME, $csvContent, ['google-merchant.csv']);
        }

        return $csvContent;
    }

    /**
     * Resolve the active path of a feed file across public and application storage locations.
     */
    public function resolveFeedFilePath(string $filename): ?string
    {
        $candidatePaths = [
            public_path('feeds/' . $filename),
            storage_path('app/public/feeds/' . $filename),
            storage_path('app/feeds/' . $filename),
        ];

        foreach ($candidatePaths as $path) {
            if (file_exists($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Get feed status, URLs, file sizes, and sample rows for the admin view.
     */
    public function getFeedStatus(): array
    {
        $publicDir = public_path('feeds');
        $isPublicWritable = is_writable($publicDir) || (!file_exists($publicDir) && is_writable(public_path()));

        return [
            'meta' => $this->inspectFeedFile(self::META_FILENAME, self::META_COLUMNS),
            'google' => $this->inspectFeedFile(self::GOOGLE_FILENAME, self::GOOGLE_COLUMNS),
            'public_directory_writable' => $isPublicWritable,
        ];
    }

    /**
     * Inspect a feed file for metadata and preview rows.
     */
    private function inspectFeedFile(string $filename, array $expectedColumns): array
    {
        $path = $this->resolveFeedFilePath($filename);
        $exists = $path !== null && file_exists($path);
        $publicPath = public_path('feeds/' . $filename);
        $isPublic = $exists && $path === $publicPath;

        $meta = [
            'filename' => $filename,
            'path' => $path ?: $publicPath,
            'url' => url('feeds/' . $filename),
            'exists' => $exists,
            'size_bytes' => $exists ? (int) filesize($path) : 0,
            'size_formatted' => $exists ? $this->formatFileSize((int) filesize($path)) : '0 B',
            'last_modified' => $exists ? Carbon::createFromTimestamp(filemtime($path)) : null,
            'last_modified_human' => $exists ? Carbon::createFromTimestamp(filemtime($path))->diffForHumans() : 'Never generated',
            'rows_count' => 0,
            'preview_rows' => [],
            'columns' => $expectedColumns,
            'is_in_public' => $isPublic,
        ];

        if ($exists) {
            $handle = @fopen($path, 'r');
            if ($handle !== false) {
                $header = fgetcsv($handle);
                $rows = [];
                $count = 0;
                while (($row = fgetcsv($handle)) !== false) {
                    $count++;
                    if (count($rows) < 5) {
                        $rows[] = array_combine($expectedColumns, array_pad($row, count($expectedColumns), ''));
                    }
                }
                fclose($handle);
                $meta['rows_count'] = $count;
                $meta['preview_rows'] = $rows;
            }
        }

        return $meta;
    }

    /**
     * Save feed content to public directory and fallback storage locations.
     * Resilient against restricted directory permissions on production servers.
     */
    public function saveFeed(string $filename, string $content, array $aliases = []): array
    {
        $publicDir = public_path('feeds');
        $storagePublicDir = storage_path('app/public/feeds');
        $storageDir = storage_path('app/feeds');

        // Create directories if they do not exist
        foreach ([$publicDir, $storagePublicDir, $storageDir] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            @chmod($dir, 0777);
        }

        $allFilenames = array_unique(array_merge([$filename], $aliases));
        $savedPath = null;
        $savedSize = 0;
        $wroteToPublic = true;

        // 1. Attempt writing to public directory
        foreach ($allFilenames as $fname) {
            $target = $publicDir . '/' . $fname;
            if (file_exists($target)) {
                @chmod($target, 0666);
            }
            $written = @file_put_contents($target, $content);
            if ($written !== false) {
                @chmod($target, 0666);
                if ($fname === $filename) {
                    $savedPath = $target;
                    $savedSize = $written;
                }
            } else {
                $wroteToPublic = false;
            }
        }

        // 2. Always persist to storage/app/public/feeds (accessible via storage symlink or route)
        foreach ($allFilenames as $fname) {
            $storagePublicTarget = $storagePublicDir . '/' . $fname;
            if (file_exists($storagePublicTarget)) {
                @chmod($storagePublicTarget, 0666);
            }
            $storageWritten = @file_put_contents($storagePublicTarget, $content);
            if ($storageWritten !== false) {
                @chmod($storagePublicTarget, 0666);
                if (!$savedPath && $fname === $filename) {
                    $savedPath = $storagePublicTarget;
                    $savedSize = $storageWritten;
                }
            }

            // Also backup to storage/app/feeds
            $storageTarget = $storageDir . '/' . $fname;
            if (file_exists($storageTarget)) {
                @chmod($storageTarget, 0666);
            }
            $storageFallbackWritten = @file_put_contents($storageTarget, $content);
            if ($storageFallbackWritten !== false) {
                @chmod($storageTarget, 0666);
                if (!$savedPath && $fname === $filename) {
                    $savedPath = $storageTarget;
                    $savedSize = $storageFallbackWritten;
                }
            }
        }

        // 3. If direct public write failed, attempt copying from storage to public
        if (!$wroteToPublic && $savedPath && file_exists($savedPath)) {
            foreach ($allFilenames as $fname) {
                $target = $publicDir . '/' . $fname;
                @copy($savedPath, $target);
                if (file_exists($target)) {
                    @chmod($target, 0666);
                }
            }
            if (file_exists($publicDir . '/' . $filename)) {
                $savedPath = $publicDir . '/' . $filename;
                $savedSize = (int) filesize($savedPath);
                $wroteToPublic = true;
            }
        }

        if (!$savedPath) {
            throw new \RuntimeException(
                "Unable to write feed to public/feeds or storage/app/public/feeds. Please verify permissions."
            );
        }

        return [
            'filename' => $filename,
            'path' => $savedPath,
            'url' => url('feeds/' . $filename),
            'size' => $savedSize,
            'size_formatted' => $this->formatFileSize($savedSize),
            'updated_at' => now(),
            'wrote_to_public' => $wroteToPublic,
        ];
    }

    /** @var Collection<int, SizeChart>|null */
    private ?Collection $cachedSizeCharts = null;

    /**
     * Fetch active products with all needed relationships.
     * Strictly restricted to Women's Fashion and Bedsheets (excludes Home Essentials / Smart Living).
     *
     * @return Collection<int, Product>
     */
    public function getActiveProducts(): Collection
    {
        $browsingService = app(CatalogBrowsingService::class);
        $fashionSlugs = CatalogBrowsingService::WOMEN_FASHION_SLUGS;
        $bedsheetSlugs = CatalogBrowsingService::BEDSHEET_SLUGS;
        $smartSlugs = CatalogBrowsingService::SMART_LIVING_SLUGS;

        return Product::with([
            'category.parent',
            'variants.optionValues.option',
            'variants.inventoryLevels',
            'images.optionValues',
            'images.variants',
            'productAttributes',
        ])
        ->where('status', ProductStatus::ACTIVE)
        ->where(function (Builder $query) use ($fashionSlugs, $bedsheetSlugs) {
            $query->whereHas('category', function (Builder $q) use ($fashionSlugs, $bedsheetSlugs) {
                $q->whereIn('slug', array_merge($fashionSlugs, $bedsheetSlugs))
                  ->orWhere('slug', 'like', '%bedsheet%');
            })
            ->orWhere('slug', 'like', '%bedsheet%');
        })
        ->whereDoesntHave('category', function (Builder $q) use ($smartSlugs) {
            $q->whereIn('slug', $smartSlugs)
              ->where('slug', 'not like', '%bedsheet%');
        })
        ->whereDoesntHave('category.parent', function (Builder $q) use ($smartSlugs) {
            $q->whereIn('slug', $smartSlugs)
              ->where('slug', 'not like', '%bedsheet%');
        })
        ->orderBy('id')
        ->get()
        ->filter(function (Product $product) use ($browsingService) {
            return !$browsingService->isSmartLivingCategory($product->category);
        })
        ->values();
    }

    /**
     * Transform a Product into normalized feed items (one item per variant).
     */
    public function extractProductFeedItems(Product $product): array
    {
        $categoryInfo = $this->resolveCategories($product);
        $cleanDesc = $this->sanitizeDescription($product);
        $mainProductImage = $product->primary_image_url ?: '';
        $store = StoreSettings::current();
        $brand = !empty($product->brand) ? $product->brand : ($store->store_name ?: 'Dhansree');

        $activeVariants = $product->variants->whereNull('archived_at');

        // If product has no variants, treat the product as a single standalone item
        if ($activeVariants->isEmpty()) {
            return [
                $this->buildSingleFeedItem(
                    $product,
                    null,
                    $categoryInfo,
                    $cleanDesc,
                    $mainProductImage,
                    $brand
                ),
            ];
        }

        $items = [];
        foreach ($activeVariants as $variant) {
            $items[] = $this->buildSingleFeedItem(
                $product,
                $variant,
                $categoryInfo,
                $cleanDesc,
                $mainProductImage,
                $brand
            );
        }

        return $items;
    }

    /**
     * Build normalized data for a single product/variant item.
     */
    private function buildSingleFeedItem(
        Product $product,
        ?ProductVariant $variant,
        array $catInfo,
        string $cleanDesc,
        string $fallbackImage,
        string $brand
    ): array {
        $sku = $variant?->sku ?: ('DS-' . $product->id . ($variant ? '-' . $variant->id : ''));
        $color = $variant ? $this->resolveVariantColor($variant, $product) : '';
        $size = $variant ? $this->resolveVariantSize($variant) : '';

        // Title: Include color/size if available for distinct variant ads
        $titleSuffix = array_filter([$color, $size]);
        $title = !empty($titleSuffix)
            ? ($product->name . ' - ' . implode(' / ', $titleSuffix))
            : $product->name;
        $title = Str::limit(trim($title), 150, '');

        // Pricing calculation with active store discount / coupons
        $store = StoreSettings::current();
        $priceRupees = $variant ? $variant->price_rupees : ($product->primaryVariant?->price_rupees ?? 0);
        $mrpRupees = $variant ? $variant->mrp_rupees : ($product->primaryVariant?->mrp_rupees ?? null);

        $calc = $store->calculateDiscountedPrice($priceRupees, $mrpRupees);
        $effectivePrice = (float) ($calc['discounted_price'] ?? $priceRupees);

        // Determine base strikethrough price for feed
        if ($mrpRupees && $mrpRupees > $effectivePrice) {
            $basePrice = (float) $mrpRupees;
        } elseif ($priceRupees > $effectivePrice) {
            $basePrice = (float) $priceRupees;
        } else {
            $basePrice = (float) $effectivePrice;
        }

        $priceStr = number_format($basePrice, 2, '.', '') . ' INR';

        if ($effectivePrice < $basePrice) {
            $salePriceStr = number_format($effectivePrice, 2, '.', '') . ' INR';
        } else {
            $salePriceStr = '';
        }

        // Google Automated Discounts (`cost_of_goods_sold` & `auto_pricing_min_price`)
        $costPaise = $variant ? $variant->cost_paise : ($product->primaryVariant?->cost_paise ?? null);
        $costRupees = ($costPaise !== null && $costPaise > 0) ? ($costPaise / 100) : 0.0;
        $googleAutoPricing = $store->computeGoogleAutomatedPricing((float) $costRupees, (float) $effectivePrice);
        $costOfGoodsSoldStr = $googleAutoPricing['cogs'] !== null
            ? number_format($googleAutoPricing['cogs'], 2, '.', '') . ' INR'
            : '';
        $autoPricingMinPriceStr = $googleAutoPricing['min_price'] !== null
            ? number_format($googleAutoPricing['min_price'], 2, '.', '') . ' INR'
            : '';

        // Stock & Availability
        $stock = $variant ? $variant->stock_on_hand : 10;
        $inStock = $stock > 0;
        $metaAvailability = $inStock ? 'in stock' : 'out of stock';
        $googleAvailability = $inStock ? 'in_stock' : 'out_of_stock';
        $quantityToSell = max(0, (int) $stock);

        // Product Type, Custom Labels & Size Chart
        $productType = $this->resolveProductType($product, $catInfo);
        $customLabel0 = $this->resolveCustomLabel0($product, $catInfo);
        $customLabel1 = $this->resolveCustomLabel1($calc);
        $sizeChartUrl = $this->resolveSizeChartUrl($product);

        // Canonical Product Link (with sku tracking parameter)
        $link = url('/product/' . $product->slug . ($sku ? '?sku=' . urlencode($sku) : ''));

        // Image Resolution
        $imageLink = $variant ? $this->resolveVariantImageUrl($variant, $product) : $fallbackImage;
        if (empty($imageLink)) {
            $imageLink = $fallbackImage;
        }

        // Additional secondary images for Google (max 10) and Meta (include size chart image for apparel)
        $secondaryImageUrls = $product->images
            ->map(fn($img) => $img->url)
            ->filter(fn($url) => !empty($url) && $url !== $imageLink)
            ->unique()
            ->values();

        $additionalImages = $secondaryImageUrls->take(10)->implode(',');

        $metaImageUrls = $secondaryImageUrls->take(9);
        if (!empty($sizeChartUrl) && !$metaImageUrls->contains($sizeChartUrl) && $sizeChartUrl !== $imageLink) {
            $metaImageUrls = $metaImageUrls->push($sizeChartUrl);
        }
        $metaAdditionalImages = $metaImageUrls->implode(',');

        // Material & Pattern from attributes or defaults
        $material = $this->resolveAttributeValue($product, ['fabric', 'material']) ?: $catInfo['material'];
        $pattern = $this->resolveAttributeValue($product, ['pattern', 'print', 'design']) ?: '';
        $feedDescription = $this->buildFeedDescription(
            product: $product,
            variant: $variant,
            baseDescription: $cleanDesc,
            color: $color,
            size: $size,
            material: $material,
            pattern: $pattern,
            brand: $brand,
            productType: $productType
        );

        // Weight
        $weightGrams = $variant?->weight_grams ?: 350;
        $weightKg = round($weightGrams / 1000, 2);

        $barcode = $variant?->barcode ?? '';

        return [
            'id' => $sku,
            'title' => $title,
            'description' => $feedDescription,
            'link' => $link,
            'image_link' => $imageLink,
            'additional_image_link' => $additionalImages,
            'meta_additional_image_link' => $metaAdditionalImages,
            'meta_availability' => $metaAvailability,
            'google_availability' => $googleAvailability,
            'condition' => 'new',
            'brand' => $brand,
            'google_product_category' => $catInfo['google'],
            'fb_product_category' => $catInfo['fb'],
            'price' => $priceStr,
            'quantity_to_sell_on_facebook' => (string) $quantityToSell,
            'sale_price' => $salePriceStr,
            'sale_price_effective_date' => '',
            'item_group_id' => 'DS-PROD-' . $product->id,
            'adult' => 'no',
            'gender' => $catInfo['gender'],
            'age_group' => $catInfo['age_group'],
            'color' => $color,
            'size' => $size,
            'material' => $material,
            'pattern' => $pattern,
            'shipping' => 'IN::Standard:0.00 INR',
            'shipping_google' => 'IN:::0.00 INR',
            'shipping_weight' => $weightGrams . ' g',
            'shipping_weight_google' => $weightKg . ' kg',
            'product_type' => $productType,
            'custom_label_0' => $customLabel0,
            'custom_label_1' => $customLabel1,
            'cost_of_goods_sold' => $costOfGoodsSoldStr,
            'auto_pricing_min_price' => $autoPricingMinPriceStr,
            'size_chart' => $sizeChartUrl,
            'offer_disclaimer' => '',
            'offer_disclaimer_url' => '',
            'video_url' => '',
            'video_tag' => '',
            'gtin' => $barcode,
            'mpn' => $sku,
            'identifier_exists' => !empty($barcode) ? 'yes' : 'no',
            'product_tags' => [
                $product->category?->name ?? 'Ethnic Wear',
                'Dhansree Trends',
            ],
            'style' => $catInfo['style'],
        ];
    }

    /**
     * Resolve category mapping for Google and Meta.
     */
    private function resolveCategories(Product $product): array
    {
        $catName = strtolower($product->category?->name ?? '');
        $catSlug = strtolower($product->category?->slug ?? '');
        $parentName = strtolower($product->category?->parent?->name ?? '');
        $all = $catName . ' ' . $catSlug . ' ' . $parentName . ' ' . strtolower($product->name);

        $isBedsheet = str_contains($all, 'bedsheet') || str_contains($all, 'bed-sheet') || str_contains($all, 'bed sheet')
            || str_contains($all, 'pillow') || str_contains($all, 'jaipuri-bedsheet');

        if ($isBedsheet) {
            return [
                'google' => 'Home & Garden > Linens & Bedding > Bedding > Bed Sheets',
                'fb' => 'Home & Garden > Linens & Bedding > Bedding',
                'gender' => 'unisex',
                'age_group' => 'adult',
                'material' => '100% Pure Cotton',
                'style' => 'Jaipuri Handblock Bedsheets',
            ];
        }

        $isWomen = str_contains($all, 'women') || str_contains($all, 'kurti') || str_contains($all, 'anarkali')
            || str_contains($all, 'suit') || str_contains($all, 'co-ord') || str_contains($all, 'ethnic')
            || str_contains($all, 'dupatta') || str_contains($all, 'saree') || str_contains($all, 'dress');

        $isTech = str_contains($all, 'gadget') || str_contains($all, 'mobile') || str_contains($all, 'tech')
            || str_contains($all, 'cable') || str_contains($all, 'charger') || str_contains($all, 'trimmer')
            || str_contains($all, 'smart') || str_contains($all, 'phone') || str_contains($all, 'watch');

        $isHome = str_contains($all, 'home') || str_contains($all, 'kitchen') || str_contains($all, 'lifestyle')
            || str_contains($all, 'candle') || str_contains($all, 'dispenser') || str_contains($all, 'bottle');

        if ($isWomen) {
            return [
                'google' => 'Apparel & Accessories > Clothing > Traditional & Ceremonial Clothing',
                'fb' => 'Clothing & Accessories > Clothing',
                'gender' => 'female',
                'age_group' => 'adult',
                'material' => 'Pure Cotton',
                'style' => 'Ethnic Wear',
            ];
        }

        if ($isTech) {
            return [
                'google' => 'Electronics > Electronics Accessories',
                'fb' => 'Electronics',
                'gender' => 'unisex',
                'age_group' => 'adult',
                'material' => '',
                'style' => 'Smart Tech',
            ];
        }

        if ($isHome) {
            return [
                'google' => 'Home & Garden > Kitchen & Dining',
                'fb' => 'Home & Garden',
                'gender' => 'unisex',
                'age_group' => 'adult',
                'material' => '',
                'style' => 'Home Essentials',
            ];
        }

        return [
            'google' => 'Apparel & Accessories > Clothing',
            'fb' => 'Clothing & Accessories > Clothing',
            'gender' => 'unisex',
            'age_group' => 'adult',
            'material' => '',
            'style' => 'Lifestyle',
        ];
    }

    /**
     * Get or lazy-load all category size charts.
     */
    private function getSizeCharts(): Collection
    {
        if ($this->cachedSizeCharts === null) {
            $this->cachedSizeCharts = SizeChart::all()->keyBy('category_id');
        }
        return $this->cachedSizeCharts;
    }

    /**
     * Resolve size chart image URL for a product.
     */
    private function resolveSizeChartUrl(Product $product): string
    {
        $charts = $this->getSizeCharts();

        // 1. Direct category match
        if ($product->category_id && $charts->has($product->category_id)) {
            $chart = $charts->get($product->category_id);
            if (!empty($chart?->image_url)) {
                return $chart->image_url;
            }
        }

        // 2. Parent category match
        $parentId = $product->category?->parent_id;
        if ($parentId && $charts->has($parentId)) {
            $chart = $charts->get($parentId);
            if (!empty($chart?->image_url)) {
                return $chart->image_url;
            }
        }

        // 3. Fallback for Women's fashion categories if any size chart exists
        $catSlug = strtolower($product->category?->slug ?? '');
        $isBedsheet = str_contains($catSlug, 'bedsheet') || str_contains(strtolower($product->name), 'bedsheet');
        if (!$isBedsheet) {
            $firstChart = $charts->first(fn($c) => !empty($c->image_url));
            if ($firstChart) {
                return $firstChart->image_url;
            }
        }

        return '';
    }

    /**
     * Resolve hierarchical category product type for feeds.
     */
    private function resolveProductType(Product $product, array $catInfo): string
    {
        $parts = [];
        if ($product->category?->parent) {
            $parts[] = $product->category->parent->name;
        } elseif ($catInfo['style'] === 'Ethnic Wear') {
            $parts[] = 'Women Fashion';
        } elseif (str_contains(strtolower($catInfo['google']), 'bedding')) {
            $parts[] = 'Home & Living';
        }

        if ($product->category) {
            $parts[] = $product->category->name;
        }

        return !empty($parts) ? implode(' > ', array_unique($parts)) : ($catInfo['style'] ?? 'Fashion');
    }

    /**
     * Resolve custom_label_0 (Segment/Collection group).
     */
    private function resolveCustomLabel0(Product $product, array $catInfo): string
    {
        $all = strtolower(($product->category?->name ?? '') . ' ' . ($product->category?->slug ?? '') . ' ' . $product->name);
        if (str_contains($all, 'bedsheet')) {
            return 'Jaipuri Bedsheets';
        }

        return 'Women Ethnic Fashion';
    }

    /**
     * Resolve custom_label_1 (Promotion / Discount status).
     */
    private function resolveCustomLabel1(array $calc): string
    {
        if (!empty($calc['coupon']?->code)) {
            $code = $calc['coupon']->code;
            $pct = $calc['discount_percentage'] ?? 20;
            return "{$code} (Flat {$pct}% OFF)";
        }

        return 'Flat 20% OFF';
    }

    /**
     * Resolve variant image URL (pinned variant image, pinned color image, or primary image).
     */
    private function resolveVariantImageUrl(ProductVariant $variant, Product $product): string
    {
        // 1. Direct pinned variant image
        $variantImage = $product->images->first(function (ProductImage $img) use ($variant) {
            return $img->variants->contains('id', $variant->id);
        });

        if ($variantImage && $variantImage->url) {
            return $variantImage->url;
        }

        // 2. Image pinned to this variant's option values (e.g. Color)
        $optValIds = $variant->optionValues->pluck('id')->all();
        if (!empty($optValIds)) {
            $colorImage = $product->images->first(function (ProductImage $img) use ($optValIds) {
                return $img->optionValues->pluck('id')->intersect($optValIds)->isNotEmpty();
            });

            if ($colorImage && $colorImage->url) {
                return $colorImage->url;
            }
        }

        // 3. Fallback to product primary image
        return $product->primary_image_url ?: '';
    }

    /**
     * Resolve color from options, SKU, or product title.
     */
    private function resolveVariantColor(ProductVariant $variant, Product $product): string
    {
        // 1. Option values
        $colorOpt = $variant->optionValues->first(function ($ov) {
            return in_array(strtolower($ov->option?->name ?? ''), ['color', 'colour', 'shade']);
        });

        if ($colorOpt && !empty($colorOpt->value)) {
            return $colorOpt->value;
        }

        // 2. From SKU
        $sku = strtoupper($variant->sku ?? '');
        $colorCodes = [
            'BLK' => 'Black', 'WHT' => 'White', 'RED' => 'Red', 'BLU' => 'Blue',
            'GRN' => 'Green', 'YLW' => 'Yellow', 'PNK' => 'Pink', 'MRN' => 'Maroon',
            'PPL' => 'Purple', 'PCH' => 'Peach', 'ORG' => 'Orange', 'BEG' => 'Beige',
            'OFWHT' => 'Off White', 'GRE' => 'Grey', 'BRW' => 'Brown', 'PRGRN' => 'Parrot Green',
            'MGT' => 'Magenta',
        ];

        foreach ($colorCodes as $code => $name) {
            if (str_contains($sku, '-' . $code) || str_contains($sku, '_' . $code)) {
                return $name;
            }
        }

        // 3. From parentheses in product title e.g. "(Red)"
        if (preg_match('/\(([^)]+)\)/', $product->name, $matches)) {
            $inside = trim($matches[1]);
            foreach ($colorCodes as $name) {
                if (stripos($inside, $name) !== false) {
                    return $name;
                }
            }
        }

        return '';
    }

    /**
     * Resolve size from size_option attribute, option values, or SKU.
     */
    private function resolveVariantSize(ProductVariant $variant): string
    {
        if (!empty($variant->size_option)) {
            return $variant->size_option;
        }

        $sizeOpt = $variant->optionValues->first(function ($ov) {
            return in_array(strtolower($ov->option?->name ?? ''), ['size', 'sizes', 'fit']);
        });

        if ($sizeOpt && !empty($sizeOpt->value)) {
            return $sizeOpt->value;
        }

        $sku = strtoupper($variant->sku ?? '');
        if (preg_match('/-(XS|S|M|L|XL|2XL|3XL|4XL|5XL|FREE)$/i', $sku, $matches)) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    /**
     * Resolve product attribute value by candidate keys.
     */
    private function resolveAttributeValue(Product $product, array $candidateKeys): ?string
    {
        $attr = $product->productAttributes->first(function ($a) use ($candidateKeys) {
            $key = strtolower(trim((string) ($a->label ?? $a->name ?? '')));
            return $key !== '' && in_array($key, $candidateKeys, true);
        });

        return $attr?->value;
    }

    /**
     * Build a search-friendly product description containing variant-specific Key Details
     * (Color, Size, Material, Pattern, Attributes, Category, Brand) for Google Merchant Center & Meta.
     */
    private function buildFeedDescription(
        Product $product,
        ?ProductVariant $variant,
        string $baseDescription,
        string $color,
        string $size,
        string $material,
        string $pattern,
        string $brand,
        string $productType
    ): string {
        $details = [];

        if ($color !== '') {
            $details[] = 'Color: ' . $color;
        }
        if ($size !== '') {
            $details[] = 'Size: ' . $size;
        }

        // Include non-color/non-size variant option values (e.g. Bedsheet "Design: D1")
        if ($variant) {
            foreach ($variant->optionValues as $ov) {
                $optName = trim((string) ($ov->option?->name ?? ''));
                $optVal = trim((string) ($ov->value ?? ''));
                if ($optVal === '') {
                    continue;
                }
                $optLower = strtolower($optName);
                if (in_array($optLower, ['color', 'colour', 'shade', 'size', 'sizes', 'fit'], true)) {
                    continue;
                }
                $label = $optName !== '' ? $optName : 'Option';
                $details[] = "{$label}: {$optVal}";
            }
        }

        if ($material !== '') {
            $details[] = 'Material: ' . $material;
        }
        if ($pattern !== '') {
            $details[] = 'Pattern: ' . $pattern;
        }

        // Include concise product attributes (e.g. Country of origin, Work, Wash Care)
        $extraAttrCount = 0;
        foreach ($product->productAttributes as $attr) {
            $label = trim((string) ($attr->label ?? $attr->name ?? ''));
            $val = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($attr->value ?? ''))));
            if ($label === '' || $val === '' || mb_strlen($val) > 80) {
                continue;
            }
            if (in_array(strtolower($label), ['fabric', 'material', 'pattern', 'print', 'design', 'color', 'colour', 'size'], true)) {
                continue;
            }
            $details[] = "{$label}: {$val}";
            $extraAttrCount++;
            if ($extraAttrCount >= 4) {
                break;
            }
        }

        if ($productType !== '') {
            $details[] = 'Category: ' . $productType;
        }
        if ($brand !== '') {
            $details[] = 'Brand: ' . $brand;
        }

        $base = trim($baseDescription);
        if (empty($details)) {
            return Str::limit($base, 4950, '...');
        }

        $detailsSuffix = 'Key Details: ' . implode('. ', $details) . '.';

        // Ensure Key Details (especially Color/Size) are never cut off by Google's 5,000-character limit
        $maxBaseLen = max(200, 4950 - mb_strlen($detailsSuffix) - 2);
        if (mb_strlen($base) > $maxBaseLen) {
            $base = Str::limit($base, $maxBaseLen, '...');
        }

        if ($base !== '' && !preg_match('/[.!?]$/', $base)) {
            $base .= '.';
        }

        return trim($base . ' ' . $detailsSuffix);
    }

    /**
     * Clean plain text description.
     */
    private function sanitizeDescription(Product $product): string
    {
        $raw = $product->description ?: ($product->short_description ?: ($product->seo_description ?: $product->name));
        $plain = strip_tags($raw);
        $decoded = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/\s+/', ' ', $decoded);

        return Str::limit(trim((string) $normalized), 4900, '...');
    }

    /**
     * Format byte sizes into readable units.
     */
    private function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }
}
