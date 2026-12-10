@extends('layouts.store')

@section('has_page_quick_links', '1')
@section('has_custom_faq_schema', '1')
@section('skip_bottom_faq', '1')
@section('skip_bottom_narrative', '1')

@section('title', $seoTitle ?? 'Authentic Jaipuri Pure Cotton Bedsheets | Dhansree Trends')
@section('meta_description', $seoDescription ?? 'Shop 100% pure cotton handcrafted Jaipuri bedsheets online. Discover traditional Sanganeri & Bagru handblock prints, 210 TC softness, super jumbo, king & queen sizes with matching pillow covers. Free shipping & COD.')

@push('head')
@php
    $bedsheetStoreSettings = $store ?? \App\Models\StoreSettings::current();
    $bedsheetListSchema = \App\Support\Seo\SchemaBuilder::productListPage(
        'CollectionPage',
        $seoTitle ?? 'Authentic Jaipuri Pure Cotton Bedsheets | Dhansree Trends',
        url()->current(),
        $seoDescription ?? null,
        $productCards ?? $products ?? [],
        $bedsheetStoreSettings,
        $seoImage ?? null
    );
    $bedsheetBreadcrumbs = [['name' => 'Home', 'url' => url('/')]];
    if (!empty($isSubcat) && !empty($category)) {
        $bedsheetBreadcrumbs[] = ['name' => 'Jaipuri Bedsheets', 'url' => url('/jaipuri-bedsheets')];
        $bedsheetBreadcrumbs[] = ['name' => $category->name, 'url' => url()->current()];
    } else {
        $bedsheetBreadcrumbs[] = ['name' => 'Jaipuri Bedsheets', 'url' => url('/jaipuri-bedsheets')];
    }
    $bedsheetBreadcrumbsSchema = \App\Support\Seo\SchemaBuilder::breadcrumbs($bedsheetBreadcrumbs);
    $bedsheetFaqSchema = \App\Support\Seo\SchemaBuilder::faqPage([
        [
            'question' => 'What is included in the package?',
            'answer' => 'Each package contains 1 double bedsheet (Super Jumbo: 120" × 120", King Size: 100" × 108" or Queen Size: 90" × 100") and 2 matching pillow covers (18" × 27") with envelope flap closures.',
        ],
        [
            'question' => 'Does the color bleed or fade after washing?',
            'answer' => 'No. Our bedsheets undergo a specialized pre-washing and color-fixing process using skin-friendly azo-free dyes. For the very first wash, wash separately in cold water with a pinch of salt to naturally preserve the artisanal colors.',
        ],
        [
            'question' => 'Is Cash on Delivery (COD) available for bedsheets?',
            'answer' => 'Yes! We offer Cash on Delivery across 19,000+ pin codes in India via our official logistics partners Delhivery and Shiprocket. You pay only upon delivery.',
        ],
        [
            'question' => 'How long does delivery take?',
            'answer' => 'Orders are dispatched directly from our Jaipur workshop within 24 hours. Standard delivery takes 3–5 business days for metro cities and 5–7 business days for the rest of India. You will receive live SMS and WhatsApp tracking updates.',
        ],
    ]);
