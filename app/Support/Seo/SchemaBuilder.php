<?php

declare(strict_types=1);

namespace App\Support\Seo;

use App\Models\Product;
use App\Models\StoreSettings;
use App\Support\Catalog\ProductListingCard;
use Illuminate\Support\Str;

class SchemaBuilder
{
    /**
     * Normalize any asset/media URL or path into an absolute URL.
     */
    public static function absoluteUrl(?string $pathOrUrl): ?string
    {
        $val = trim((string) $pathOrUrl);
        if ($val === '') {
            return null;
        }

        if (str_starts_with($val, 'http://') || str_starts_with($val, 'https://')) {
            return $val;
        }

        if (str_starts_with($val, '//')) {
            return 'https:' . $val;
        }

        return url('/' . ltrim($val, '/'));
    }

    /**
     * Resolve default storefront fallback OG image URL.
     */
    public static function defaultOgImage(?StoreSettings $store = null): string
    {
        $store ??= StoreSettings::current();

        $heroBannerPath = public_path('media/banners/women_festive_hero_desktop.webp');
        if (!empty($store->home_hero_image_url)) {
            return self::absoluteUrl($store->home_hero_image_url) ?? asset('brand/logo-header.png');
        }

        if (file_exists($heroBannerPath)) {
            return asset('media/banners/women_festive_hero_desktop.webp');
        }

        return asset('brand/logo-header.png');
    }

