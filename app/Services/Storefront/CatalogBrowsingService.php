<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductVariant;
use App\Models\SizeChart;
use App\Models\StoreSettings;
use App\Models\WholesaleColorCode;
use App\Support\Catalog\ProductListingCard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CatalogBrowsingService
{
    /** Slugs or names identifying Women Fashion & Textile categories */
    public const WOMEN_FASHION_SLUGS = [
        'women-fashion',
        'kurta-set',
        'women-two-piece-sets-co-ord',
        'women-suit-set',
        'anarkali-kurta-sets',
    ];

    /** Slugs identifying Bedsheet categories (kept separate from Women Fashion homepage/new arrivals) */
    public const BEDSHEET_SLUGS = [
        'jaipuri-bedsheets',
        'bedsheets',
        'home-textiles',
        'sanganeri-bedsheets',
        'bagru-bedsheets',
        'mughal-bedsheets',
        'phoolkali-bedsheets',
        'super-jumbo-bedsheets',
        'king-size-bedsheets',
    ];

    /** Slugs identifying Imitation / Artificial Jewellery categories (kept separate from Women Fashion & Bedsheets) */
    public const JEWELLERY_SLUGS = [
        'jewellery',
        'jewelry',
        'artificial-jewellery',
        'imitation-jewellery',
        'kundan-jewellery',
        'american-diamond-necklace-set',
        'ladies-necklace-set',
        'ladies-earrings',
        'ladies-mangalsutra',
        'ladies-necklace',
        'ladies-choker-set',
        'ladies-bangles',
        'ladies-finger-ring',
        'ladies-pendant-set',
        'ladies-neck-chain',
    ];

    /** Slugs or names identifying Smart Living / Essentials categories */
    public const SMART_LIVING_SLUGS = [
        'smart-gadgets',
        'mobile-accessories',
        'home-and-lifestyle',
        'car-accessories',
        'home-essentials',
        'kitchen-essentials',
    ];

    /**
     * Determines whether a given category belongs to the Smart Living / Essentials hub.
     */
    public function isSmartLivingCategory(?Category $category): bool
    {
        if (!$category) {
            return false;
        }

        $current = $category;
        while ($current) {
            if (
                in_array($current->slug, self::WOMEN_FASHION_SLUGS, true)
                || in_array($current->slug, ['jaipuri-bedsheets', 'bedsheets', 'home-textiles'], true)
                || in_array($current->slug, self::JEWELLERY_SLUGS, true)
            ) {
                return false;
            }
            if (in_array($current->slug, self::SMART_LIVING_SLUGS, true)) {
                return true;
            }
            $current = $current->parent_id ? Category::find($current->parent_id) : null;
        }

        return false;
    }

    /**
     * Determines whether a given category belongs to Jaipuri Bedsheets (root or subcategory).
     */
    public function isBedsheetCategory(?Category $category): bool
    {
        $current = $category;
        while ($current) {
            $slug = strtolower((string) $current->slug);
            if (in_array($slug, self::BEDSHEET_SLUGS, true) || str_contains($slug, 'bedsheet')) {
                return true;
            }
            $current = $current->parent_id
                ? ($current->relationLoaded('parent') ? $current->parent : Category::find($current->parent_id))
                : null;
        }

        return false;
    }

    /**
     * Determines whether a given category belongs to Imitation Jewellery (root or subcategory).
     */
    public function isJewelleryCategory(?Category $category): bool
    {
        $current = $category;
        while ($current) {
            $slug = strtolower((string) $current->slug);
            if (in_array($slug, self::JEWELLERY_SLUGS, true) || str_contains($slug, 'jewel')) {
                return true;
            }
            $current = $current->parent_id
                ? ($current->relationLoaded('parent') ? $current->parent : Category::find($current->parent_id))
                : null;
        }

        return false;
    }

    /**
     * Expands products into color-specific listing cards.
     * If a product has multiple colors, each color is yielded as a separate listing card.
     * If a product has no color options (e.g. single color, or smart-living), yields a standard listing card.
     *
     * @param iterable<Product> $products
     * @param string[]|null $colorFilter Active color filters to restrict to
     * @return Collection<int, ProductListingCard>
     */
    public function expandProductsForListing(iterable $products, ?array $colorFilter = null): Collection
    {
        $cards = collect();
        $normalizedColorFilter = !empty($colorFilter)
            ? array_map(fn($c) => strtolower(trim((string) $c)), $colorFilter)
            : null;

        foreach ($products as $product) {
            $liveVariants = $product->variants->whereNull('archived_at');
            $colorOption = $product->options->first(fn($o) => in_array(strtolower(trim($o->name)), ['color', 'colour', 'shade', 'rang', 'design', 'print', 'pattern', 'style'], true));

            $colorCardsGenerated = 0;

            if ($colorOption && $colorOption->values->isNotEmpty()) {
                foreach ($colorOption->values as $cVal) {
                    $colorName = trim((string) $cVal->value);
                    $normColor = strtolower($colorName);

                    // If color filter is active, skip non-matching colors
                    if ($normalizedColorFilter !== null && !in_array($normColor, $normalizedColorFilter, true)) {
                        continue;
                    }

                    // Variants matching this color
                    $varsForColor = $liveVariants->filter(function ($v) use ($cVal) {
                        return $v->optionValues->contains('id', $cVal->id);
                    });

                    // If option values aren't linked on legacy variants, fallback to SKU matching
                    if ($varsForColor->isEmpty()) {
                        $colorCode = WholesaleColorCode::resolveCode($colorName);
                        $varsForColor = $liveVariants->filter(function ($v) use ($colorCode, $colorName) {
                            $sku = strtoupper($v->sku);
                            return str_contains($sku, '-' . $colorCode) || str_contains($sku, strtoupper($colorName));
                        });
                    }

                    if ($varsForColor->isEmpty()) {
                        continue;
                    }

                    // Find image specifically assigned to this color
                    $varIds = $varsForColor->pluck('id')->all();
                    $colorImage = $product->images->first(function ($img) use ($cVal, $varIds) {
                        return $img->productImageOptionValues->contains('option_value_id', $cVal->id)
                            || $img->productImageVariants->whereIn('variant_id', $varIds)->isNotEmpty();
                    }) ?? $product->primaryImage ?? $product->images->first();

                    $imageUrl = $colorImage?->url ?? $product->primary_image_url;

                    // Pricing calculation for this color's variants
                    $minPriceRupees = (float) ($varsForColor->where('price_rupees', '>', 0)->min('price_rupees') ?? $product->min_price_rupees);
                    $maxMrpRupees = (float) ($varsForColor->where('mrp_rupees', '>', 0)->max('mrp_rupees') ?? $product->mrp_rupees);

                    $store = StoreSettings::current();
                    $priceData = $store->calculateDiscountedPrice($minPriceRupees, $maxMrpRupees);

                    $formattedPrice = $priceData['formatted_price'];
                    $formattedMrp = $priceData['formatted_mrp'];
                    $discountPct = $priceData['discount_percentage'];

                    // In-stock variant
                    $firstVar = $varsForColor->first(function ($v) {
                        $stock = $v->inventoryLevels->sum('on_hand') - $v->inventoryLevels->sum('reserved');
                        return $stock > 0;
                    }) ?? $varsForColor->first();

                    $inStock = $varsForColor->some(function ($v) {
                        return ($v->inventoryLevels->sum('on_hand') - $v->inventoryLevels->sum('reserved')) > 0;
                    });

                    $isVisualDesign = in_array(strtolower(trim($colorOption->name)), ['design', 'print', 'pattern', 'style'], true);
                    $optParam = $isVisualDesign ? strtolower(trim($colorOption->name)) : 'color';
                    $colorCode = WholesaleColorCode::resolveCode($colorName);
                    $colorHex = WholesaleColorCode::resolveHex($colorName) ?: ($isVisualDesign ? '#94a3b8' : null);
                    $url = url('/product/' . $product->slug . '?' . $optParam . '=' . urlencode($colorName));
                    $colorVideo = $product->getApprovedVideoForColor($colorName);

                    $cards->push(new ProductListingCard(
                        product: $product,
                        name: $product->name,
                        slug: $product->slug,
                        brand: $product->brand ?? 'DHANSREE ETHNIC',
                        colorName: $colorName,
                        colorCode: $colorCode,
                        colorHex: $colorHex,
                        primaryImageUrl: $imageUrl,
                        url: $url,
                        formattedPrice: $formattedPrice,
                        formattedMrp: $formattedMrp,
                        discountPercentage: $discountPct,
                        firstVariant: $firstVar,
                        variants: $varsForColor->values(),
                        hasMultipleVariants: $varsForColor->count() > 1,
                        inStock: $inStock,
                        video: $colorVideo,
                    ));

                    $colorCardsGenerated++;
                }
            }

            // Fallback: If no color cards generated (e.g. product without color option),
            // and no color filter was explicitly restricting it, yield standard product card
            if ($colorCardsGenerated === 0 && empty($normalizedColorFilter)) {
                $firstVar = $liveVariants->first(function ($v) {
                    $stock = $v->inventoryLevels->sum('on_hand') - $v->inventoryLevels->sum('reserved');
                    return $stock > 0;
                }) ?? $liveVariants->first();

                $inStock = $liveVariants->some(function ($v) {
                    return ($v->inventoryLevels->sum('on_hand') - $v->inventoryLevels->sum('reserved')) > 0;
                });

                $cards->push(new ProductListingCard(
                    product: $product,
                    name: $product->name,
                    slug: $product->slug,
                    brand: $product->brand ?? 'DHANSREE',
                    colorName: null,
                    colorCode: null,
                    colorHex: null,
                    primaryImageUrl: $product->primary_image_url ?? $product->images->first()?->url,
                    url: url('/product/' . $product->slug),
                    formattedPrice: $product->formatted_price,
                    formattedMrp: $product->formatted_mrp,
                    discountPercentage: $product->discount_percentage,
                    firstVariant: $firstVar,
                    variants: $liveVariants->values(),
                    hasMultipleVariants: $liveVariants->count() > 1,
                    inStock: $inStock,
                ));
            }
        }

        return $cards;
    }

    /**
     * Data for Women's Fashion Homepage (Hub 1).
     */
    public function getWomenFashionHomeData(): array
    {
        $womenCategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->where(function (Builder $q) {
                $q->whereIn('slug', self::WOMEN_FASHION_SLUGS)
                  ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::WOMEN_FASHION_SLUGS));
            })
            ->whereNotIn('slug', array_merge(self::BEDSHEET_SLUGS, self::JEWELLERY_SLUGS))
            ->orderBy('position')
            ->get();

        $featuredBlock = \App\Models\HomeBlock::where('type', \App\Enums\HomeBlockType::PRODUCT_RAIL)->first();
        $cardLimit = $featuredBlock?->rail_size ?: 16;

        $featuredQuery = Product::with([
            'category.parent',
            'variants.inventoryLevels',
            'variants.optionValues.option',
            'primaryImage',
            'images.productImageOptionValues',
            'images.productImageVariants',
            'options.values',
            'videos',
        ])
            ->where('status', ProductStatus::ACTIVE)
            ->whereHas('category', function (Builder $cq) use ($featuredBlock) {
                if ($featuredBlock?->rail_category_id) {
                    $cq->where('id', $featuredBlock->rail_category_id);
                } else {
                    $cq->whereIn('slug', self::WOMEN_FASHION_SLUGS)
                       ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::WOMEN_FASHION_SLUGS));
                }
            })
            ->whereDoesntHave('category', function (Builder $cq) {
                $cq->whereIn('slug', array_merge(self::BEDSHEET_SLUGS, self::JEWELLERY_SLUGS))
                   ->orWhere('slug', 'like', '%bedsheet%')
                   ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', array_merge(self::BEDSHEET_SLUGS, self::JEWELLERY_SLUGS))->orWhere('slug', 'like', '%bedsheet%'));
            })
            ->where(function (Builder $pq) {
                $pq->where('category_id', '!=', 13)
                   ->where('slug', 'not like', '%bedsheet%')
                   ->where('name', 'not like', '%bedsheet%');
            });

        $featuredProducts = $this->applyRankingOrder($featuredQuery, true)
            ->take(max(24, (int) $cardLimit * 2))
            ->get();

        $featuredCards = $this->expandProductsForListing($featuredProducts)->take($cardLimit);

        $smartLivingCategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->whereIn('slug', self::SMART_LIVING_SLUGS)
            ->orderBy('position')
            ->get();

        $now = now();
        $banners = \App\Models\HomepageBanner::where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        // Safety fallback 1: If no currently scheduled banners match, fall back to any active banners
        // so the storefront hero carousel never disappears when a schedule end date elapses.
        if ($banners->isEmpty()) {
            $banners = \App\Models\HomepageBanner::where('is_active', true)
                ->orderBy('position')
                ->orderBy('id')
                ->get();
        }

        // Safety fallback 2: If no active banners exist in database, display brand default banners
        if ($banners->isEmpty()) {
            $banners = collect([
                new \App\Models\HomepageBanner([
                    'id' => 1,
                    'title' => '',
                    'image_storage_key' => 'banners/hero_banner_festive_women_desktop.webp',
                    'image_alt_text' => 'Festive Elegance, Everyday Grace - Luxury Ethnic Suits',
                    'mobile_storage_key' => 'banners/hero_banner_festive_women_mobile.webp',
                    'mobile_alt_text' => 'Festive Elegance, Everyday Grace - Luxury Ethnic Suits',
                    'link_path' => '/collections/women-fashion',
                    'cta_label' => 'Shop The Royal Look',
                    'word_mode' => 'ON_PICTURE',
                    'is_active' => true,
                    'position' => 0,
                ]),
                new \App\Models\HomepageBanner([
                    'id' => 2,
                    'title' => '',
                    'image_storage_key' => 'banners/hero_banner_coords_women_desktop.webp',
                    'image_alt_text' => 'Contemporary Co-ords & Suit Sets - Modern Ethnic Fashion',
                    'mobile_storage_key' => 'banners/hero_banner_coords_women_mobile.webp',
                    'mobile_alt_text' => 'Contemporary Co-ords & Suit Sets - Modern Ethnic Fashion',
                    'link_path' => '/women-two-piece-sets-co-ord',
                    'cta_label' => 'Explore Collection',
                    'word_mode' => 'ON_PICTURE',
                    'is_active' => true,
                    'position' => 1,
                ]),
            ]);
        }

        $store = StoreSettings::current();
        $heroBlock = \App\Models\HomeBlock::where('type', \App\Enums\HomeBlockType::HERO)->where('is_visible', true)->first();

        $instagramBlock = null;
        try {
            $instagramBlock = \App\Models\HomeBlock::where('type', \App\Enums\HomeBlockType::INSTAGRAM)->first();
            if (!$instagramBlock && \Illuminate\Support\Facades\Schema::hasTable('home_blocks')) {
                try {
                    $maxPos = (int) (\App\Models\HomeBlock::max('position') ?? 6);
                    $instagramBlock = \App\Models\HomeBlock::create([
                        'type' => \App\Enums\HomeBlockType::INSTAGRAM,
                        'position' => $maxPos + 1,
                        'is_visible' => true,
                        'heading' => 'Watch in Motion',
                        'eyebrow' => 'See The Drape & Flow Live',
                        'body' => 'Tap any reel to see real fabric movement, intricate motifs & shop the exact look.',
                        'primary_label' => 'View All Reels',
                        'primary_path' => '/instragram',
                    ]);
                } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        if (!$instagramBlock) {
            $instagramBlock = new \App\Models\HomeBlock([
                'type' => \App\Enums\HomeBlockType::INSTAGRAM,
                'position' => 6,
                'is_visible' => true,
                'heading' => 'Watch in Motion',
                'eyebrow' => 'See The Drape & Flow Live',
                'body' => 'Tap any reel to see real fabric movement, intricate motifs & shop the exact look.',
                'primary_label' => 'View All Reels',
                'primary_path' => '/instragram',
            ]);
        }

        $instagramFeed = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('instagram_posts')) {
                $instagramFeed = \App\Models\InstagramPost::query()
                    ->visible()
                    ->with(['taggedProduct.defaultVariant', 'taggedProduct.videos'])
                    ->orderBy('position')
                    ->orderByDesc('id')
                    ->take(12)
                    ->get();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Instagram feed load skipped safely: ' . $e->getMessage());
            $instagramFeed = collect();
        }

        $homeBlocks = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('home_blocks')) {
                $homeBlocks = \App\Models\HomeBlock::with(['railCategory', 'homeBlockItems' => fn($q) => $q->orderBy('position')->orderBy('id')])
                    ->where('is_visible', true)
                    ->orderBy('position')
                    ->orderBy('id')
                    ->get();
            }
        } catch (\Throwable $e) {
            $homeBlocks = collect();
        }

        // Bedsheet spotlight products (for BEDSHEETS_SPOTLIGHT & Jaipuri Bedsheets tab)
        $bedsheetProducts = collect();
        try {
            $bedsheetQuery = Product::with([
                'category',
                'variants.inventoryLevels',
                'variants.optionValues.option',
                'primaryImage',
                'images.productImageOptionValues',
                'images.productImageVariants',
                'options.values',
                'videos',
            ])
                ->where('status', ProductStatus::ACTIVE)
                ->where(function (Builder $q) {
                    $q->whereHas('category', fn(Builder $cq) => $cq->whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])->orWhere('slug', 'like', '%bedsheet%'))
                      ->orWhere('slug', 'like', '%bedsheet%');
                })
                ->whereDoesntHave('category', function (Builder $q) {
                    $q->whereIn('slug', ['home-essentials', 'smart-gadgets', 'mobile-accessories', 'car-accessories', 'kitchen-essentials', 'home-and-lifestyle'])
                      ->where('slug', 'not like', '%bedsheet%');
                });
            $bedsheetProducts = $this->applyRankingOrder($bedsheetQuery, true)->take(12)->get();
        } catch (\Throwable $e) {
            $bedsheetProducts = collect();
        }

        $bedsheetCards = $this->expandProductsForListing($bedsheetProducts)->take(10);

        // Jewellery spotlight & tab products (loaded ONLY when Jewellery storefront section is enabled)
        $jewelleryEnabled = $store->isJewelleryEnabled();
        $jewelleryProducts = collect();
        $jewelleryCards = collect();
        if ($jewelleryEnabled) {
            try {
                $jewelleryQuery = Product::with([
                    'category',
                    'variants.inventoryLevels',
                    'variants.optionValues.option',
                    'primaryImage',
                    'images.productImageOptionValues',
                    'images.productImageVariants',
                    'options.values',
                    'videos',
                ])
                    ->where('status', ProductStatus::ACTIVE)
                    ->whereHas('category', fn(Builder $cq) => $cq->whereIn('slug', self::JEWELLERY_SLUGS)
                        ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::JEWELLERY_SLUGS)));
                $jewelleryProducts = $this->applyRankingOrder($jewelleryQuery, true)->take(12)->get();
                $jewelleryCards = $this->expandProductsForListing($jewelleryProducts)->take(10);
            } catch (\Throwable $e) {
                $jewelleryProducts = collect();
                $jewelleryCards = collect();
            }
        }

        // Build per-tab product collections for interactive New Arrivals tabs
        $tabDefs = [
            'ALL' => 'All New Arrivals',
            'women-suit-set' => '3-Piece Suit Sets',
            'anarkali-kurta-sets' => 'Anarkali Sets',
            'kurta-set' => 'Kurta Sets',
            'women-two-piece-sets-co-ord' => 'Co-ord Sets',
            'jaipuri-bedsheets' => 'Jaipuri Bedsheets',
        ];
        if ($jewelleryEnabled) {
            $tabDefs['jewellery'] = 'Imitation Jewellery';
        }

        $tabLimit = min(15, max(10, (int) ($cardLimit ?: 15)));
        $homeTabCollections = [];
        $homeTabCollections['ALL'] = $featuredCards->take($tabLimit)->values();

        foreach (['women-suit-set', 'anarkali-kurta-sets', 'kurta-set', 'women-two-piece-sets-co-ord'] as $slugKey) {
            $matching = $featuredProducts->filter(function ($p) use ($slugKey) {
                $catSlug = strtolower((string) ($p->category?->slug ?? ''));
                $parentSlug = strtolower((string) ($p->category?->parent?->slug ?? ''));
                return $catSlug === $slugKey || $parentSlug === $slugKey;
            });

            if ($matching->count() < 5) {
                $catRecord = Category::where('slug', $slugKey)->first();
                if ($catRecord) {
                    $extraQuery = Product::with([
                        'category',
                        'variants.inventoryLevels',
                        'variants.optionValues.option',
                        'primaryImage',
                        'images.productImageOptionValues',
                        'images.productImageVariants',
                        'options.values',
                        'videos',
                    ])
                        ->where('status', ProductStatus::ACTIVE)
                        ->where(function (Builder $q) use ($catRecord) {
                            $q->where('category_id', $catRecord->id)
                              ->orWhereHas('category', fn(Builder $cq) => $cq->where('parent_id', $catRecord->id));
                        });
                    $matching = $this->applyRankingOrder($extraQuery, true)->take(12)->get();
                }
            }

            $homeTabCollections[$slugKey] = $this->expandProductsForListing($matching)->take($tabLimit)->values();
        }
        $homeTabCollections['jaipuri-bedsheets'] = $bedsheetCards->take($tabLimit)->values();
        if ($jewelleryEnabled) {
            $homeTabCollections['jewellery'] = $jewelleryCards->take($tabLimit)->values();
        }

        // Category image fallback map for story rail / occasion cards
        $categoryImageMap = [
            '/women-fashion' => $featuredCards->first()?->primaryImageUrl,
            '/women-suit-set' => $homeTabCollections['women-suit-set']->first()?->primaryImageUrl ?? $featuredCards->first()?->primaryImageUrl,
            '/anarkali-kurta-sets' => $homeTabCollections['anarkali-kurta-sets']->first()?->primaryImageUrl ?? $featuredCards->first()?->primaryImageUrl,
            '/kurta-set' => $homeTabCollections['kurta-set']->first()?->primaryImageUrl ?? $featuredCards->first()?->primaryImageUrl,
            '/women-two-piece-sets-co-ord' => $homeTabCollections['women-two-piece-sets-co-ord']->first()?->primaryImageUrl ?? $featuredCards->first()?->primaryImageUrl,
            '/jaipuri-bedsheets' => $bedsheetCards->first()?->primaryImageUrl ?? asset('images/bedsheets/sanganeri_indigo.webp'),
            '/instragram' => $featuredCards->last()?->primaryImageUrl ?? $featuredCards->first()?->primaryImageUrl,
        ];
        if ($jewelleryEnabled) {
            $categoryImageMap['/jewellery'] = $jewelleryCards->first()?->primaryImageUrl ?? $featuredCards->first()?->primaryImageUrl;
        }

        // Approved customer reviews for Voices of Dhansree Women
        $homeReviews = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('reviews')) {
                $homeReviews = \App\Models\Review::approved()
                    ->with(['product', 'customer'])
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->take(4)
                    ->get();
            }
        } catch (\Throwable $e) {
            $homeReviews = collect();
        }

        return [
            'homeBlocks' => $homeBlocks,
            'categories' => $womenCategories,
            'featuredProducts' => $featuredCards,
            'featuredBlock' => $featuredBlock,
            'homeTabDefs' => $tabDefs,
            'homeTabCollections' => $homeTabCollections,
            'bedsheetSpotlightProducts' => $bedsheetProducts->take(4),
            'jewellerySpotlightProducts' => $jewelleryProducts->take(4),
            'categoryImageMap' => $categoryImageMap,
            'homeReviews' => $homeReviews,
            'smartLivingCategories' => $smartLivingCategories,
            'banners' => $banners,
            'store' => $store,
            'heroBlock' => $heroBlock,
            'quickLinksData' => $this->resolveQuickLinksForHome(),
            'instagramBlock' => $instagramBlock,
            'instagramFeed' => $instagramFeed,
        ];

    }

    /**
     * Data for Smart Living & Essentials Hub (Hub 2).
     */
    public function getSmartLivingHubData(): array
    {
        $smartCategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->where(function (Builder $q) {
                $q->whereIn('slug', self::SMART_LIVING_SLUGS)
                  ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::SMART_LIVING_SLUGS));
            })
            ->orderBy('position')
            ->get();

        $products = Product::with(['category', 'variants.inventoryLevels', 'primaryImage', 'images'])
            ->where('status', ProductStatus::ACTIVE)
            ->whereHas('category', function (Builder $cq) {
                $cq->whereIn('slug', self::SMART_LIVING_SLUGS)
                   ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::SMART_LIVING_SLUGS));
            })
            ->latest('published_at')
            ->get();

        $womenCategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->whereIn('slug', self::WOMEN_FASHION_SLUGS)
            ->whereNotIn('slug', array_merge(self::BEDSHEET_SLUGS, self::JEWELLERY_SLUGS))
            ->orderBy('position')
            ->get();

        $heroQuery = Product::with(['primaryImage', 'images'])
            ->where('status', ProductStatus::ACTIVE)
            ->whereHas('category', function (Builder $cq) {
                $cq->whereIn('slug', self::WOMEN_FASHION_SLUGS)
                   ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::WOMEN_FASHION_SLUGS));
            })
            ->whereDoesntHave('category', function (Builder $cq) {
                $cq->whereIn('slug', array_merge(self::BEDSHEET_SLUGS, self::JEWELLERY_SLUGS))
                   ->orWhere('slug', 'like', '%bedsheet%');
            })
            ->where('slug', 'not like', '%bedsheet%');

        $featuredWomenProduct = $this->applyRankingOrder($heroQuery, true)->first();

        $store = StoreSettings::current();

        return [
            'categories' => $smartCategories,
            'products' => $products,
            'womenCategories' => $womenCategories,
            'featuredWomenProduct' => $featuredWomenProduct,
            'store' => $store,
        ];
    }

    /**
     * Data for category collection page with filters.
     */
    /**
     * Resolves all category IDs for a given category (including all descendants and women's fashion umbrella).
     */
    public function getAllCategoryIds(Category $category): array
    {
        if ($category->slug === 'women-fashion') {
            return Category::whereNull('archived_at')
                ->where(function (Builder $q) use ($category) {
                    $q->whereIn('slug', self::WOMEN_FASHION_SLUGS)
                      ->orWhere('id', $category->id)
                      ->orWhere('parent_id', $category->id)
                      ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::WOMEN_FASHION_SLUGS));
                })
                ->pluck('id')
                ->all();
        }

        $ids = [$category->id];
        $currentParentIds = [$category->id];

        while (!empty($currentParentIds)) {
            $childIds = Category::whereIn('parent_id', $currentParentIds)
                ->whereNull('archived_at')
                ->pluck('id')
                ->all();

            if (empty($childIds)) {
                break;
            }

            $ids = array_merge($ids, $childIds);
            $currentParentIds = $childIds;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Data for category collection page with filters.
     */
    public function getCategoryPageData(string $slug, array $filters = []): array
    {
        $category = Category::with(['parent', 'categoryContent'])
            ->where('slug', $slug)
            ->whereNull('archived_at')
            ->firstOrFail();

        $categoryIds = $this->getAllCategoryIds($category);
        $listing = $this->executeListingQuery($categoryIds, $filters);
        $categoryContent = $category->categoryContent;
        $explore = $this->resolveExploreOtherCategories($category);

        return [
            'category' => $category,
            'categoryContent' => $categoryContent,
            'products' => $listing['products'],
            'productCards' => $listing['productCards'],
            'isSmartLiving' => $this->isSmartLivingCategory($category),
            'filters' => $filters,
            'availableOptions' => $listing['availableOptions'],
            'selectedOptions' => $listing['selectedOptions'],
            'quickLinksData' => $this->resolveQuickLinksForCategory($category),
            'bottomSeoData' => $this->resolveBottomContentForCategory($category, $categoryContent),
            'faqs' => $this->resolveFaqsForCategory($category, $categoryContent),
            'exploreCategories' => $explore['categories'],
            'exploreProductCards' => $explore['productCards'],
            'exploreMeta' => $explore['meta'] ?? null,
        ];
    }

    /**
     * Data for collection page with filters (gathers multiple categories).
     */
    public function getCollectionPageData(string $slug, array $filters = []): array
    {
        $collection = \App\Models\Collection::with('categories')
            ->where('slug', $slug)
            ->first();

        if (!$collection) {
            if ($slug === 'women-fashion') {
                $collection = new \App\Models\Collection([
                    'name' => 'Women Fashion',
                    'slug' => 'women-fashion',
                    'heading' => "Women's Ethnic Wear & Festive Edit",
                    'intro' => 'Explore handcrafted pure cotton kurta sets, contemporary two-piece co-ords, regal anarkalis, and celebratory suit sets.',
                    'is_visible' => true,
                    'seo_title' => "Women's Ethnic Wear, Kurtis, Co-ords & Suits Online | Dhansree",
                    'seo_description' => "Shop women's ethnic fashion online at Dhansree. Handcrafted cotton suits with dupattas, co-ords, anarkalis and kurta sets with free express shipping.",
                ]);
            } elseif ($slug === 'everyday-essentials') {
                $collection = new \App\Models\Collection([
                    'name' => 'Everyday Essentials',
                    'slug' => 'everyday-essentials',
                    'heading' => 'Everyday Essentials & Smart Living',
                    'intro' => 'Discover quality-tested smart gadgets, fast chargers, multi-cables, and home essentials at factory-direct prices.',
                    'is_visible' => true,
                    'seo_title' => 'Everyday Essentials, Tech Accessories & Smart Gadgets | Dhansree',
                    'seo_description' => 'Explore fast charging cables, compact steamers, lifestyle accessories, and smart home essentials with direct customer value.',
                ]);
            } else {
                abort(404, 'Collection not found.');
            }
        }

        $categoryIds = [];
        if ($collection->relationLoaded('categories') && $collection->categories->isNotEmpty()) {
            foreach ($collection->categories as $cat) {
                $categoryIds = array_merge($categoryIds, $this->getAllCategoryIds($cat));
            }
        } elseif ($slug === 'women-fashion') {
            $categoryIds = Category::whereNull('archived_at')
                ->where(function (Builder $q) {
                    $q->whereIn('slug', self::WOMEN_FASHION_SLUGS)
                      ->orWhere('parent_id', 3)
                      ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::WOMEN_FASHION_SLUGS));
                })
                ->pluck('id')
                ->all();
        } elseif ($slug === 'everyday-essentials') {
            $categoryIds = Category::whereNull('archived_at')
                ->where(function (Builder $q) {
                    $q->whereIn('slug', self::SMART_LIVING_SLUGS)
                      ->orWhere('parent_id', 4)
                      ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::SMART_LIVING_SLUGS));
                })
                ->pluck('id')
                ->all();
        }

        $categoryIds = array_values(array_unique($categoryIds));
        $listing = $this->executeListingQuery($categoryIds, $filters);

        $isSmartLiving = ($slug === 'everyday-essentials') || (
            $collection->relationLoaded('categories') &&
            $collection->categories->isNotEmpty() &&
            $this->isSmartLivingCategory($collection->categories->first())
        );

        $explore = $this->resolveExploreOtherCategories(
            $collection->relationLoaded('categories') && $collection->categories->count() === 1
                ? $collection->categories->first()
                : null
        );

        $bottomSeoData = [
            'eyebrow' => 'Curated Ethnic Collection',
            'heading' => ($collection->heading ?: $collection->name) . ' — Crafted by Dhansree Trends',
            'body' => $collection->intro ?: "Explore our thoughtfully curated {$collection->name} edit crafted in breathable pure cotton and timeless Indian prints, with Cash on Delivery and express dispatch across India.",
            'highlights' => ['100% Breathable Pure Cotton', 'Artisan Handcrafted Prints', 'Free Shipping Above ₹999', '7-Day Easy Exchanges'],
        ];

        return [
            'collection' => $collection,
            'products' => $listing['products'],
            'productCards' => $listing['productCards'],
            'isSmartLiving' => $isSmartLiving,
            'filters' => $filters,
            'availableOptions' => $listing['availableOptions'],
            'selectedOptions' => $listing['selectedOptions'],
            'quickLinksData' => $this->resolveQuickLinksForCollection($collection),
            'bottomSeoData' => $bottomSeoData,
            'faqs' => $this->resolveStoreFaqs(),
            'exploreCategories' => $explore['categories'],
            'exploreProductCards' => $explore['productCards'],
        ];
    }

    /**
     * Executes the filtered, sorted, paginated product query and dynamic option aggregation for given category IDs.
     */
    protected function executeListingQuery(array $categoryIds, array $filters = []): array
    {
        // Fetch all active product IDs in these categories
        $baseActiveProductIds = Product::where('status', ProductStatus::ACTIVE)
            ->whereIn('category_id', $categoryIds)
            ->pluck('id');

        // Dynamically discover all option dimensions and their distinct values
        $options = ProductOption::whereIn('product_id', $baseActiveProductIds)
            ->with(['values' => fn($q) => $q->orderBy('position')->orderBy('id')])
            ->orderBy('position')
            ->get();

        $availableOptions = [];
        foreach ($options as $opt) {
            $rawName = trim((string) $opt->name);
            if ($rawName === '') {
                continue;
            }
            $dimName = ucfirst($rawName);
            if (!isset($availableOptions[$dimName])) {
                $availableOptions[$dimName] = collect();
            }
            foreach ($opt->values as $valObj) {
                $vStr = trim((string) $valObj->value);
                if ($vStr !== '') {
                    $availableOptions[$dimName]->push($vStr);
                }
            }
        }

        // De-duplicate and order values per option dimension
        foreach ($availableOptions as $dimName => $vals) {
            $uniqueVals = $vals->unique()->values()->all();
            if (in_array(strtolower($dimName), ['size', 'sizes', 'fit'])) {
                $sizeOrder = ['XXS' => 1, 'XS' => 2, 'S' => 3, 'M' => 4, 'L' => 5, 'XL' => 6, 'XXL' => 7, '2XL' => 7, '3XL' => 8, '4XL' => 9, '5XL' => 10, 'Free Size' => 11];
                usort($uniqueVals, function ($a, $b) use ($sizeOrder) {
                    $aOrder = $sizeOrder[strtoupper(trim($a))] ?? 99;
                    $bOrder = $sizeOrder[strtoupper(trim($b))] ?? 99;
                    if ($aOrder !== $bOrder) {
                        return $aOrder <=> $bOrder;
                    }
                    return strnatcasecmp($a, $b);
                });
            } else {
                natcasesort($uniqueVals);
                $uniqueVals = array_values($uniqueVals);
            }
            $availableOptions[$dimName] = $uniqueVals;
        }
        $availableOptions = array_filter($availableOptions, fn($vals) => !empty($vals));

        // Parse and validate selected option filters from request
        $selectedOptions = [];
        foreach ($availableOptions as $dimName => $availVals) {
            $paramVal = null;
            $lowerDim = strtolower($dimName);
            $slugDim = Str::slug($dimName, '_');

            if (isset($filters['options'][$dimName])) {
                $paramVal = $filters['options'][$dimName];
            } elseif (isset($filters['options'][$lowerDim])) {
                $paramVal = $filters['options'][$lowerDim];
            } elseif (isset($filters[$lowerDim])) {
                $paramVal = $filters[$lowerDim];
            } elseif (isset($filters[$slugDim])) {
                $paramVal = $filters[$slugDim];
            } elseif (isset($filters[$dimName])) {
                $paramVal = $filters[$dimName];
            }

            if ($paramVal !== null && $paramVal !== '') {
                $rawVals = is_array($paramVal) ? $paramVal : explode(',', (string) $paramVal);
                $cleanVals = array_filter(array_map('trim', $rawVals), fn($v) => $v !== '');
                if (!empty($cleanVals)) {
                    $validSelected = [];
                    foreach ($availVals as $av) {
                        foreach ($cleanVals as $cv) {
                            if (strcasecmp($av, $cv) === 0) {
                                $validSelected[] = $av;
                                break;
                            }
                        }
                    }
                    if (!empty($validSelected)) {
                        $selectedOptions[$dimName] = array_values(array_unique($validSelected));
                    }
                }
            }
        }

        $query = Product::with([
            'category',
            'variants.inventoryLevels',
            'variants.optionValues.option',
            'primaryImage',
            'images.productImageOptionValues',
            'images.productImageVariants',
            'options.values',
            'videos',
        ])
            ->where('status', ProductStatus::ACTIVE)
            ->whereIn('category_id', $categoryIds);

        // Price range filter
        if (!empty($filters['min_price'])) {
            $minPaise = (int) round(((float) $filters['min_price']) * 100);
            $query->whereHas('variants', fn($vq) => $vq->where('price_paise', '>=', $minPaise));
        }
        if (!empty($filters['max_price'])) {
            $maxPaise = (int) round(((float) $filters['max_price']) * 100);
            $query->whereHas('variants', fn($vq) => $vq->where('price_paise', '<=', $maxPaise));
        }

        // In-stock only filter
        if (!empty($filters['in_stock'])) {
            $query->whereHas('variants.inventoryLevels', function (Builder $iq) {
                $iq->whereRaw('(on_hand - reserved) > 0');
            });
        }

        // Apply dynamic option filters (e.g. Color, Size, etc.)
        foreach ($selectedOptions as $dimName => $vals) {
            $query->whereHas('options', function (Builder $oq) use ($dimName, $vals) {
                $oq->whereRaw('LOWER(name) = ?', [strtolower($dimName)])
                   ->whereHas('values', function (Builder $vq) use ($vals) {
                       $vq->whereIn('value', $vals);
                   });
            });
        }

        // Sort
        match ($filters['sort'] ?? 'popular') {
            'price_asc' => $query->orderBy(
                ProductVariant::select('price_paise')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->orderBy('price_paise', 'asc')
                    ->limit(1)
            ),
            'price_desc' => $query->orderByDesc(
                ProductVariant::select('price_paise')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->orderBy('price_paise', 'desc')
                    ->limit(1)
            ),
            'newest' => $this->applyRankingOrder($query, true),
            'ranking' => $this->applyRankingOrder($query, false),
            default => $this->applyRankingOrder($query, false),
        };

        $products = $query->paginate(16)->withQueryString();

        $visualFilter = $selectedOptions['Color'] ?? $selectedOptions['Design'] ?? $selectedOptions['Print'] ?? $selectedOptions['Pattern'] ?? null;
        $productCards = $this->expandProductsForListing($products->items(), $visualFilter);

        return [
            'products' => $products,
            'productCards' => $productCards,
            'availableOptions' => $availableOptions,
            'selectedOptions' => $selectedOptions,
        ];
    }

    /**
     * Data for product detail page.
     */
    public function getProductDetailPageData(string $slug): array
    {
        $product = Product::with([
            'category.parent',
            'productContent',
            'videos',
            'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position')->with(['optionValues', 'inventoryLevels']),
            'options' => fn($q) => $q->orderBy('position')->with(['values' => fn($vq) => $vq->orderBy('position')]),
            'images' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues']),
            'productAttributes' => fn($q) => $q->orderBy('position'),
        ])
        ->where('slug', $slug)
        ->where('status', ProductStatus::ACTIVE)
        ->firstOrFail();

        // Related products in the same category
        $relatedProducts = Product::with(['primaryImage', 'variants.inventoryLevels', 'videos'])
            ->where('status', ProductStatus::ACTIVE)
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->take(4)
            ->get();

        $isSmartLiving = $this->isSmartLivingCategory($product->category);
        $sizeChart = $isSmartLiving ? null : $this->resolveSizeChartForCategory($product->category);
        $store = StoreSettings::current();

        return [
            'product' => $product,
            'relatedProducts' => $relatedProducts,
            'sizeChart' => $sizeChart,
            'isSmartLiving' => $isSmartLiving,
            'store' => $store,
            'quickLinksData' => $this->resolveQuickLinksForProduct($product),
            'faqs' => $this->resolveFaqsForProduct($product),
        ];
    }

    /**
     * Resolve size chart for a category, walking up parent category hierarchy.
     */
    public function resolveSizeChartForCategory(?Category $category): ?array
    {
        if (!$category) {
            return null;
        }

        // Build chain of category IDs: leaf first, then parents up to root
        $chainIds = [];
        $currentId = $category->id;
        while ($currentId) {
            $chainIds[] = $currentId;
            $parent = Category::where('id', $currentId)->value('parent_id');
            $currentId = $parent ? (int) $parent : null;
        }

        $found = null;
        if (!empty($chainIds)) {
            $charts = SizeChart::whereIn('category_id', $chainIds)
                ->with(['rows' => fn($q) => $q->orderBy('position')->orderBy('id')])
                ->get()
                ->keyBy('category_id');

            // Pick nearest category in chain (leaf first)
            foreach ($chainIds as $catId) {
                if ($charts->has($catId)) {
                    $found = $charts->get($catId);
                    break;
                }
            }
        }

        // If no direct chart was found on this category/parent, but it is a Women's Fashion category,
        // fall back to the default Women's ethnic wear size chart.
        if (!$found && !$this->isSmartLivingCategory($category)) {
            $found = SizeChart::with(['rows' => fn($q) => $q->orderBy('position')->orderBy('id')])->first();
        }

        if (!$found) {
            return null;
        }

        $columns = is_array($found->columns) ? $found->columns : (json_decode((string) ($found->columns ?? '[]'), true) ?: []);
        $rawRows = $found->rows ?? collect();

        $rows = [];
        foreach ($rawRows as $row) {
            $rowVals = is_array($row->values) ? $row->values : (json_decode((string) ($row->values ?? '[]'), true) ?: []);
            $aligned = [];
            foreach ($columns as $idx => $col) {
                $val = isset($rowVals[$idx]) ? trim((string) $rowVals[$idx]) : '';
                $aligned[] = $val;
            }
            $rows[] = [
                'label' => $row->label,
                'values' => $aligned,
            ];
        }

        $image = null;
        if ($found->image_url) {
            $image = [
                'url' => $found->image_url,
                'alt_text' => $found->image_alt_text ?? $found->title,
                'width' => $found->image_width,
                'height' => $found->image_height,
            ];
        }

        $hasTable = count($columns) > 0 && count($rows) > 0;
        if (!$hasTable && !$image) {
            return null;
        }

        return [
            'id' => $found->id,
            'title' => $found->title ?? 'Size guide',
            'note' => $found->note,
            'columns' => $columns,
            'rows' => $rows,
            'image' => $image,
            'picture_is_the_chart' => (count($rows) === 0 && !empty($image)),
        ];
    }

    /**
     * Search products.
     */
    public function search(string $keyword, array $filters = []): LengthAwarePaginator
    {
        $clean = trim($keyword);
        if ($clean === '') {
            return new LengthAwarePaginator([], 0, 16);
        }

        $term = '%' . $clean . '%';
        $words = array_values(array_filter(explode(' ', $clean), fn($w) => mb_strlen($w) > 1));

        $query = Product::with([
            'category',
            'variants.inventoryLevels',
            'variants.optionValues.option',
            'primaryImage',
            'images.productImageOptionValues',
            'images.productImageVariants',
            'options.values',
            'videos',
        ])
            ->where('status', ProductStatus::ACTIVE)
            ->where(function (Builder $q) use ($clean, $term, $words) {
                // Exact phrase matching across product fields, category, or SKU
                $q->where('name', 'like', $term)
                  ->orWhere('brand', 'like', $term)
                  ->orWhere('short_description', 'like', $term)
                  ->orWhere('description', 'like', $term)
                  ->orWhereHas('category', fn(Builder $cq) => $cq->where('name', 'like', $term)->orWhere('slug', 'like', $term))
                  ->orWhereHas('variants', fn(Builder $vq) => $vq->where('sku', 'like', $term))
                  ->orWhereHas('productAttributes', fn(Builder $aq) => $aq->where('value', 'like', $term));

                // Multi-word matching: match all words in title/description/category
                if (count($words) > 1) {
                    $q->orWhere(function (Builder $sub) use ($words) {
                        foreach ($words as $word) {
                            $stem = preg_replace('/(ies|es|s)$/i', '', $word);
                            $wTerm = '%' . (mb_strlen($stem) >= 3 ? $stem : $word) . '%';
                            $sub->where(function (Builder $wq) use ($wTerm) {
                                $wq->where('name', 'like', $wTerm)
                                   ->orWhere('short_description', 'like', $wTerm)
                                   ->orWhere('description', 'like', $wTerm)
                                   ->orWhereHas('category', fn(Builder $cq) => $cq->where('name', 'like', $wTerm)->orWhere('slug', 'like', $wTerm));
                            });
                        }
                    });
                } else {
                    // Single word plural/stem fallback (e.g. kurties -> kurt, suits -> suit)
                    $single = $words[0] ?? $clean;
                    $stem = preg_replace('/(ies|es|s)$/i', '', $single);
                    if (mb_strlen($stem) >= 3 && strtolower($stem) !== strtolower($single)) {
                        $sTerm = '%' . $stem . '%';
                        $q->orWhere('name', 'like', $sTerm)
                          ->orWhere('short_description', 'like', $sTerm)
                          ->orWhere('description', 'like', $sTerm)
                          ->orWhereHas('category', fn(Builder $cq) => $cq->where('name', 'like', $sTerm)->orWhere('slug', 'like', $sTerm));
                    }
                }
            });

        if (!StoreSettings::current()->isJewelleryEnabled()) {
            $query->whereDoesntHave('category', function (Builder $cq) {
                $cq->whereIn('slug', self::JEWELLERY_SLUGS)
                   ->orWhereHas('parent', fn(Builder $pq) => $pq->whereIn('slug', self::JEWELLERY_SLUGS));
            });
        }

        // Price range filter
        if (!empty($filters['min_price'])) {
            $minPaise = (int) round(((float) $filters['min_price']) * 100);
            $query->whereHas('variants', fn($vq) => $vq->where('price_paise', '>=', $minPaise));
        }
        if (!empty($filters['max_price'])) {
            $maxPaise = (int) round(((float) $filters['max_price']) * 100);
            $query->whereHas('variants', fn($vq) => $vq->where('price_paise', '<=', $maxPaise));
        }

        // In-stock only filter
        if (!empty($filters['in_stock'])) {
            $query->whereHas('variants.inventoryLevels', function (Builder $iq) {
                $iq->whereRaw('(on_hand - reserved) > 0');
            });
        }

        // Sort
        match ($filters['sort'] ?? 'relevance') {
            'price_asc' => $query->orderBy(
                ProductVariant::select('price_paise')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->orderBy('price_paise', 'asc')
                    ->limit(1)
            ),
            'price_desc' => $query->orderByDesc(
                ProductVariant::select('price_paise')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->orderBy('price_paise', 'desc')
                    ->limit(1)
            ),
            'newest' => $this->applyRankingOrder($query, true),
            'ranking' => $this->applyRankingOrder($query, false),
            default => $this->applyRankingOrder($query, false),
        };

        return $query->paginate(16)->withQueryString();
    }

    /**
     * Megamenu categories list categorized by Hub.
     */
    public function getMegamenuData(): array
    {
        $all = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->orderBy('position')
            ->get();

        $women = [];
        $smart = [];

        foreach ($all as $cat) {
            if ($this->isSmartLivingCategory($cat)) {
                $smart[] = $cat;
            } else {
                $women[] = $cat;
            }
        }

        return [
            'womenFashionCategories' => $women,
            'smartLivingCategories' => $smart,
        ];
    }

    /**
     * Resolve Quick Links for Homepage.
     */
    public function resolveQuickLinksForHome(): ?array
    {
        $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
            ->where('is_visible', true)
            ->where('show_on_home', true)
            ->orderBy('position')
            ->orderByDesc('id')
            ->first();

        if (!$group || $group->quickLinks->isEmpty()) {
            return null;
        }

        return [
            'title' => $group->title,
            'links' => $group->quickLinks,
        ];
    }

    /**
     * Resolve Quick Links for general storefront pages (search, catalogue, FAQ, content pages, etc.).
     */
    public function resolveGlobalQuickLinks(): ?array
    {
        $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
            ->where('is_visible', true)
            ->where(function ($q) {
                $q->where('show_on_listing', true)
                  ->orWhere('show_on_home', true)
                  ->orWhere('show_on_product', true);
            })
            ->orderBy('position')
            ->orderByDesc('id')
            ->first();

        if (!$group || $group->quickLinks->isEmpty()) {
            $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
                ->where('is_visible', true)
                ->orderBy('position')
                ->orderByDesc('id')
                ->first();
        }

        if (!$group || $group->quickLinks->isEmpty()) {
            return null;
        }

        return [
            'title' => $group->title,
            'links' => $group->quickLinks,
        ];
    }

    /**
     * Resolve Quick Links for Category listing page.
     */
    public function resolveQuickLinksForCategory(?Category $category): ?array
    {
        if (!$category) {
            return null;
        }

        $categoryContent = \App\Models\CategoryContent::where('category_id', $category->id)->first();
        $mode = $categoryContent?->quick_links_mode ?? 'INHERIT';

        if (in_array($mode, ['NONE', 'HIDE'], true)) {
            return null;
        }

        if ($mode === 'CUSTOM' && $categoryContent?->quick_link_group_id) {
            $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
                ->where('is_visible', true)
                ->where('id', $categoryContent->quick_link_group_id)
                ->first();

            if ($group && $group->quickLinks->isNotEmpty()) {
                return ['title' => $group->title, 'links' => $group->quickLinks];
            }
            return null;
        }

        // INHERIT: find first visible group with show_on_listing
        $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
            ->where('is_visible', true)
            ->where('show_on_listing', true)
            ->orderBy('position')
            ->orderByDesc('id')
            ->first();

        if ($group && $group->quickLinks->isNotEmpty()) {
            return ['title' => $group->title, 'links' => $group->quickLinks];
        }

        return null;
    }

    /**
     * Resolve Quick Links for Curated Collection page.
     */
    public function resolveQuickLinksForCollection(?\App\Models\Collection $collection): ?array
    {
        if ($collection && $collection->quick_link_group_id) {
            $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
                ->where('is_visible', true)
                ->where('id', $collection->quick_link_group_id)
                ->first();

            if ($group && $group->quickLinks->isNotEmpty()) {
                return ['title' => $group->title, 'links' => $group->quickLinks];
            }
        }

        // Default listing group
        $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
            ->where('is_visible', true)
            ->where('show_on_listing', true)
            ->orderBy('position')
            ->orderByDesc('id')
            ->first();

        if ($group && $group->quickLinks->isNotEmpty()) {
            return ['title' => $group->title, 'links' => $group->quickLinks];
        }

        return null;
    }

    /**
     * Resolve Quick Links for Product Detail page.
     */
    public function resolveQuickLinksForProduct(?Product $product): ?array
    {
        if (!$product) {
            return null;
        }

        $productContent = $product->relationLoaded('productContent')
            ? $product->productContent
            : \App\Models\ProductContent::where('product_id', $product->id)->first();

        $mode = $productContent?->quick_links_mode ?? 'INHERIT';

        if (in_array($mode, ['NONE', 'HIDE'], true)) {
            return null;
        }

        if ($mode === 'CUSTOM' && $productContent?->quick_link_group_id) {
            $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
                ->where('is_visible', true)
                ->where('id', $productContent->quick_link_group_id)
                ->first();

            if ($group && $group->quickLinks->isNotEmpty()) {
                return ['title' => $group->title, 'links' => $group->quickLinks];
            }
            return null;
        }

        // INHERIT: check category quick links first, then check show_on_product
        if ($product->category) {
            $catLinks = $this->resolveQuickLinksForCategory($product->category);
            if ($catLinks) {
                return $catLinks;
            }
        }

        $group = \App\Models\QuickLinkGroup::with(['quickLinks' => fn($q) => $q->orderBy('position')->orderBy('id')])
            ->where('is_visible', true)
            ->where('show_on_product', true)
            ->orderBy('position')
            ->orderByDesc('id')
            ->first();

        if ($group && $group->quickLinks->isNotEmpty()) {
            return ['title' => $group->title, 'links' => $group->quickLinks];
        }

        return null;
    }

    /**
     * Fetch default storewide visible FAQ entries (cached per request).
     */
    public function resolveStoreFaqs(int $limit = 10): \Illuminate\Support\Collection
    {
        return \App\Models\FaqEntry::whereNull('product_id')
            ->whereNull('category_id')
            ->where('is_visible', true)
            ->orderBy('position')
            ->orderBy('id')
            ->take($limit)
            ->get();
    }

    /**
     * Resolve Bottom SEO content block for a category page.
     *
     * @return array{eyebrow: string, heading: string, body: string, is_html?: bool, highlights?: array<int, string>}|null
     */
    public function resolveBottomContentForCategory(Category $category, ?\App\Models\CategoryContent $categoryContent = null): ?array
    {
        $categoryContent ??= \App\Models\CategoryContent::where('category_id', $category->id)->first();
        $mode = strtoupper((string) ($categoryContent?->bottom_mode ?? 'INHERIT'));

        if (in_array($mode, ['HIDE', 'NONE'], true)) {
            return null;
        }

        $highlights = [
            '100% Breathable Pure Cotton',
            'Artisan Handcrafted Prints',
            'Free Delivery Above ₹999',
            'Cash on Delivery Available',
        ];

        if (!empty($categoryContent?->bottom_body)) {
            $heading = trim((string) ($categoryContent->bottom_heading ?? ''));
            return [
                'eyebrow' => 'Collection Guide & Craftsmanship',
                'heading' => $heading !== '' ? $heading : "{$category->name} — Fabric, Fit & Styling Guide",
                'body' => (string) $categoryContent->bottom_body,
                'is_html' => true,
                'highlights' => $highlights,
            ];
        }

        $desc = trim((string) ($category->description ?? ''));
        $fallbackBody = $desc !== ''
            ? $desc
            : "Discover handcrafted {$category->name} curated by Dhansree Trends in Jaipur. Each silhouette is tailored from breathable natural fabrics with intricate prints, flattering fits, and effortless all-day comfort for workdays, casual outings, and festive celebrations.";

        return [
            'eyebrow' => 'Collection Guide & Craftsmanship',
            'heading' => "Shop {$category->name} Online at Dhansree Trends",
            'body' => $fallbackBody,
            'is_html' => false,
            'highlights' => $highlights,
        ];
    }

    /**
     * Resolve FAQs for Category listing page (category-specific FAQs falling back to store FAQs).
     */
    public function resolveFaqsForCategory(Category $category, ?\App\Models\CategoryContent $categoryContent = null): \Illuminate\Support\Collection
    {
        $categoryContent ??= \App\Models\CategoryContent::where('category_id', $category->id)->first();
        $mode = strtoupper((string) ($categoryContent?->faq_mode ?? 'INHERIT'));

        if (in_array($mode, ['HIDE', 'NONE'], true)) {
            return collect();
        }

        $catFaqs = \App\Models\FaqEntry::where('category_id', $category->id)
            ->where('is_visible', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        if ($catFaqs->isNotEmpty()) {
            return $catFaqs->concat($this->resolveStoreFaqs(4))
                ->unique('question')
                ->values();
        }

        return $this->resolveStoreFaqs(8);
    }

    /**
     * Resolve sibling categories and trending products from other categories for bottom cross-merchandising.
     *
     * @return array{categories: \Illuminate\Support\Collection, productCards: \Illuminate\Support\Collection, meta?: ?array}
     */
    public function resolveExploreOtherCategories(?Category $excludeCategory = null, int $productLimit = 4): array
    {
        if ($this->isBedsheetCategory($excludeCategory)) {
            return $this->resolveExploreBedsheetCategories($excludeCategory, $productLimit);
        }

        if ($this->isJewelleryCategory($excludeCategory)) {
            return $this->resolveExploreJewelleryCategories($excludeCategory, $productLimit);
        }

        $store = StoreSettings::current();
        $excludeIds = $excludeCategory
            ? ($excludeCategory->slug === 'women-fashion' ? [$excludeCategory->id] : $this->getAllCategoryIds($excludeCategory))
            : [];

        // Prioritize women's fashion leaf categories first, then parent women-fashion or jaipuri-bedsheets (and jewellery when live)
        $extraHubs = ['women-fashion', 'jaipuri-bedsheets'];
        if ($store->isJewelleryEnabled()) {
            $extraHubs[] = 'jewellery';
        }
        $candidateSlugs = array_values(array_unique(array_merge(
            array_values(array_diff(self::WOMEN_FASHION_SLUGS, ['women-fashion'])),
            $extraHubs
        )));

        $categories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->whereIn('slug', $candidateSlugs)
            ->when(!empty($excludeIds), fn(Builder $q) => $q->whereNotIn('id', $excludeIds))
            ->get()
            ->sortBy(function (Category $c) use ($candidateSlugs) {
                $idx = array_search($c->slug, $candidateSlugs, true);
                return $idx === false ? 999 : $idx;
            })
            ->values();

        $cardsData = collect();
        $womenCatIdsForProducts = [];

        foreach ($categories as $cat) {
            $catIds = $this->getAllCategoryIds($cat);
            $activeProductsQuery = Product::where('status', ProductStatus::ACTIVE)
                ->whereIn('category_id', $catIds);

            $productCount = (clone $activeProductsQuery)->count();
            if ($productCount === 0) {
                continue;
            }

            if (in_array($cat->slug, self::WOMEN_FASHION_SLUGS, true) && $cat->slug !== 'women-fashion') {
                $womenCatIdsForProducts[] = $cat->id;
            }

            $coverImage = $cat->image_url;
            if (empty($coverImage)) {
                $sampleProd = (clone $activeProductsQuery)->with('primaryImage')->first();
                $coverImage = $sampleProd?->primary_image_url;
            }

            $minPaise = ProductVariant::whereNull('archived_at')
                ->where('price_paise', '>', 0)
                ->whereHas('product', fn(Builder $pq) => $pq->where('status', ProductStatus::ACTIVE)->whereIn('category_id', $catIds))
                ->min('price_paise');

            $startingPriceFormatted = null;
            if ($minPaise) {
                $calc = $store->calculateDiscountedPrice($minPaise / 100);
                $startingPriceFormatted = $calc['formatted_price'] ?? null;
            }

            $cardsData->push([
                'category' => $cat,
                'name' => $cat->name,
                'url' => url('/' . $cat->slug),
                'image_url' => $coverImage,
                'product_count' => $productCount,
                'starting_price' => $startingPriceFormatted,
            ]);
        }

        // Keep top 4 sibling categories cleanly
        $categoryCards = $cardsData->take(4)->values();

        // Pick top-ranked active products from sibling Women's Fashion categories (round-robin across categories)
        $exploreProductCards = collect();
        if (!empty($womenCatIdsForProducts)) {
            $perCatLists = [];
            foreach ($womenCatIdsForProducts as $siblingCatId) {
                $catTop = $this->applyRankingOrder(
                    Product::with([
                        'category',
                        'primaryImage',
                        'images.productImageOptionValues',
                        'images.productImageVariants',
                        'options.values',
                        'variants.optionValues',
                        'variants.inventoryLevels',
                        'videos',
                    ])
                    ->where('status', ProductStatus::ACTIVE)
                    ->where('category_id', $siblingCatId),
                    true
                )->take(2)->get()->values();

                if ($catTop->isNotEmpty()) {
                    $perCatLists[] = $catTop;
                }
            }

            $interleaved = collect();
            for ($round = 0; $round < 2; $round++) {
                foreach ($perCatLists as $list) {
                    if ($list->has($round)) {
                        $interleaved->push($list->get($round));
                    }
                }
            }

            $expanded = $this->expandProductsForListing($interleaved->unique('id'));
            $exploreProductCards = $expanded->unique('id')->take($productLimit)->values();
        }

        return [
            'categories' => $categoryCards,
            'productCards' => $exploreProductCards,
            'meta' => null,
        ];
    }

    /**
     * Resolve bedsheet-only sibling collections and popular bedsheet products for bottom cross-merchandising
     * on Jaipuri Bedsheets and bedsheet subcategory pages (never shows women's ethnic wear).
     *
     * @return array{categories: \Illuminate\Support\Collection, productCards: \Illuminate\Support\Collection, meta: array<string, mixed>}
     */
    public function resolveExploreBedsheetCategories(?Category $currentCategory = null, int $productLimit = 4): array
    {
        $store = StoreSettings::current();
        $rootCategory = Category::whereNull('archived_at')
            ->whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])
            ->orderByRaw("CASE WHEN slug = 'jaipuri-bedsheets' THEN 0 ELSE 1 END")
            ->first();

        $allBedsheetCatIds = Category::whereNull('archived_at')
            ->where(function (Builder $q) use ($rootCategory) {
                $q->whereIn('slug', self::BEDSHEET_SLUGS)
                  ->orWhere('slug', 'like', '%bedsheet%');
                if ($rootCategory) {
                    $q->orWhere('parent_id', $rootCategory->id);
                }
            })
            ->pluck('id')
            ->all();

        $allBedsheetProducts = $this->applyRankingOrder(
            Product::with([
                'category',
                'primaryImage',
                'images.productImageOptionValues',
                'images.productImageVariants',
                'options.values',
                'variants.optionValues',
                'variants.inventoryLevels',
                'videos',
            ])
            ->where('status', ProductStatus::ACTIVE)
            ->where(function (Builder $q) use ($allBedsheetCatIds) {
                if (!empty($allBedsheetCatIds)) {
                    $q->whereIn('category_id', $allBedsheetCatIds);
                }
                $q->orWhere('slug', 'like', '%bedsheet%');
            })
            ->whereDoesntHave('category', function (Builder $q) {
                $q->whereIn('slug', array_merge(self::SMART_LIVING_SLUGS, self::WOMEN_FASHION_SLUGS))
                  ->where('slug', 'not like', '%bedsheet%');
            }),
            true
        )->get()->values();

        $isSubcat = $currentCategory !== null
            && $rootCategory !== null
            && $currentCategory->id !== $rootCategory->id
            && !in_array($currentCategory->slug, ['jaipuri-bedsheets', 'bedsheets', 'jaipuri-cotton-bedsheets'], true);

        $candidateCategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->where(function (Builder $q) use ($rootCategory) {
                if ($rootCategory) {
                    $q->where('parent_id', $rootCategory->id);
                }
                $q->orWhereIn('slug', array_values(array_diff(self::BEDSHEET_SLUGS, ['home-textiles'])))
                  ->orWhere('slug', 'like', '%bedsheet%');
            })
            ->when($currentCategory, fn(Builder $q) => $q->where('id', '!=', $currentCategory->id))
            ->when(!$isSubcat && $rootCategory, fn(Builder $q) => $q->where('id', '!=', $rootCategory->id))
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        // Compute direct + keyword matches for each bedsheet collection card
        $cardsData = collect();
        $usedImages = [];
        $globalMinPaise = $allBedsheetProducts
            ->flatMap(fn(Product $p) => $p->variants->whereNull('archived_at')->where('price_paise', '>', 0))
            ->min('price_paise');

        foreach ($candidateCategories as $cat) {
            $isRootCat = $rootCategory && $cat->id === $rootCategory->id;
            $catIds = $this->getAllCategoryIds($cat);
            $keywords = $this->resolveBedsheetSubcategoryKeywords($cat);

            $matchedProducts = $isRootCat
                ? $allBedsheetProducts
                : $allBedsheetProducts->filter(function (Product $p) use ($catIds, $keywords) {
                    if (in_array((int) $p->category_id, $catIds, true)) {
                        return true;
                    }
                    $haystack = strtolower($p->name . ' ' . $p->slug . ' ' . ($p->short_description ?? ''));
                    foreach ($keywords as $kw) {
                        if ($kw !== '' && str_contains($haystack, $kw)) {
                            return true;
                        }
                    }
                    return false;
                })->values();

            $coverImage = $cat->image_url;
            if (empty($coverImage)) {
                $candidateProd = $matchedProducts->first(fn(Product $p) => $p->primary_image_url && !in_array($p->primary_image_url, $usedImages, true))
                    ?? $matchedProducts->first(fn(Product $p) => (bool) $p->primary_image_url)
                    ?? $allBedsheetProducts->first(fn(Product $p) => $p->primary_image_url && !in_array($p->primary_image_url, $usedImages, true))
                    ?? $allBedsheetProducts->first();
                $coverImage = $candidateProd?->primary_image_url ?: asset('media/bedsheets/banner.webp');
            }
            if ($coverImage) {
                $usedImages[] = $coverImage;
            }

            $minPaise = $matchedProducts
                ->flatMap(fn(Product $p) => $p->variants->whereNull('archived_at')->where('price_paise', '>', 0))
                ->min('price_paise') ?: $globalMinPaise;

            $startingPriceFormatted = null;
            if ($minPaise) {
                $calc = $store->calculateDiscountedPrice($minPaise / 100);
                $startingPriceFormatted = $calc['formatted_price'] ?? null;
            }

            $cardsData->push([
                'category' => $cat,
                'name' => $cat->name,
                'url' => url('/' . $cat->slug),
                'image_url' => $coverImage,
                'product_count' => $matchedProducts->count(),
                'starting_price' => $startingPriceFormatted,
                '_is_root' => $isRootCat,
            ]);
        }

        // Prefer bedsheet collections that have matching products first (with root last on subcats if child collections match)
        $categoryCards = $cardsData
            ->sortBy(function (array $card, int $idx) {
                $hasProductsPenalty = ($card['product_count'] > 0) ? 0 : 1000;
                $rootPenalty = !empty($card['_is_root']) ? 50 : 0;
                return $hasProductsPenalty + $rootPenalty + $idx;
            })
            ->take(4)
            ->map(function (array $card) {
                unset($card['_is_root']);
                return $card;
            })
            ->values();

        // Pick distinct bedsheet products (when viewing a subcategory, prioritize other bedsheet styles first)
        $productsForCards = $allBedsheetProducts;
        if ($isSubcat && $currentCategory) {
            $curIds = $this->getAllCategoryIds($currentCategory);
            $otherBedsheets = $allBedsheetProducts->reject(fn(Product $p) => in_array((int) $p->category_id, $curIds, true));
            $sameBedsheets = $allBedsheetProducts->filter(fn(Product $p) => in_array((int) $p->category_id, $curIds, true));
            $productsForCards = $otherBedsheets->concat($sameBedsheets)->values();
        }

        $expanded = $this->expandProductsForListing($productsForCards->take(12));
        $exploreProductCards = $expanded->unique('id')->take($productLimit)->values();

        return [
            'categories' => $categoryCards,
            'productCards' => $exploreProductCards,
            'meta' => [
                'is_bedsheet' => true,
                'eyebrow' => 'Keep Exploring Bedsheets',
                'heading' => $isSubcat ? 'Explore Other Bedsheet Collections' : 'Shop Jaipuri Bedsheets by Style & Size',
                'subtitle' => 'Discover 100% pure combed cotton double bedsheets crafted in Sanganeri, Bagru, Phoolkali, King & Super Jumbo sizes.',
                'cta_label' => 'View All Bedsheets',
                'cta_url' => url('/jaipuri-bedsheets'),
                'products_eyebrow' => 'More Bedsheet Designs',
                'products_heading' => 'Popular Jaipuri Cotton Bedsheets',
            ],
        ];
    }

    /**
     * Resolve imitation jewellery sibling collections and trending jewellery cards.
     *
     * @return array{categories: \Illuminate\Support\Collection, productCards: \Illuminate\Support\Collection, subcategories: \Illuminate\Support\Collection, meta: array<string, mixed>}
     */
    public function resolveExploreJewelleryCategories(?Category $currentCategory = null, int $productLimit = 4): array
    {
        $rootCategory = Category::whereNull('archived_at')
            ->whereIn('slug', ['jewellery', 'artificial-jewellery'])
            ->first();

        $subcategories = Category::whereNull('archived_at')
            ->where('is_visible', true)
            ->where(function (Builder $q) use ($rootCategory) {
                if ($rootCategory) {
                    $q->where('parent_id', $rootCategory->id);
                }
                $q->orWhereIn('slug', array_values(array_diff(self::JEWELLERY_SLUGS, ['jewellery', 'jewelry', 'artificial-jewellery', 'imitation-jewellery'])));
            })
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->unique('slug')
            ->values();

        $allJewelleryCatIds = $subcategories->pluck('id')->all();
        if ($rootCategory) {
            $allJewelleryCatIds[] = $rootCategory->id;
        }

        $allProducts = $this->applyRankingOrder(
            Product::with([
                'category',
                'primaryImage',
                'images.productImageOptionValues',
                'images.productImageVariants',
                'options.values',
                'variants.optionValues',
                'variants.inventoryLevels',
                'videos',
            ])
                ->where('status', ProductStatus::ACTIVE)
                ->whereIn('category_id', $allJewelleryCatIds),
            true
        )->get()->values();

        $cardsData = $subcategories
            ->when($currentCategory, fn(Collection $col) => $col->reject(fn(Category $c) => $c->id === $currentCategory->id))
            ->map(function (Category $cat) use ($allProducts) {
                $catProducts = $allProducts->where('category_id', $cat->id)->values();
                $cover = $cat->image_url ?: $catProducts->first()?->primary_image_url;
                $minPaise = $catProducts->flatMap(fn(Product $p) => $p->variants->whereNull('archived_at')->where('price_paise', '>', 0))->min('price_paise');

                return [
                    'name' => $cat->name,
                    'slug' => $cat->slug,
                    'url' => url('/jewellery/' . $cat->slug),
                    'image_url' => $cover,
                    'product_count' => $catProducts->count(),
                    'starting_price' => $minPaise ? ('₹' . number_format((int) round($minPaise / 100))) : null,
                ];
            })
            ->values();

        $expanded = $this->expandProductsForListing($allProducts->take(12));

        return [
            'categories' => $cardsData->take(6)->values(),
            'subcategories' => $subcategories,
            'productCards' => $expanded->unique('id')->take($productLimit)->values(),
            'meta' => [
                'is_jewellery' => true,
                'eyebrow' => 'Dhansree Zaveri Atelier',
                'heading' => 'Explore Imitation Jewellery Collections',
                'subtitle' => 'Skin-friendly handcrafted Kundan, American Diamond, Bridal Chokers, Earrings, Mangalsutras, Bangles & Chains.',
                'cta_label' => 'View All Jewellery',
                'cta_url' => url('/jewellery'),
                'products_eyebrow' => 'Curated Sparkling Finery',
                'products_heading' => 'Trending Artificial Jewellery',
            ],
        ];
    }

    /**
     * Keywords matching live bedsheet product names/slugs for subcategory cross-navigation.
     *
     * @return string[]
     */
    private function resolveBedsheetSubcategoryKeywords(Category $category): array
    {
        $slug = strtolower((string) $category->slug);
        $aliasMap = [
            'king-size-bedsheets' => ['king', '100x108', '100×108'],
            'super-jumbo-bedsheets' => ['jumbo', '120x120', '120×120'],
            'phoolkali-bedsheets' => ['phoolkali', 'phookali'],
            'sanganeri-bedsheets' => ['sanganeri'],
            'bagru-bedsheets' => ['bagru'],
            'mughal-bedsheets' => ['mughal'],
        ];
        if (isset($aliasMap[$slug])) {
            return $aliasMap[$slug];
        }

        $trimmed = str_replace(['-bedsheets', 'bedsheets', '-bedsheet', 'bedsheet'], '', $slug);
        return array_values(array_filter(explode('-', $trimmed), fn(string $w) => strlen($w) > 3));
    }

    /**
     * Resolve FAQs for Product Detail page.
     */
    public function resolveFaqsForProduct(Product $product): \Illuminate\Support\Collection
    {
        $productContent = $product->relationLoaded('productContent')
            ? $product->productContent
            : \App\Models\ProductContent::where('product_id', $product->id)->first();

        $mode = $productContent?->faq_mode ?? 'INHERIT';

        if (in_array($mode, ['NONE', 'HIDE'], true)) {
            return collect();
        }

        if ($mode === 'CUSTOM') {
            $customFaqs = \App\Models\FaqEntry::where('product_id', $product->id)
                ->where('is_visible', true)
                ->orderBy('position')
                ->get();

            if ($customFaqs->isNotEmpty()) {
                return $customFaqs;
            }
            // Fallback to default FAQs if custom was chosen but none added yet
        }

        return $this->resolveStoreFaqs(15);
    }

    /**
     * Apply ranking order safely with fallback and auto-migration check.
     */
    public function applyRankingOrder(Builder $query, bool $includePublishedAt = true): Builder
    {
        static $hasRanking = null;
        if ($hasRanking === null) {
            try {
                $hasRanking = \Illuminate\Support\Facades\Schema::hasColumn('products', 'ranking');
                if (!$hasRanking) {
                    \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                    $hasRanking = \Illuminate\Support\Facades\Schema::hasColumn('products', 'ranking');
                }
            } catch (\Throwable $e) {
                $hasRanking = false;
            }
        }

        if ($hasRanking) {
            return $includePublishedAt
                ? $query->orderByRaw('CASE WHEN ranking IS NULL OR ranking = 0 THEN 1 ELSE 0 END, ranking ASC, published_at DESC, id DESC')
                : $query->orderByRaw('CASE WHEN ranking IS NULL OR ranking = 0 THEN 1 ELSE 0 END, ranking ASC, id DESC');
        }

        return $includePublishedAt
            ? $query->orderByDesc('published_at')->orderByDesc('id')
            : $query->orderByDesc('id');
    }
}