@endphp
<script type="application/ld+json">
{!! json_encode($bedsheetListSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
<script type="application/ld+json">
{!! json_encode($bedsheetBreadcrumbsSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@if($bedsheetFaqSchema)
<script type="application/ld+json">
{!! json_encode($bedsheetFaqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endif
@endpush

@php
    $bedsheetSizes = $bedsheetSizes ?? ($store?->getBedsheetSizes() ?? []);

    // Helper function to detect size key and badge for any product / card
    $detectBedsheetSize = function($prod, $sizesList) {
        $isCard = $prod instanceof \App\Support\Catalog\ProductListingCard;
        $name = $isCard ? $prod->name : $prod->name;
        $desc = $isCard ? ($prod->product->short_description ?? '') : ($prod->short_description ?? '');
        $slug = $isCard ? $prod->slug : $prod->slug;
        $search = strtolower($name . ' ' . $desc . ' ' . $slug);

        // Check size options
        $options = $isCard ? $prod->product->options : $prod->options;
        $sizeOpt = $options->first(fn($o) => in_array(strtolower(trim($o->name)), ['size', 'sizes'], true));
        if ($sizeOpt && $sizeOpt->values->isNotEmpty()) {
            $valStr = strtolower($sizeOpt->values->first()->value);
            foreach ($sizesList as $s) {
                if (str_contains($valStr, strtolower($s['key'])) || str_contains($valStr, strtolower($s['label'])) || str_contains(strtolower($s['label']), $valStr)) {
                    return [$s['key'], $s['badge']];
                }
            }
        }

        // Match by keywords/key in search text
        // Pass 1: exact key or dimension match
        foreach ($sizesList as $s) {
            $k = strtolower($s['key']);
            $kClean = str_replace(['x', 'X', ' ', '-'], '', $k);
            if (
                str_contains($search, $k) ||
                str_contains(str_replace([' ', '×', '*'], ['x', 'x', 'x'], $search), $k) ||
                str_contains($search, $kClean)
            ) {
                return [$s['key'], $s['badge']];
            }
        }

        // Pass 2: size dimension numbers (120, 100, 108, 90)
        if (str_contains($search, '120')) {
            $match = collect($sizesList)->first(fn($s) => ($s['key'] ?? '') === '120x120');
            if ($match) return [$match['key'], $match['badge']];
        }
        if (str_contains($search, '100x108') || str_contains($search, '100') || str_contains($search, '108')) {
            $match = collect($sizesList)->first(fn($s) => in_array($s['key'] ?? '', ['100x108', '108x108'], true) || str_contains(strtolower($s['label'] ?? ''), 'king'));
            if ($match) return [$match['key'], $match['badge']];
        }
        if (str_contains($search, '90')) {
            $match = collect($sizesList)->first(fn($s) => ($s['key'] ?? '') === '90x100' || str_contains(strtolower($s['label'] ?? ''), 'queen'));
            if ($match) return [$match['key'], $match['badge']];
        }

        // Pass 3: generic keywords (jumbo, king, queen)
        if (str_contains($search, 'jumbo')) {
            $match = collect($sizesList)->first(fn($s) => ($s['key'] ?? '') === '120x120');
            if ($match) return [$match['key'], $match['badge']];
        }
        if (str_contains($search, 'king')) {
            $match = collect($sizesList)->first(fn($s) => in_array($s['key'] ?? '', ['100x108', '108x108'], true) || str_contains(strtolower($s['label'] ?? ''), 'king'));
            if ($match) return [$match['key'], $match['badge']];
        }
        if (str_contains($search, 'queen')) {
            $match = collect($sizesList)->first(fn($s) => ($s['key'] ?? '') === '90x100' || str_contains(strtolower($s['label'] ?? ''), 'queen'));
            if ($match) return [$match['key'], $match['badge']];
        }

        return [$sizesList[0]['key'] ?? '120x120', $sizesList[0]['badge'] ?? 'Super Jumbo 120" × 120"'];
    };
@endphp

@section('content')
@include('store.partials.quick-links')

<div class="bg-ivory/60 min-h-screen" x-data="{
    activeTab: 'all',
    activeSize: 'all',
    selectedVariants: {
        @foreach($productCards ?? $products as $prod)
            @php
                $pCardKey = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->id . '-' . \Illuminate\Support\Str::slug($prod->colorName ?? 'var')) : (string) $prod->id;
                $vId = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->firstVariant?->id) : ($prod->variants->first()?->id);
            @endphp
            '{{ $pCardKey }}': '{{ $vId }}',
        @endforeach
    },
    selectedPrices: {
        @foreach($productCards ?? $products as $prod)
            @php
                $pCardKey = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->id . '-' . \Illuminate\Support\Str::slug($prod->colorName ?? 'var')) : (string) $prod->id;
                if ($prod instanceof \App\Support\Catalog\ProductListingCard) {
                    $pPrice = $prod->formatted_price;
                } else {
                    $rawPrice = $prod->variants->first()?->price_rupees ?? $prod->price_rupees ?? 799;
                    $rawMrp = $prod->variants->first()?->mrp_rupees ?? $prod->mrp_rupees ?? 1599;
                    $calc = $store->calculateDiscountedPrice($rawPrice, $rawMrp);
                    $pPrice = $calc['formatted_price'];
                }
            @endphp
            '{{ $pCardKey }}': '{{ $pPrice }}',
        @endforeach
    },
    selectedMrps: {
        @foreach($productCards ?? $products as $prod)
            @php
                $pCardKey = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->id . '-' . \Illuminate\Support\Str::slug($prod->colorName ?? 'var')) : (string) $prod->id;
                if ($prod instanceof \App\Support\Catalog\ProductListingCard) {
                    $pMrp = $prod->formatted_mrp ?? '';
                } else {
                    $rawPrice = $prod->variants->first()?->price_rupees ?? $prod->price_rupees ?? 799;
                    $rawMrp = $prod->variants->first()?->mrp_rupees ?? $prod->mrp_rupees ?? 1599;
                    $calc = $store->calculateDiscountedPrice($rawPrice, $rawMrp);
                    $pMrp = $calc['formatted_mrp'] ?? '';
                }
            @endphp
            '{{ $pCardKey }}': '{{ $pMrp }}',
        @endforeach
    },
    selectedDiscounts: {
        @foreach($productCards ?? $products as $prod)
            @php
                $pCardKey = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->id . '-' . \Illuminate\Support\Str::slug($prod->colorName ?? 'var')) : (string) $prod->id;
                if ($prod instanceof \App\Support\Catalog\ProductListingCard) {
                    $pDisc = $prod->discount_percentage ? ($prod->discount_percentage . '% OFF') : '';
                } else {
                    $rawPrice = $prod->variants->first()?->price_rupees ?? $prod->price_rupees ?? 799;
                    $rawMrp = $prod->variants->first()?->mrp_rupees ?? $prod->mrp_rupees ?? 1599;
                    $calc = $store->calculateDiscountedPrice($rawPrice, $rawMrp);
                    $pDisc = $calc['discount_percentage'] ? ($calc['discount_percentage'] . '% OFF') : '';
                }
            @endphp
            '{{ $pCardKey }}': '{{ $pDisc }}',
        @endforeach
    },
    selectedSizes: {
        @foreach($productCards ?? $products as $prod)
            @php
                $pCardKey = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->id . '-' . \Illuminate\Support\Str::slug($prod->colorName ?? 'var')) : (string) $prod->id;
                [$pKey, $pBadge] = $detectBedsheetSize($prod, $bedsheetSizes);
            @endphp
            '{{ $pCardKey }}': '{{ $pBadge }}',
        @endforeach
    },
    productSizes: {
        @foreach($productCards ?? $products as $prod)
            @php
                $pCardKey = ($prod instanceof \App\Support\Catalog\ProductListingCard) ? ($prod->id . '-' . \Illuminate\Support\Str::slug($prod->colorName ?? 'var')) : (string) $prod->id;
                [$pKey, $pBadge] = $detectBedsheetSize($prod, $bedsheetSizes);
            @endphp
            '{{ $pCardKey }}': '{{ $pKey }}',
        @endforeach
    },
    setProductVariant(productId, variantId, price, mrp, discount, sizeLabel) {
        this.selectedVariants[productId] = variantId;
        this.selectedPrices[productId] = price;
        this.selectedMrps[productId] = mrp;
        this.selectedDiscounts[productId] = discount;
        this.selectedSizes[productId] = sizeLabel;
    }
}">

    {{-- ─── SECTION 1: TOP BANNER (FULL-BLEED LIKE HOME PAGE HERO) ─── --}}
    <style>
        .bedsheet-hero-box {
            position: relative;
            overflow: hidden;
            width: 100%;
            background: #1c0306;
        }
        .bedsheet-hero-img-box {
            position: absolute;
            top: 0;
            bottom: 0;
            right: 0;
            width: 100%;
            height: 100%;
            z-index: 1;
            overflow: hidden;
        }
        .bedsheet-hero-copy-box {
            position: relative;
            z-index: 10;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        /* Mobile specific adjustments matching home page hero banner */
        @media (max-width: 1023px) {
            .bedsheet-hero-box {
                aspect-ratio: 4 / 5;
                min-height: 480px;
                max-height: 580px;
            }
            .bedsheet-hero-copy-box {
                padding-top: 1.25rem;
                padding-bottom: 0.5rem;
            }
        }
        /* Desktop specific adjustments */
        @media (min-width: 1024px) {
            .bedsheet-hero-box {
                min-height: 580px;
            }
            .bedsheet-hero-img-box {
                width: 58% !important;
            }
            .bedsheet-hero-copy-box {
                width: 44% !important;
                max-width: 560px;
                align-items: flex-start;
                text-align: left;
            }
        }
        @media (min-width: 1280px) {
            .bedsheet-hero-box {
                min-height: 620px;
            }
            .bedsheet-hero-img-box {
                width: 60% !important;
            }
            .bedsheet-hero-copy-box {
                width: 42% !important;
                max-width: 600px;
            }
        }
    </style>
    <section class="bedsheet-hero-box">
        <!-- Right Part: Covers Complete Right Area Edge-to-Edge with Palace Bedroom Image -->
        <div class="bedsheet-hero-img-box">
            <picture class="w-full h-full block">
                <source srcset="{{ asset('media/bedsheets/banner.webp') }}" type="image/webp">
                <img src="{{ asset('media/bedsheets/banner.jpg') }}"
                     alt="Authentic Jaipuri Pure Cotton Bedsheets on Royal King Bed"
                     class="w-full h-full object-cover object-center">
            </picture>
            <!-- Smooth Gradient Fade on Desktop: transitions left edge of image into dark wine background -->
            <div class="absolute inset-y-0 left-0 w-28 sm:w-40 lg:w-56 pointer-events-none hidden lg:block"
                 style="background: linear-gradient(to right, #1c0306 0%, rgba(28, 3, 6, 0.85) 45%, transparent 100%);"></div>
            <!-- Mobile Top Gradient Overlay: covers ONLY top 48% so text is 100% readable and bed is 100% visible below -->
            <div class="absolute inset-x-0 top-0 h-[50%] pointer-events-none lg:hidden"
                 style="background: linear-gradient(to bottom, rgba(20, 2, 4, 0.94) 0%, rgba(20, 2, 4, 0.75) 45%, rgba(20, 2, 4, 0.15) 80%, transparent 100%);"></div>
            <!-- Subtle floating badge on right bottom -->
            <div class="absolute bottom-3 right-3 sm:bottom-4 sm:right-4 bg-black/75 backdrop-blur-md text-amber-200 text-[10.5px] sm:text-xs px-3 py-1 sm:px-3.5 sm:py-1.5 rounded-full border border-amber-400/30 font-semibold shadow-lg flex items-center gap-1.5">
                <span>✨</span>
                <span>100% Combed Cotton • 210 TC</span>
            </div>
        </div>

        <!-- Left Part: Dark Royal Wine Background with Clean Typography -->
        <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-16 lg:py-28 h-full flex items-start lg:items-center">
            <div class="bedsheet-hero-copy-box space-y-3 sm:space-y-4 lg:space-y-6">
                <!-- Jaipuri Heritage Eyebrow Badge -->
                <div class="inline-flex items-center gap-1.5 px-3 py-1 sm:px-3.5 sm:py-1.5 rounded-full text-[10px] sm:text-xs font-bold tracking-widest uppercase shadow-md"
                     style="background: rgba(54, 7, 15, 0.95); border: 1.5px solid #d4af37; color: #fde68a;">
                    <span>🛏️</span>
                    <span>AUTHENTIC JAIPUR • 100% PURE COTTON</span>
                </div>

                <!-- Grand Headline in Pure White & Golden Amber -->
                <h1 class="font-serif text-2xl sm:text-4xl md:text-5xl lg:text-6xl font-bold tracking-tight text-white leading-[1.15]"
                    style="text-shadow: 0 2px 10px rgba(0,0,0,0.7);">
                    Authentic Jaipuri<br>
                    <span class="italic font-semibold" style="color: #fbbf24; text-shadow: 0 2px 14px rgba(245, 158, 11, 0.4);">Pure Cotton Bedsheets</span>
                </h1>

                <!-- Heritage Description (Hidden on mobile to keep bedroom photo clear and uncluttered, matching home page) -->
                <p class="hidden sm:block text-sm sm:text-base lg:text-lg font-normal leading-relaxed max-w-lg"
                   style="color: #fef3c7; text-shadow: 0 1px 3px rgba(0,0,0,0.5);">
                    Handcrafted with timeless Sanganeri and Bagru handblock prints. Breathable 210+ thread count pure combed cotton for regal bedrooms and deep, restful sleep.
                </p>

                <!-- Quick Anchor CTA Button matching Home Page Hero Button -->
                <div class="pt-1 sm:pt-2 flex flex-wrap items-center justify-center lg:justify-start gap-3 sm:gap-4">
                    <a href="#collection-grid"
                       class="inline-flex items-center gap-2 px-6 py-2.5 sm:px-8 sm:py-3.5 rounded-md text-slate-950 text-xs sm:text-sm font-extrabold uppercase tracking-widest transition-all shadow-xl hover:-translate-y-0.5 hover:shadow-2xl"
                       style="background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 50%, #d97706 100%); border: 1px solid #fde68a; box-shadow: 0 6px 20px -2px rgba(217, 119, 6, 0.65);">
                        <span>Explore Designs</span>
                        <span>↓</span>
                    </a>
                    <span class="hidden sm:inline-flex items-center gap-1.5 text-xs text-amber-200/90 font-semibold px-4 py-3 rounded-md"
                          style="background: rgba(54, 7, 15, 0.85); border: 1px solid rgba(212, 175, 55, 0.4);">
                        <span>👑</span>
                        <span>Super Jumbo, King &amp; Queen Double Bed Sets</span>
                    </span>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── TRUST FEATURE STRIP JUST AFTER BANNER (STRICTLY ONE CLEAN LINE) ─── --}}
    <div class="bg-white border-b border-light-gold/60 py-3.5 shadow-xs overflow-x-auto" style="scrollbar-width: none; -ms-overflow-style: none;">
        <style>
            .bedsheet-feature-strip::-webkit-scrollbar { display: none; }
        </style>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bedsheet-feature-strip flex items-center justify-between gap-4 sm:gap-6 lg:gap-8 text-xs sm:text-sm font-semibold text-rich-black/90 whitespace-nowrap min-w-max mx-auto overflow-x-auto" style="scrollbar-width: none; -ms-overflow-style: none;">
                <div class="flex items-center gap-2">
                    <span class="text-base text-amber-600">🌿</span>
                    <span>100% Breathable Cotton (210 TC)</span>
                </div>
                <div class="text-light-gold/80">•</div>
                <div class="flex items-center gap-2">
                    <span class="text-base text-amber-600">🖨️</span>
                    <span>Sanganeri &amp; Bagru Block Prints</span>
                </div>
                <div class="text-light-gold/80">•</div>
                <div class="flex items-center gap-2">
                    <span class="text-base text-amber-600">👑</span>
                    <span>Super Jumbo, King &amp; Queen Sizes</span>
                </div>
                <div class="text-light-gold/80">•</div>
                <div class="flex items-center gap-2">
                    <span class="text-base text-amber-600">✨</span>
                    <span>Includes 2 Matching Pillow Covers</span>
                </div>
                <div class="text-light-gold/80">•</div>
                <div class="flex items-center gap-2">
                    <span class="text-base text-amber-600">🚚</span>
                    <span>Express Delivery &amp; COD</span>
                </div>
            </div>
        </div>
    </div>

    {{-- ─── SECTION 2: BROWSE & FILTER BAR ─── --}}
    <div id="collection-grid" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-10 sm:pt-14">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-light-gold/60">
            <div>
                @if(!empty($activeSubcatBadge))
                    <div class="mb-1.5 flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-maroon-900 border border-amber-300 shadow-2xs">
                            🌸 {{ $activeSubcatBadge }}
                        </span>
                        <a href="{{ url('/jaipuri-bedsheets') }}" class="text-xs text-maroon-800 hover:underline font-semibold">
                            (View All Bedsheets)
                        </a>
                    </div>
                @else
                    <span class="text-xs font-bold uppercase tracking-widest text-maroon-800">Jaipur Heritage Collection</span>
                @endif
                <h2 class="font-serif text-2xl sm:text-3xl text-rich-black mt-0.5">
                    {{ !empty($isSubcat) && !empty($category) ? $category->name : 'Handcrafted Cotton Bedsheet Designs' }}
                </h2>
                <p class="text-xs sm:text-sm text-rich-black/70 mt-1">
                    {{ (!empty($isSubcat) && !empty($category->description)) ? $category->description : ('Showing ' . (isset($productCards) ? count($productCards) : $products->count()) . ' authentic Jaipuri patterns • Each double bedsheet includes 2 matching pillow covers') }}
                </p>
            </div>

            <!-- Size Selector Pills (Configurable via Admin & Dynamic) -->
            <div class="flex items-center gap-2 bg-warm-beige/60 p-1.5 rounded-xl border border-light-gold/80 self-start md:self-auto overflow-x-auto max-w-full">
                <span class="text-xs font-semibold text-rich-black/70 px-2 shrink-0">Size:</span>
                <button type="button"
                        @click="activeSize = 'all'"
                        :class="activeSize === 'all' ? 'bg-maroon-800 text-white shadow-xs' : 'text-rich-black/80 hover:text-maroon-800'"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors shrink-0">
                    All Sizes
                </button>
                @foreach($bedsheetSizes as $s)
                    <button type="button"
                            @click="activeSize = '{{ $s['key'] }}'"
                            :class="activeSize === '{{ $s['key'] }}' ? 'bg-maroon-800 text-white shadow-xs' : 'text-rich-black/80 hover:text-maroon-800'"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors shrink-0 whitespace-nowrap">
                        {{ $s['label'] }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- ─── SECTION 3: PRODUCT GRID ─── --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-8 py-8 sm:py-12">
            @foreach($productCards ?? $products as $product)
                @php
                    $isCard = $product instanceof \App\Support\Catalog\ProductListingCard;
                    $cardKey = $isCard ? ($product->id . '-' . \Illuminate\Support\Str::slug($product->colorName ?? 'var')) : (string) $product->id;
                    $primaryImgUrl = $isCard ? $product->primary_image_url : ($product->images->first()?->url ?? '');
                    $primaryImgAlt = $isCard ? $product->name : ($product->images->first()?->alt_text ?: $product->name);
                    $productUrl = $isCard ? $product->url : url('/product/' . $product->slug);
                    $productName = $product->name;
                    $shortDesc = $isCard ? $product->product->short_description : $product->short_description;
                    
                    $hasMultipleSizes = !$isCard && $product->variants->whereNull('archived_at')->count() > 1 && $product->options->contains(fn($o) => in_array(strtolower(trim($o->name)), ['size', 'sizes'], true) && $o->values->count() > 1);
                    $kingVariant = $product->variants->first(fn($v) => str_contains(strtolower($v->sku), 'kng')) ?? $product->variants->first();
                    $queenVariant = $product->variants->first(fn($v) => str_contains(strtolower($v->sku), 'qen')) ?? $product->variants->last();
                    $defaultVariant = $isCard ? $product->firstVariant : ($kingVariant ?? $product->variants->first());

                    if ($isCard) {
                        $cardPrice = $product->formatted_price;
                        $cardMrp = $product->formatted_mrp;
                        $cardDiscount = $product->discount_percentage ? ($product->discount_percentage . '% OFF') : '';
                        $cardDiscountPct = $product->discount_percentage;
                    } else {
                        $rawPrice = $defaultVariant?->price_rupees ?? $product->price_rupees ?? 799;
                        $rawMrp = $defaultVariant?->mrp_rupees ?? $product->mrp_rupees ?? 1599;
                        $calc = $store->calculateDiscountedPrice($rawPrice, $rawMrp);
                        $cardPrice = $calc['formatted_price'];
                        $cardMrp = $calc['formatted_mrp'];
                        $cardDiscount = $calc['discount_percentage'] ? ($calc['discount_percentage'] . '% OFF') : '';
                        $cardDiscountPct = $calc['discount_percentage'];
                    }

                    $detectedSize = $detectBedsheetSize($product, $bedsheetSizes);
                    $detectedSizeKey = $detectedSize[0];
                    $detectedSizeBadge = $detectedSize[1];
                @endphp

                <div x-show="activeSize === 'all' || productSizes['{{ $cardKey }}'] === activeSize"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100"
                     class="bg-white rounded-2xl overflow-hidden border border-light-gold/80 hover:border-maroon-800/40 shadow-sm hover:shadow-xl transition-all duration-300 flex flex-col group">
                    <!-- Clickable Product Image Container (Dynamic 4:5 portrait or 1:1 square ratio) -->
                    <a href="{{ $productUrl }}"
                       class="block relative {{ ($isCard && $product->isSquareCard()) ? 'aspect-square' : 'aspect-[4/5]' }} overflow-hidden bg-warm-beige/30 cursor-pointer group/img"
                       title="View {{ $productName }}">
                        @if($primaryImgUrl)
                            <img src="{{ $primaryImgUrl }}"
                                 alt="{{ $primaryImgAlt }}"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700"
                                 loading="lazy">
                        @endif

                        <!-- Top Badges -->
                        <div class="absolute top-3 inset-x-3 flex items-center justify-between pointer-events-none z-10">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-maroon-900/90 text-amber-300 text-[10.5px] font-bold backdrop-blur-xs shadow-xs border border-amber-400/30">
                                <span>🌿</span>
                                <span>100% Pure Cotton</span>
                            </span>
                            @if(!empty($cardDiscountPct))
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/90 text-maroon-950 text-[10.5px] font-extrabold backdrop-blur-xs shadow-xs">
                                    {{ $cardDiscountPct }}% OFF
                                </span>
                            @endif
                        </div>

                        <!-- Bottom Badge: Design Tag or Package Info -->
                        @if($isCard && !empty($product->color_name))
                            <div class="absolute bottom-2.5 left-2.5 z-10 pointer-events-none">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/95 backdrop-blur-xs font-bold text-maroon-900 text-xs shadow-md border border-amber-300">
                                    <span>🎨</span>
                                    <span>{{ $product->color_name }}</span>
                                </span>
                            </div>
                        @else
                            <div class="absolute bottom-2.5 inset-x-2.5 px-2.5 py-1 rounded-lg bg-black/65 backdrop-blur-sm text-white text-[10.5px] flex items-center justify-between pointer-events-none">
                                <span>🛏️ 1 Bedsheet + 2 Pillow Covers</span>
                                <span class="text-amber-300 font-bold">210 TC</span>
                            </div>
                        @endif
                    </a>

                    <!-- Product Card Content -->
                    <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between space-y-4">
                        <div class="space-y-2">
                            <!-- Star Rating -->
                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-1 text-amber-500 font-bold">
                                    <span>★★★★★</span>
                                    <span class="text-rich-black/70 text-[11px] font-semibold">(4.9)</span>
                                </div>
                                <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200/60">
                                    ✓ In Stock
                                </span>
                            </div>

                            <!-- Title -->
                            <h3 class="font-serif text-base sm:text-lg font-medium text-rich-black group-hover:text-maroon-800 transition-colors line-clamp-2 leading-snug">
                                <a href="{{ $productUrl }}">
                                    {{ $productName }}
                                </a>
                            </h3>

                            @if(!empty($shortDesc))
                                <p class="text-xs text-rich-black/65 line-clamp-2 leading-relaxed">
                                    {{ $shortDesc }}
                                </p>
                            @endif
                        </div>

                        <!-- Dynamic Size Selection & Price Display -->
                        <div class="space-y-3 pt-2 border-t border-light-gold/50">
                            @if($hasMultipleSizes)
                                <!-- Size Selector Tabs -->
                                <div>
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-rich-black/70 block mb-1.5">
                                        Select Size:
                                    </span>
                                    <div class="grid grid-cols-2 gap-2">
                                        @if($kingVariant)
                                            @php
                                                $kingCalc = $store->calculateDiscountedPrice($kingVariant->price_rupees, $kingVariant->mrp_rupees);
                                            @endphp
                                            <button type="button"
                                                    @click="setProductVariant('{{ $cardKey }}', '{{ $kingVariant->id }}', '{{ $kingCalc['formatted_price'] }}', '{{ $kingCalc['formatted_mrp'] ?? '' }}', '{{ $kingCalc['discount_percentage'] ? ($kingCalc['discount_percentage'] . '% OFF') : '' }}', 'King')"
                                                    :class="selectedVariants['{{ $cardKey }}'] == '{{ $kingVariant->id }}' ? 'border-maroon-800 bg-maroon-50 text-maroon-900 font-bold ring-1 ring-maroon-800' : 'border-light-gold text-rich-black/70 hover:border-maroon-800/40'"
                                                    class="px-2 py-1.5 rounded-lg border text-center transition-all text-xs">
                                                <div class="font-semibold">King Size</div>
                                                <div class="text-[10px] text-rich-black/60">100" × 108"</div>
                                            </button>
                                        @endif

                                        @if($queenVariant)
                                            @php
                                                $queenCalc = $store->calculateDiscountedPrice($queenVariant->price_rupees, $queenVariant->mrp_rupees);
                                            @endphp
                                            <button type="button"
                                                    @click="setProductVariant('{{ $cardKey }}', '{{ $queenVariant->id }}', '{{ $queenCalc['formatted_price'] }}', '{{ $queenCalc['formatted_mrp'] ?? '' }}', '{{ $queenCalc['discount_percentage'] ? ($queenCalc['discount_percentage'] . '% OFF') : '' }}', 'Queen')"
                                                    :class="selectedVariants['{{ $cardKey }}'] == '{{ $queenVariant->id }}' ? 'border-maroon-800 bg-maroon-50 text-maroon-900 font-bold ring-1 ring-maroon-800' : 'border-light-gold text-rich-black/70 hover:border-maroon-800/40'"
                                                    class="px-2 py-1.5 rounded-lg border text-center transition-all text-xs">
                                                <div class="font-semibold">Queen Size</div>
                                                <div class="text-[10px] text-rich-black/60">90" × 100"</div>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="flex items-center gap-2 py-0.5">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-warm-beige/60 text-rich-black/80 text-[11px] font-semibold border border-light-gold/60">
                                        <span>🛏️</span>
                                        <span>{{ $detectedSizeBadge }}</span>
                                    </span>
                                    <span class="text-[11px] text-slate-500 font-medium">with 2 Pillow Covers</span>
                                </div>
                            @endif

                            <!-- Dynamic Price -->
                            <div class="flex items-baseline gap-2">
                                <span class="text-xl sm:text-2xl font-bold text-maroon-800"
                                      x-text="selectedPrices['{{ $cardKey }}']">
                                    {{ $cardPrice }}
                                </span>
                                <span class="text-xs text-rich-black/50 line-through"
                                      x-show="selectedMrps['{{ $cardKey }}']"
                                      x-text="selectedMrps['{{ $cardKey }}']">
                                    {{ $cardMrp }}
                                </span>
                                <span class="text-xs font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded"
                                      x-show="selectedDiscounts['{{ $cardKey }}']"
                                      x-text="selectedDiscounts['{{ $cardKey }}']">
                                    {{ $cardDiscount }}
                                </span>
                            </div>

                            <!-- Action Buttons: Quick Add & Buy Now -->
                            <div class="grid grid-cols-2 gap-2 pt-1">
                                <button type="button"
                                        @click="addToCart(selectedVariants['{{ $cardKey }}'], 1)"
                                        class="w-full py-2.5 rounded-lg border border-maroon-800 text-maroon-800 text-xs font-bold uppercase tracking-wider hover:bg-maroon-50 transition-colors flex items-center justify-center gap-1 shadow-2xs">
                                    <span>+ Bag</span>
                                </button>
                                <button type="button"
                                        @click="buyNow(selectedVariants['{{ $cardKey }}'], 1)"
                                        class="w-full py-2.5 rounded-lg bg-maroon-800 hover:bg-maroon-900 text-white text-xs font-bold uppercase tracking-wider transition-colors flex items-center justify-center gap-1 shadow-xs">
                                    <span>Buy Now</span>
                                </button>
                            </div>

                            <!-- Direct Product Link -->
                            <a href="{{ $productUrl }}"
                               class="block text-center text-[11px] font-semibold text-rich-black/65 hover:text-maroon-800 transition-colors pt-1">
                                View Full Details &amp; Specifications ➔
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
            @if(count($productCards ?? $products) === 0)
                <div class="col-span-full py-16 text-center space-y-4">
                    <div class="w-16 h-16 mx-auto rounded-full bg-amber-100/60 flex items-center justify-center text-maroon-800 text-2xl">
                        🛏️
                    </div>
                    <h3 class="font-serif text-xl font-medium text-rich-black">Authentic Jaipuri Bedsheets Collection</h3>
                    <p class="text-xs text-rich-black/60 max-w-sm mx-auto">New handcrafted prints are currently being added. Check back soon or browse our other festive collections.</p>
                    <a href="{{ url('/') }}" class="inline-block mt-2 px-5 py-2.5 rounded-lg bg-maroon-800 text-white text-xs font-semibold hover:bg-maroon-900 transition-colors shadow-xs">
                        Explore Dhansree™ Collections
                    </a>
                </div>
            @endif

            <!-- Empty filter state when no products match the selected size -->
            <div x-show="activeSize !== 'all' && Object.values(productSizes).filter(s => s === activeSize).length === 0"
                 class="col-span-full py-12 text-center space-y-3 bg-white rounded-2xl border border-light-gold/80 p-8 shadow-xs">
                <span class="text-3xl block">🛏️</span>
                <h3 class="font-serif text-lg font-medium text-rich-black">No designs found matching this size filter</h3>
                <p class="text-xs text-rich-black/60 max-w-md mx-auto">We are actively crafting more handcrafted designs in this size. Explore all available sizes below.</p>
                <button type="button" @click="activeSize = 'all'"
                        class="inline-block px-5 py-2 rounded-lg bg-maroon-800 text-white text-xs font-semibold hover:bg-maroon-900 transition-colors shadow-xs">
                    View All Sizes
                </button>
            </div>
        </div>
    </div>

    {{-- ─── SECTION 4: BED SIZE & DIMENSIONS GUIDE ─── --}}
    <section class="py-12 sm:py-16 bg-warm-beige/40 border-y border-light-gold/60 mt-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto space-y-3 mb-10">
                <span class="text-xs font-bold uppercase tracking-widest text-maroon-800">Size &amp; Fit Guide</span>
                <h2 class="font-serif text-2xl sm:text-3xl text-rich-black">
                    Choose The Perfect Bedsheet For Your Mattress
                </h2>
                <p class="text-xs sm:text-sm text-rich-black/70">
                    Our Jaipuri bedsheets are intentionally crafted with generous margins to tuck securely under deep mattresses (up to 10–12 inches) without slipping.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 lg:gap-8 max-w-7xl mx-auto items-stretch">
                @foreach($bedsheetSizes as $sIndex => $s)
                    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-light-gold shadow-sm flex flex-col justify-between h-full space-y-5 hover:shadow-md transition-shadow">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between pb-1">
                                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full {{ $sIndex === 0 ? 'bg-amber-100/70 text-amber-900 border-amber-300' : ($sIndex === 1 ? 'bg-maroon-50 text-maroon-800 border-maroon-200' : 'bg-warm-beige text-rich-black/80 border-light-gold') }} text-xs font-bold uppercase tracking-wider border">
                                    <span>👑</span> {{ $s['label'] }}
                                </div>
                                @if($sIndex === 0)
                                    <span class="text-xs font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">Extra Large</span>
                                @elseif($sIndex === 1)
                                    <span class="text-xs font-bold text-maroon-800">Most Popular</span>
                                @endif
                            </div>

                            <div class="space-y-0 text-sm text-rich-black/85">
                                <div class="flex items-center justify-between py-2.5 border-b border-light-gold/40 min-h-[44px]">
                                    <span class="font-semibold text-xs sm:text-sm">Bedsheet Dimensions:</span>
                                    <span class="font-mono text-xs sm:text-sm font-bold text-rich-black whitespace-nowrap">{{ $s['dimensions'] ?? ($s['key'] . '"') }}</span>
                                </div>
                                <div class="flex items-center justify-between py-2.5 border-b border-light-gold/40 min-h-[44px]">
                                    <span class="font-semibold text-xs sm:text-sm">Pillow Covers (2 Pcs):</span>
                                    <span class="font-mono text-xs sm:text-sm font-bold text-rich-black whitespace-nowrap">{{ $s['pillow_covers'] ?? '18" × 27" (46 × 69 cm)' }}</span>
                                </div>
                                <div class="flex items-center justify-between py-2.5 border-b border-light-gold/40 min-h-[44px]">
                                    <span class="font-semibold text-xs sm:text-sm">Best Suited Bed Size:</span>
                                    <span class="text-xs sm:text-sm font-medium text-rich-black/90 whitespace-nowrap">{{ $s['bed_size'] ?? 'Double Bed' }}</span>
                                </div>
                                <div class="flex items-center justify-between py-2.5 min-h-[44px]">
                                    <span class="font-semibold text-xs sm:text-sm">Mattress Thickness:</span>
                                    <span class="text-xs sm:text-sm font-medium text-rich-black/90 whitespace-nowrap">{{ $s['mattress'] ?? 'Up to 8–10 inches deep' }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 text-center">
                            @php
                                $rawHint = (float) preg_replace('/[^\d.]/', '', $s['price_hint'] ?? '');
                                $hintText = $s['price_hint'] ?? '';
                                if ($rawHint > 0) {
                                    $calcHint = $store->calculateDiscountedPrice($rawHint);
                                    $hintText = $calcHint['formatted_price'];
                                }
                            @endphp
                            <a href="#collection-grid"
                               @click="activeSize = '{{ $s['key'] }}'"
                               class="inline-block w-full py-3 rounded-xl border border-maroon-800 text-maroon-800 text-xs font-bold uppercase tracking-wider hover:bg-maroon-800 hover:text-white transition-colors shadow-2xs">
                                Explore {{ $s['label'] }} {{ !empty($hintText) ? '(' . $hintText . ')' : '' }}
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── SECTION 5: CRAFTSMANSHIP & HERITAGE NARRATIVE ─── --}}
    <section class="py-12 sm:py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-stretch">
            <div class="lg:col-span-5 relative flex flex-col">
                <div class="relative w-full h-full min-h-[380px] lg:min-h-full rounded-2xl overflow-hidden border border-light-gold/80 shadow-xl bg-warm-beige/30 flex-1">
                    <img src="{{ asset('media/bedsheets/bagru_maroon.webp') }}"
                         alt="Traditional Jaipuri Block Printing Craftsmanship"
                         class="w-full h-full object-cover object-center absolute inset-0"
                         loading="lazy">
                    <!-- Floating Heritage Tag Inside Bottom of Image -->
                    <div class="absolute bottom-4 inset-x-4 bg-maroon-950/90 backdrop-blur-md text-amber-200 p-3.5 rounded-xl shadow-xl border border-amber-400/30 text-xs">
                        <span class="font-bold uppercase tracking-wider block text-amber-300">Pink City Artisan Handcraft</span>
                        <p class="text-[11px] text-white/85 mt-1 leading-snug">Carved wooden blocks stamped by hand with centuries-old precision.</p>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-7 space-y-5 flex flex-col justify-between">
                <div>
                    <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-gold-400/20 text-maroon-800 text-xs font-bold uppercase tracking-wider border border-gold-400/40">
                        <span>✨</span>
                        <span>The Jaipur Textile Heritage</span>
                    </div>

                    <h2 class="font-serif text-2xl sm:text-4xl text-maroon-900 leading-tight mt-3">
                        Why Authentic Jaipur Cotton Bedsheets Are Loved Worldwide
                    </h2>

                    <p class="text-sm text-rich-black/80 leading-relaxed mt-3">
                        Originating in Sanganer and Bagru villages on the outskirts of Jaipur, Rajasthani handblock printing represents over 500 years of living artisan heritage. Every flower, leaf vine, and Mughal border is hand-stamped onto pure cotton fabric using hand-carved teak wooden blocks.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                    <div class="p-4 rounded-xl bg-white border border-light-gold/60 shadow-xs space-y-1">
                        <div class="text-lg text-maroon-800">🌿</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">100% Breathable Cotton</h3>
                        <p class="text-[11.5px] text-rich-black/70">Pure natural cotton weave allows air circulation, keeping you cool during warm Indian summers and pleasantly cozy during winter.</p>
                    </div>

                    <div class="p-4 rounded-xl bg-white border border-light-gold/60 shadow-xs space-y-1">
                        <div class="text-lg text-maroon-800">🛡️</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">Fast Colors Guarantee</h3>
                        <p class="text-[11.5px] text-rich-black/70">Pre-washed with skin-safe, azo-free dyes so colors remain vivid wash after wash without bleeding onto your clothes.</p>
                    </div>

                    <div class="p-4 rounded-xl bg-white border border-light-gold/60 shadow-xs space-y-1">
                        <div class="text-lg text-maroon-800">🖨️</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">Artisan Wooden Block Print</h3>
                        <p class="text-[11.5px] text-rich-black/70">Each print carries subtle, authentic handcrafted nuances that machine prints can never replicate, adding unique character to your bedroom.</p>
                    </div>

                    <div class="p-4 rounded-xl bg-white border border-light-gold/60 shadow-xs space-y-1">
                        <div class="text-lg text-maroon-800">✨</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">Double Bed + Pillow Covers</h3>
                        <p class="text-[11.5px] text-rich-black/70">Every bedsheet arrives with two perfectly matching flapped pillow covers (18" × 27") for a coordinated luxury look.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── SECTION 6: CARE & WASH INSTRUCTIONS ─── --}}
    <section class="py-10 bg-warm-beige/30 border-t border-light-gold/60">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6 p-6 sm:p-8 rounded-2xl bg-white border border-light-gold shadow-xs">
                <div class="space-y-1 text-center md:text-left">
                    <span class="text-xs font-bold uppercase tracking-wider text-maroon-800">Easy Maintenance</span>
                    <h3 class="font-serif text-xl sm:text-2xl text-rich-black">Simple Wash &amp; Care Guide</h3>
                    <p class="text-xs sm:text-sm text-rich-black/70">Follow these 4 simple tips to keep your pure cotton bedsheets soft and vivid for years.</p>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-center">
                    <div class="p-3 rounded-xl bg-ivory border border-light-gold/50">
                        <span class="text-xl">💧</span>
                        <div class="text-xs font-bold text-rich-black mt-1">Cold Water</div>
                        <div class="text-[10px] text-rich-black/60">Gentle cycle</div>
                    </div>
                    <div class="p-3 rounded-xl bg-ivory border border-light-gold/50">
                        <span class="text-xl">🧴</span>
                        <div class="text-xs font-bold text-rich-black mt-1">Mild Detergent</div>
                        <div class="text-[10px] text-rich-black/60">No harsh bleach</div>
                    </div>
                    <div class="p-3 rounded-xl bg-ivory border border-light-gold/50">
                        <span class="text-xl">☀️</span>
                        <div class="text-xs font-bold text-rich-black mt-1">Shade Dry</div>
                        <div class="text-[10px] text-rich-black/60">Preserves colors</div>
                    </div>
                    <div class="p-3 rounded-xl bg-ivory border border-light-gold/50">
                        <span class="text-xl">👔</span>
                        <div class="text-xs font-bold text-rich-black mt-1">Warm Iron</div>
                        <div class="text-[10px] text-rich-black/60">For crisp hotel look</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── SECTION 7: FREQUENTLY ASKED QUESTIONS ─── --}}
    <section class="py-12 sm:py-16 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="text-center space-y-2">
            <span class="text-xs font-bold uppercase tracking-widest text-maroon-800">Help &amp; Questions</span>
            <h2 class="font-serif text-2xl sm:text-3xl text-rich-black">
                Frequently Asked Questions
            </h2>
        </div>

        <div class="space-y-3" x-data="{ openFaq: null }">
            <div class="bg-white rounded-xl border border-light-gold/80 p-4 cursor-pointer hover:border-maroon-800/40 transition-colors"
                 @click="openFaq = openFaq === 1 ? null : 1">
                <div class="flex items-center justify-between font-semibold text-sm text-rich-black">
                    <span>What is included in the package?</span>
                    <span class="text-maroon-800 text-lg" x-text="openFaq === 1 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 1" x-collapse class="mt-2 text-xs sm:text-sm text-rich-black/75 leading-relaxed pt-2 border-t border-light-gold/40">
                    Each package contains 1 double bedsheet (Super Jumbo: 120" × 120", King Size: 100" × 108" or Queen Size: 90" × 100") and 2 matching pillow covers (18" × 27") with envelope flap closures.
                </div>
            </div>

            <div class="bg-white rounded-xl border border-light-gold/80 p-4 cursor-pointer hover:border-maroon-800/40 transition-colors"
                 @click="openFaq = openFaq === 2 ? null : 2">
                <div class="flex items-center justify-between font-semibold text-sm text-rich-black">
                    <span>Does the color bleed or fade after washing?</span>
                    <span class="text-maroon-800 text-lg" x-text="openFaq === 2 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 2" x-collapse class="mt-2 text-xs sm:text-sm text-rich-black/75 leading-relaxed pt-2 border-t border-light-gold/40">
                    No. Our bedsheets undergo a specialized pre-washing and color-fixing process using skin-friendly azo-free dyes. For the very first wash, wash separately in cold water with a pinch of salt to naturally preserve the artisanal colors.
                </div>
            </div>

            <div class="bg-white rounded-xl border border-light-gold/80 p-4 cursor-pointer hover:border-maroon-800/40 transition-colors"
                 @click="openFaq = openFaq === 3 ? null : 3">
                <div class="flex items-center justify-between font-semibold text-sm text-rich-black">
                    <span>Is Cash on Delivery (COD) available for bedsheets?</span>
                    <span class="text-maroon-800 text-lg" x-text="openFaq === 3 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 3" x-collapse class="mt-2 text-xs sm:text-sm text-rich-black/75 leading-relaxed pt-2 border-t border-light-gold/40">
                    Yes! We offer Cash on Delivery across 19,000+ pin codes in India via our official logistics partners Delhivery and Shiprocket. You pay only upon delivery.
                </div>
            </div>

            <div class="bg-white rounded-xl border border-light-gold/80 p-4 cursor-pointer hover:border-maroon-800/40 transition-colors"
                 @click="openFaq = openFaq === 4 ? null : 4">
                <div class="flex items-center justify-between font-semibold text-sm text-rich-black">
                    <span>How long does delivery take?</span>
                    <span class="text-maroon-800 text-lg" x-text="openFaq === 4 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 4" x-collapse class="mt-2 text-xs sm:text-sm text-rich-black/75 leading-relaxed pt-2 border-t border-light-gold/40">
                    Orders are dispatched directly from our Jaipur workshop within 24 hours. Standard delivery takes 3–5 business days for metro cities and 5–7 business days for the rest of India. You will receive live SMS and WhatsApp tracking updates.
                </div>
            </div>
        </div>
    </section>

    @include('store.partials.explore-other-categories')

</div>
@endsection