    /**
     * Global Organization schema.
     */
    public static function organization(?StoreSettings $store = null, ?string $imageUrl = null): array
    {
        $store ??= StoreSettings::current();

        $sameAs = array_values(array_filter([
            $store->instagram_url ?: null,
            $store->facebook_url ?: null,
            $store->youtube_url ?: null,
            $store->pinterest_url ?: null,
            $store->x_url ?: null,
        ]));

        $logoUrl = asset('brand/logo-header.png');
        $resolvedImage = self::absoluteUrl($imageUrl) ?: $logoUrl;

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => url('/#organization'),
            'name' => 'Dhansree Trends',
            'alternateName' => $store->store_name ?: 'Dhansree',
            'legalName' => $store->legal_name ?: 'Dhanshree Trends',
            'url' => url('/'),
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $logoUrl,
            ],
            'image' => $resolvedImage,
            'email' => $store->support_email ?: 'info@dhansree.com',
            'telephone' => $store->support_phone ?: '+919887776777',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => trim(($store->address_line1 ?? 'C-197 Murlipura Scheme Jaipur') . ' ' . ($store->address_line2 ?? '')),
                'addressLocality' => $store->city ?: 'Jaipur',
                'addressRegion' => 'Rajasthan',
                'postalCode' => $store->postal_code ?: '302039',
                'addressCountry' => $store->country ?: 'IN',
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'telephone' => $store->support_phone ?: '+919887776777',
                'contactType' => 'customer service',
                'email' => $store->support_email ?: 'info@dhansree.com',
                'areaServed' => 'IN',
                'availableLanguage' => ['English', 'Hindi'],
            ],
        ];

        if (!empty($sameAs)) {
            $data['sameAs'] = $sameAs;
        }

        return $data;
    }

    /**
     * Global WebSite schema with SiteLinks SearchAction.
     */
    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => url('/#website'),
            'name' => 'Dhansree Trends',
            'alternateName' => 'Dhansree',
            'url' => url('/'),
            'publisher' => [
                '@id' => url('/#organization'),
            ],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => url('/search') . '?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * BreadcrumbList schema.
     *
     * @param array<int, array{name: string, url?: string|null}> $items
     */
    public static function breadcrumbs(array $items): array
    {
        $listItems = [];
        foreach (array_values($items) as $idx => $item) {
            $entry = [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'name' => (string) $item['name'],
            ];
            if (!empty($item['url'])) {
                $entry['item'] = self::absoluteUrl((string) $item['url']);
            }
            $listItems[] = $entry;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $listItems,
        ];
    }

    /**
     * Generic WebPage / AboutPage / ContactPage / FAQPage wrapper schema.
     */
    public static function webPage(
        string $pageType,
        string $name,
        string $pageUrl,
        ?string $description = null,
        ?string $imageUrl = null
    ): array {
        $resolvedImg = self::absoluteUrl($imageUrl) ?: self::defaultOgImage();

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $pageType,
            '@id' => $pageUrl . '#webpage',
            'url' => $pageUrl,
            'name' => $name,
            'isPartOf' => [
                '@id' => url('/#website'),
            ],
            'about' => [
                '@id' => url('/#organization'),
            ],
            'primaryImageOfPage' => [
                '@type' => 'ImageObject',
                'url' => $resolvedImg,
            ],
            'image' => $resolvedImg,
        ];

        if (!empty($description)) {
            $schema['description'] = Str::limit(trim(strip_tags($description)), 300);
        }

        return $schema;
    }

    /**
     * CollectionPage / SearchResultsPage schema with ItemList of Products.
     */
    public static function productListPage(
        string $pageType,
        string $name,
        string $pageUrl,
        ?string $description,
        iterable $items,
        ?StoreSettings $store = null,
        ?string $imageUrl = null,
        int $maxItems = 24
    ): array {
        $store ??= StoreSettings::current();
        $listElements = [];
        $firstItemImage = null;
        $position = 1;

        foreach ($items as $entry) {
            if ($position > $maxItems) {
                break;
            }

            $productData = self::extractListingItem($entry, $store);
            if (!$productData) {
                continue;
            }

            if ($firstItemImage === null && !empty($productData['image'])) {
                $firstItemImage = $productData['image'];
            }

            $productSchema = [
                '@type' => 'Product',
                'name' => $productData['name'],
                'url' => $productData['url'],
            ];

            if (!empty($productData['image'])) {
                $productSchema['image'] = $productData['image'];
            }

            if (!empty($productData['brand'])) {
                $productSchema['brand'] = [
                    '@type' => 'Brand',
                    'name' => $productData['brand'],
                ];
            }

            if ($productData['price'] > 0) {
                $productSchema['offers'] = [
                    '@type' => 'Offer',
                    'url' => $productData['url'],
                    'priceCurrency' => 'INR',
                    'price' => number_format($productData['price'], 2, '.', ''),
                    'availability' => $productData['inStock']
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                    'itemCondition' => 'https://schema.org/NewCondition',
                ];
            }

            $listElements[] = [
                '@type' => 'ListItem',
                'position' => $position,
                'url' => $productData['url'],
                'name' => $productData['name'],
                'item' => $productSchema,
            ];

            $position++;
        }

        $resolvedImg = self::absoluteUrl($imageUrl) ?: $firstItemImage ?: self::defaultOgImage($store);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $pageType,
            '@id' => $pageUrl . '#webpage',
            'url' => $pageUrl,
            'name' => $name,
            'isPartOf' => [
                '@id' => url('/#website'),
            ],
            'primaryImageOfPage' => [
                '@type' => 'ImageObject',
                'url' => $resolvedImg,
            ],
            'image' => $resolvedImg,
        ];

        if (!empty($description)) {
            $schema['description'] = Str::limit(trim(strip_tags($description)), 300);
        }

        if (!empty($listElements)) {
            $schema['mainEntity'] = [
                '@type' => 'ItemList',
                'numberOfItems' => count($listElements),
                'itemListElement' => $listElements,
            ];
        }

        return $schema;
    }

    /**
     * Standalone ItemList schema (e.g., for Homepage featured products).
     */
    public static function itemList(string $name, iterable $items, ?StoreSettings $store = null, int $maxItems = 16): ?array
    {
        $store ??= StoreSettings::current();
        $listElements = [];
        $position = 1;

        foreach ($items as $entry) {
            if ($position > $maxItems) {
                break;
            }
            $productData = self::extractListingItem($entry, $store);
            if (!$productData) {
                continue;
            }

            $productNode = [
                '@type' => 'Product',
                'name' => $productData['name'],
                'url' => $productData['url'],
            ];
            if (!empty($productData['image'])) {
                $productNode['image'] = $productData['image'];
            }
            if ($productData['price'] > 0) {
                $productNode['offers'] = [
                    '@type' => 'Offer',
                    'url' => $productData['url'],
                    'priceCurrency' => 'INR',
                    'price' => number_format($productData['price'], 2, '.', ''),
                    'availability' => $productData['inStock']
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                ];
            }

            $listElements[] = [
                '@type' => 'ListItem',
                'position' => $position,
                'url' => $productData['url'],
                'name' => $productData['name'],
                'item' => $productNode,
            ];
            $position++;
        }

        if (empty($listElements)) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => $name,
            'numberOfItems' => count($listElements),
            'itemListElement' => $listElements,
        ];
    }

    /**
     * FAQPage schema from models or [question, answer] arrays.
     */
    public static function faqPage(iterable $faqs): ?array
    {
        $entities = [];
        foreach ($faqs as $faq) {
            $q = is_array($faq) ? ($faq['question'] ?? '') : ($faq->question ?? '');
            $a = is_array($faq) ? ($faq['answer'] ?? '') : ($faq->answer ?? '');
            $q = trim(strip_tags((string) $q));
            $a = trim(strip_tags((string) $a));
            if ($q === '' || $a === '') {
                continue;
            }

            $entities[] = [
                '@type' => 'Question',
                'name' => $q,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $a,
                ],
            ];
        }

        if (empty($entities)) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $entities,
        ];
    }

    /**
     * Product detail JSON-LD schema.
     *
     * @param array<int, array<string, mixed>> $variantsMatrix
     */
    public static function productDetail(
        Product $product,
        ?StoreSettings $store = null,
        array $variantsMatrix = [],
        ?string $primaryImageUrl = null,
        ?array $reviewSummary = null,
        ?array $initialReviews = null
    ): array {
        $store ??= StoreSettings::current();

        $allImages = collect($product->images ?? [])
            ->pluck('url')
            ->map(fn($u) => self::absoluteUrl($u))
            ->filter()
            ->values();

        $resolvedPrimary = self::absoluteUrl($primaryImageUrl);
        if ($resolvedPrimary) {
            $allImages = collect([$resolvedPrimary])->merge($allImages)->unique()->values();
        }
        if ($allImages->isEmpty()) {
            $fallback = self::absoluteUrl($product->primary_image_url) ?: self::defaultOgImage($store);
            $allImages = collect([$fallback]);
        }

        // Compute selling prices (post-discount) across variants
        $prices = collect($variantsMatrix)
            ->map(fn($v) => (float) preg_replace('/[^\d.]/', '', (string) ($v['price'] ?? '')))
            ->filter(fn($p) => $p > 0)
            ->values();

        if ($prices->isEmpty()) {
            $basePrice = (float) ($product->min_price_rupees ?? 0);
            $calc = $store->calculateDiscountedPrice($basePrice, $product->mrp_rupees);
            $fallbackPrice = (float) ($calc['discounted_price'] ?? $basePrice);
            if ($fallbackPrice > 0) {
                $prices = collect([$fallbackPrice]);
            }
        }

        $lowPrice = $prices->min() ?? 0.0;
        $highPrice = $prices->max() ?? $lowPrice;

        $hasInStock = empty($variantsMatrix)
            ? true
            : collect($variantsMatrix)->contains(fn($v) => !empty($v['inStock']));
        $availability = $hasInStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';

        $canonicalUrl = url('/product/' . $product->slug);

        $offer = [
            '@type' => ($highPrice > $lowPrice && $lowPrice > 0) ? 'AggregateOffer' : 'Offer',
            'url' => url()->current(),
            'priceCurrency' => 'INR',
            'availability' => $availability,
            'itemCondition' => 'https://schema.org/NewCondition',
            'seller' => [
                '@type' => 'Organization',
                '@id' => url('/#organization'),
                'name' => 'Dhansree Trends',
            ],
        ];

        if ($offer['@type'] === 'AggregateOffer') {
            $offer['lowPrice'] = number_format((float) $lowPrice, 2, '.', '');
            $offer['highPrice'] = number_format((float) $highPrice, 2, '.', '');
            $offer['offerCount'] = count($variantsMatrix) ?: 1;
        } else {
            $offer['price'] = number_format((float) $lowPrice, 2, '.', '');
            $offer['priceValidUntil'] = now()->addMonths(6)->toDateString();
        }

        $desc = trim(strip_tags((string) ($product->short_description ?: $product->description ?: $product->name)));

        $schema = [
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            '@id' => $canonicalUrl . '#product',
            'name' => $product->name,
            'url' => $canonicalUrl,
            'image' => $allImages->all(),
            'description' => Str::limit($desc, 500),
            'sku' => $product->variants->first()?->sku ?? $product->slug,
            'mpn' => $product->variants->first()?->sku ?? $product->slug,
            'brand' => [
                '@type' => 'Brand',
                'name' => $product->brand ?: 'Dhansree Trends',
            ],
            'offers' => $offer,
        ];

        if ($product->category?->name) {
            $schema['category'] = $product->category->name;
        }

        if (!empty($reviewSummary) && (int) ($reviewSummary['count'] ?? 0) > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $reviewSummary['average'],
                'reviewCount' => $reviewSummary['count'],
                'bestRating' => 5,
                'worstRating' => 1,
            ];
            if (!empty($initialReviews)) {
                $schema['review'] = collect($initialReviews)->take(5)->map(fn($r) => [
                    '@type' => 'Review',
                    'reviewRating' => [
                        '@type' => 'Rating',
                        'ratingValue' => $r['rating'],
                        'bestRating' => 5,
                        'worstRating' => 1,
                    ],
                    'author' => [
                        '@type' => 'Person',
                        'name' => $r['author_name'],
                    ],
                    'reviewBody' => $r['body'],
                    'datePublished' => $r['published_at'],
                ])->values()->all();
            }
        }

        return $schema;
    }

    /**
     * Extract normalized product info from Product, ProductListingCard, or array (Catalogue).
     *
     * @return array{name: string, url: string, image: ?string, brand: ?string, price: float, inStock: bool}|null
     */
    protected static function extractListingItem(mixed $entry, StoreSettings $store): ?array
    {
        if ($entry instanceof ProductListingCard) {
            $price = (float) preg_replace('/[^\d.]/', '', (string) $entry->formattedPrice);
            return [
                'name' => $entry->name,
                'url' => self::absoluteUrl($entry->url) ?? url('/product/' . $entry->slug),
                'image' => self::absoluteUrl($entry->primaryImageUrl),
                'brand' => $entry->brand ?: 'Dhansree Trends',
                'price' => $price,
                'inStock' => (bool) $entry->inStock,
            ];
        }

        if ($entry instanceof Product) {
            $base = (float) ($entry->min_price_rupees ?? 0);
            $calc = $store->calculateDiscountedPrice($base, $entry->mrp_rupees);
            $price = (float) ($calc['discounted_price'] ?? $base);
            return [
                'name' => $entry->name,
                'url' => url('/product/' . $entry->slug),
                'image' => self::absoluteUrl($entry->primary_image_url),
                'brand' => $entry->brand ?: 'Dhansree Trends',
                'price' => $price,
                'inStock' => true,
            ];
        }

        if (is_array($entry) && !empty($entry['name']) && (!empty($entry['url']) || !empty($entry['slug']))) {
            $price = (float) ($entry['price'] ?? $entry['price_rupees'] ?? preg_replace('/[^\d.]/', '', (string) ($entry['formatted_price'] ?? '0')));
            return [
                'name' => (string) $entry['name'],
                'url' => self::absoluteUrl((string) ($entry['url'] ?? ('/product/' . $entry['slug']))),
                'image' => self::absoluteUrl($entry['image'] ?? $entry['primary_image_url'] ?? null),
                'brand' => (string) ($entry['brand'] ?? 'Dhansree Trends'),
                'price' => $price,
                'inStock' => (bool) ($entry['in_stock'] ?? true),
            ];
        }

        return null;
    }
}
