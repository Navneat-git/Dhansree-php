@extends('layouts.store')

@section('has_page_quick_links', '1')
@section('has_custom_faq_schema', '1')
@section('skip_bottom_faq', '1')
@section('skip_bottom_narrative', '1')

@section('title', $seoTitle ?? 'Artificial & Imitation Jewellery | Kundan & AD Sets | Dhansree')
@section('meta_description', $seoDescription ?? 'Shop handcrafted imitation jewellery — Kundan sets, American Diamond necklaces, bridal chokers, earrings, mangalsutras, bangles & rings. Skin-friendly alloy with 24K & rose-gold plating.')

@push('head')
@php
    $jewelStoreSettings = $store ?? \App\Models\StoreSettings::current();
    $jewelListSchema = \App\Support\Seo\SchemaBuilder::productListPage(
        'CollectionPage',
        $seoTitle ?? 'Artificial & Imitation Jewellery | Dhansree',
        url()->current(),
        $seoDescription ?? null,
        $productCards ?? $products ?? [],
        $jewelStoreSettings,
        $seoImage ?? null
    );
    $jewelBreadcrumbs = [['name' => 'Home', 'url' => url('/')]];
    $jewelBreadcrumbs[] = ['name' => 'Imitation Jewellery', 'url' => url('/jewellery')];
    if (!empty($isSubcat) && !empty($category)) {
        $jewelBreadcrumbs[] = ['name' => $category->name, 'url' => url()->current()];
    }
    $jewelBreadcrumbsSchema = \App\Support\Seo\SchemaBuilder::breadcrumbs($jewelBreadcrumbs);
    $jewelFaqSchema = \App\Support\Seo\SchemaBuilder::faqPage([
        [
            'question' => 'Is this real gold jewellery or artificial imitation jewellery?',
            'answer' => 'All Dhansree Zaveri Atelier pieces are premium handcrafted artificial/imitation jewellery made on nickel-free brass or copper alloy bases with 24K matte gold, antique gold, rhodium, or rose-gold plating and hand-set Kundan, Polki, or American Diamond stones.',
        ],
        [
            'question' => 'Is Dhansree imitation jewellery safe for sensitive skin?',
            'answer' => 'Yes. Our imitation jewellery is crafted with skin-friendly, nickel-free and lead-free alloys and smooth back finishes designed for comfortable wedding and all-day festive wear.',
        ],
        [
            'question' => 'How should I care for Kundan and American Diamond sets so they keep shining?',
            'answer' => 'Always apply perfume, hairspray, or lotion before wearing your jewellery. Avoid direct water contact, gently wipe with a soft dry cotton cloth after each use, and store separately in the cushioned zip pouch or box provided.',
        ],
        [
            'question' => 'Is Cash on Delivery (COD) and safe gift packaging included?',
            'answer' => 'Yes. Every jewellery piece ships in cushioned protective packaging with Cash on Delivery available across 19,000+ Indian pin codes.',
        ],
    ]);
@endphp
<script type="application/ld+json">
{!! json_encode($jewelListSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
<script type="application/ld+json">
{!! json_encode($jewelBreadcrumbsSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@if($jewelFaqSchema)
<script type="application/ld+json">
{!! json_encode($jewelFaqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endif
@endpush

@php
    $categoryVisuals = [
        'kundan-jewellery' => ['icon' => '👑', 'tagline' => 'Bridal & Royal Polki', 'accent' => 'from-amber-900/90 to-rose-950/95'],
        'american-diamond-necklace-set' => ['icon' => '💎', 'tagline' => 'Cocktail & CZ Sparkle', 'accent' => 'from-slate-900/90 to-indigo-950/95'],
        'ladies-necklace-set' => ['icon' => '✨', 'tagline' => 'Coordinated Festive Sets', 'accent' => 'from-rose-950/90 to-amber-950/95'],
        'ladies-earrings' => ['icon' => '🌙', 'tagline' => 'Jhumkas & Chandbalis', 'accent' => 'from-stone-900/90 to-amber-950/95'],
        'ladies-mangalsutra' => ['icon' => '🖤', 'tagline' => 'Modern & Heritage Gold', 'accent' => 'from-zinc-900/90 to-amber-950/95'],
        'ladies-necklace' => ['icon' => '🪷', 'tagline' => 'Statement Single Strands', 'accent' => 'from-amber-950/90 to-stone-950/95'],
        'ladies-choker-set' => ['icon' => '🎀', 'tagline' => 'Regal Bridal Collars', 'accent' => 'from-rose-950/90 to-stone-950/95'],
        'ladies-bangles' => ['icon' => '⭕', 'tagline' => 'Kadas & Chooda Sets', 'accent' => 'from-amber-900/90 to-stone-900/95'],
        'ladies-finger-ring' => ['icon' => '💍', 'tagline' => 'Adjustable Cocktail Rings', 'accent' => 'from-slate-900/90 to-rose-950/95'],
        'ladies-pendant-set' => ['icon' => '🌸', 'tagline' => 'Everyday Elegance', 'accent' => 'from-stone-900/90 to-rose-950/95'],
        'ladies-neck-chain' => ['icon' => '⛓️', 'tagline' => 'Anti-Tarnish Daily Chains', 'accent' => 'from-amber-950/90 to-neutral-900/95'],
    ];
@endphp

@section('content')
@include('store.partials.quick-links')

<div class="min-h-screen bg-[#fcf9f4] text-[#1f171b]" x-data="{
    searchQuery: '',
    sortBy: 'featured',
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
                    $rawPrice = $prod->variants->first()?->price_rupees ?? $prod->price_rupees ?? 599;
                    $rawMrp = $prod->variants->first()?->mrp_rupees ?? $prod->mrp_rupees ?? 1299;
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
                    $rawPrice = $prod->variants->first()?->price_rupees ?? $prod->price_rupees ?? 599;
                    $rawMrp = $prod->variants->first()?->mrp_rupees ?? $prod->mrp_rupees ?? 1299;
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
                    $rawPrice = $prod->variants->first()?->price_rupees ?? $prod->price_rupees ?? 599;
                    $rawMrp = $prod->variants->first()?->mrp_rupees ?? $prod->mrp_rupees ?? 1299;
                    $calc = $store->calculateDiscountedPrice($rawPrice, $rawMrp);
                    $pDisc = $calc['discount_percentage'] ? ($calc['discount_percentage'] . '% OFF') : '';
                }
            @endphp
            '{{ $pCardKey }}': '{{ $pDisc }}',
        @endforeach
    },
    setProductVariant(cardKey, variantId, price, mrp, discount) {
        this.selectedVariants[cardKey] = variantId;
        this.selectedPrices[cardKey] = price;
        this.selectedMrps[cardKey] = mrp || '';
        this.selectedDiscounts[cardKey] = discount || '';
    }
}">

    {{-- ─── ADMIN PREVIEW BANNER (ONLY SHOWN WHEN HIDDEN FROM CUSTOMERS) ─── --}}
    @if(!empty($isAdminPreview))
        <div class="bg-amber-950 text-amber-50 border-b border-amber-500/40 px-4 py-2.5 text-xs">
            <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-400 text-slate-950 font-extrabold uppercase tracking-wider text-[10px]">
                        Admin Preview Only
                    </span>
                    <span>This Imitation Jewellery boutique section is currently <strong>HIDDEN from customers</strong> until you make it live.</span>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.ai-generator.index') }}"
                       class="px-3 py-1 rounded-md bg-white/10 hover:bg-white/20 text-amber-200 font-semibold transition-colors">
                        + Add Jewellery with AI
                    </a>
                    <a href="{{ route('admin.settings.index') }}"
                       class="px-3 py-1 rounded-md bg-amber-400 hover:bg-amber-300 text-slate-950 font-bold transition-colors">
                        Go to Store Settings &amp; Make Live &rarr;
                    </a>
                </div>
            </div>
        </div>
    @endif

    {{-- ─── HERO ATELIER SHOWCASE ─── --}}
    <section class="relative overflow-hidden bg-[#170c12] text-white border-b border-[#d4af37]/30">
        <!-- Subtle radial champagne & rose-gold light washes -->
        <div class="absolute inset-0 pointer-events-none opacity-80"
             style="background: radial-gradient(circle at 20% 25%, rgba(212, 175, 55, 0.18), transparent 48%), radial-gradient(circle at 85% 70%, rgba(164, 65, 92, 0.24), transparent 52%);"></div>
        <!-- Delicate corner filigree lines -->
        <div class="absolute inset-4 sm:inset-6 border border-[#d4af37]/20 pointer-events-none rounded-2xl"></div>

        <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 lg:py-20 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-center">
            <div class="lg:col-span-7 space-y-5 text-center lg:text-left">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border border-[#d4af37]/50 bg-[#2a1621]/90 text-[#f5d88e] text-[11px] font-semibold uppercase tracking-[0.2em]">
                    <span>✨</span>
                    <span>Dhansree Zaveri Atelier &bull; Imitation Finery</span>
                </div>

                <h1 class="font-serif text-3xl sm:text-5xl lg:text-[54px] font-medium tracking-tight leading-[1.08] text-[#fffdf8]">
                    {{ !empty($isSubcat) && !empty($category) ? $category->name : 'Exquisite Kundan, AD & Bridal Imitation Jewellery' }}
                </h1>

                <p class="text-sm sm:text-base text-[#e6d7cb] leading-relaxed max-w-xl mx-auto lg:mx-0">
                    {{ (!empty($isSubcat) && !empty($category?->description))
                        ? $category->description
                        : 'Adorn every wedding, sangeet, and festive celebration with handcrafted artificial Kundan chokers, sparkling American Diamond necklace sets, jhumkas, mangalsutras & bangles plated in rich 24K matte & rose-gold.' }}
                </p>

                <div class="flex flex-wrap items-center justify-center lg:justify-start gap-3 pt-1">
                    <a href="#jewellery-catalog"
                       class="inline-flex items-center gap-2 px-7 py-3.5 rounded-md text-[#180d14] text-xs font-extrabold uppercase tracking-[0.16em] shadow-xl transition-all hover:-translate-y-0.5"
                       style="background: linear-gradient(135deg, #fce39d 0%, #d4af37 55%, #b58927 100%);">
                        <span>Explore Jewellery</span>
                        <span>&darr;</span>
                    </a>
                    <a href="{{ url('/jewellery/kundan-jewellery') }}"
                       class="inline-flex items-center gap-2 px-5 py-3.5 rounded-md border border-[#d4af37]/45 bg-white/5 hover:bg-white/10 text-[#f5d88e] text-xs font-semibold uppercase tracking-[0.14em] transition-colors">
                        <span>👑 Kundan Bridal</span>
                    </a>
                    <a href="{{ url('/jewellery/american-diamond-necklace-set') }}"
                       class="inline-flex items-center gap-2 px-5 py-3.5 rounded-md border border-[#d4af37]/45 bg-white/5 hover:bg-white/10 text-[#f5d88e] text-xs font-semibold uppercase tracking-[0.14em] transition-colors">
                        <span>💎 AD Sets</span>
                    </a>
                </div>

                <p class="text-[11px] text-[#cbb7a6] pt-1">
                    Note: All pieces are artisanal <strong class="text-[#f5d88e]">artificial / imitation jewellery</strong> crafted from skin-friendly alloy &amp; decorative plating (zero real gold).
                </p>
            </div>

            <!-- Right Editorial Category Collage -->
            <div class="lg:col-span-5 grid grid-cols-2 gap-3 sm:gap-4">
                @php
                    $heroSpotlightSubs = $subcategories->take(4);
                @endphp
                @foreach($heroSpotlightSubs as $hIdx => $hSub)
                    @php
                        $vis = $categoryVisuals[$hSub->slug] ?? ['icon' => '✨', 'tagline' => 'Signature Imitation Design', 'accent' => 'from-amber-950/90 to-stone-950/95'];
                    @endphp
                    <a href="{{ url('/jewellery/' . $hSub->slug) }}"
                       class="group relative rounded-xl border border-[#d4af37]/30 bg-gradient-to-br {{ $vis['accent'] }} p-4 sm:p-5 overflow-hidden hover:border-[#f5d88e] transition-all hover:-translate-y-0.5 shadow-lg">
                        <div class="flex items-start justify-between">
                            <span class="text-2xl">{{ $vis['icon'] }}</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#f5d88e]/80 group-hover:text-[#f5d88e]">
                                Explore &rarr;
                            </span>
                        </div>
                        <div class="mt-5">
                            <div class="font-serif text-base sm:text-lg font-medium text-white leading-snug">
                                {{ $hSub->name }}
                            </div>
                            <div class="text-[11px] text-[#dfc9b5] mt-0.5">
                                {{ $vis['tagline'] }}
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── TRUST & QUALITY STRIP ─── --}}
    <div class="bg-white border-b border-[#e8d9c0] py-3.5 shadow-2xs overflow-x-auto" style="scrollbar-width: none;">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between gap-6 text-xs sm:text-sm font-semibold text-[#2d1e24] whitespace-nowrap min-w-max mx-auto">
                <div class="flex items-center gap-2"><span class="text-[#b58927]">✨</span><span>Nickel-Free &amp; Skin-Friendly Alloy</span></div>
                <div class="text-[#d4af37]/60">&bull;</div>
                <div class="flex items-center gap-2"><span class="text-[#b58927]">👑</span><span>24K Gold &amp; Rose-Gold Plating</span></div>
                <div class="text-[#d4af37]/60">&bull;</div>
                <div class="flex items-center gap-2"><span class="text-[#b58927]">💎</span><span>Kundan, AD &amp; Faux Pearl Work</span></div>
                <div class="text-[#d4af37]/60">&bull;</div>
                <div class="flex items-center gap-2"><span class="text-[#b58927]">🎁</span><span>Cushioned Keepsake Gift Box</span></div>
                <div class="text-[#d4af37]/60">&bull;</div>
                <div class="flex items-center gap-2"><span class="text-[#b58927]">🚚</span><span>Pan-India Express Shipping &amp; COD</span></div>
            </div>
        </div>
    </div>

    {{-- ─── BROWSE BY JEWELLERY CATEGORY RIBBON ─── --}}
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 sm:pt-10">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <span class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#9b6b19]">Shop By Jewellery Style</span>
                <h2 class="font-serif text-xl sm:text-2xl text-[#1c1419]">Curated Imitation Collections</h2>
            </div>
            @if(!empty($isSubcat))
                <a href="{{ url('/jewellery') }}"
                   class="text-xs font-bold uppercase tracking-wider text-[#7a1d35] hover:underline">
                    &larr; View All Jewellery ({{ $allProductsCount ?? 0 }})
                </a>
            @endif
        </div>

        <div class="flex items-center gap-2 overflow-x-auto pb-2" style="scrollbar-width: thin;">
            <a href="{{ url('/jewellery') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-bold border transition-all whitespace-nowrap shrink-0 {{ empty($isSubcat) ? 'bg-[#1c1419] text-[#f5d88e] border-[#1c1419] shadow-xs' : 'bg-white text-[#2f2328] border-[#e4d3b6] hover:border-[#b58927]' }}">
                <span>✨ All Jewellery</span>
                <span class="text-[10px] opacity-80">({{ $allProductsCount ?? 0 }})</span>
            </a>
            @foreach($subcategories as $sub)
                @php
                    $vis = $categoryVisuals[$sub->slug] ?? ['icon' => '✨'];
                    $isActiveSub = !empty($isSubcat) && $category && $category->slug === $sub->slug;
                    $cnt = $categoryCounts[$sub->slug] ?? 0;
                @endphp
                <a href="{{ url('/jewellery/' . $sub->slug) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-semibold border transition-all whitespace-nowrap shrink-0 {{ $isActiveSub ? 'bg-[#1c1419] text-[#f5d88e] border-[#1c1419] shadow-xs' : 'bg-white text-[#2f2328] border-[#e4d3b6] hover:border-[#b58927] hover:bg-[#fffaf0]' }}">
                    <span>{{ $vis['icon'] }}</span>
                    <span>{{ $sub->name }}</span>
                    @if($cnt > 0)
                        <span class="text-[10px] opacity-75">({{ $cnt }})</span>
                    @endif
                </a>
            @endforeach
        </div>
    </section>

    {{-- ─── MAIN PRODUCT CATALOGUE GRID ─── --}}
    <section id="jewellery-catalog" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-[#e8d9c0]">
            <div>
                <h2 class="font-serif text-2xl sm:text-3xl text-[#1c1419]">
                    {{ !empty($isSubcat) && !empty($category) ? $category->name : 'All Imitation Jewellery Designs' }}
                </h2>
                <p class="text-xs sm:text-sm text-[#63565b] mt-1">
                    Showing {{ isset($productCards) ? $productCards->count() : $products->count() }} crafted imitation design(s)
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <div class="relative">
                    <input type="text" x-model="searchQuery" placeholder="Search Kundan, AD, Jhumka..."
                           class="pl-3.5 pr-8 py-2 rounded-xl border border-[#e0cea9] bg-white text-xs text-[#1c1419] focus:border-[#b58927] focus:outline-none w-52 sm:w-64 shadow-2xs">
                    <button type="button" x-show="searchQuery" @click="searchQuery = ''"
                            class="absolute right-2.5 top-2 text-xs text-slate-400 hover:text-slate-700 font-bold">&times;</button>
                </div>
            </div>
        </div>

        @if(($productCards ?? $products)->isEmpty())
            <div class="my-10 rounded-2xl border border-dashed border-[#d4af37]/60 bg-white p-8 sm:p-12 text-center max-w-2xl mx-auto space-y-4 shadow-2xs">
                <div class="text-4xl">👑💎</div>
                <h3 class="font-serif text-2xl text-[#1c1419]">
                    {{ !empty($isSubcat) && !empty($category) ? ($category->name . ' — Fresh Designs Arriving Soon') : 'New Artificial Jewellery Designs Launching Soon' }}
                </h3>
                <p class="text-xs sm:text-sm text-[#63565b] max-w-md mx-auto">
                    We are curating artisanal Kundan sets, American Diamond necklaces, bridal chokers, jhumkas, bangles &amp; mangalsutras for this showcase.
                </p>
                <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                    @if(!empty($isSubcat))
                        <a href="{{ url('/jewellery') }}"
                           class="px-5 py-2.5 rounded-lg bg-[#1c1419] text-[#f5d88e] text-xs font-bold uppercase tracking-wider">
                            Browse All Jewellery
                        </a>
                    @endif
                    @if(auth('admin')->check())
                        <a href="{{ route('admin.ai-generator.index') }}"
                           class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold uppercase tracking-wider shadow-xs">
                            ✨ Generate Jewellery Listing via AI
                        </a>
                    @endif
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-7 py-8">
                @foreach($productCards ?? $products as $product)
                    @php
                        $isCard = $product instanceof \App\Support\Catalog\ProductListingCard;
                        $baseProd = $isCard ? $product->product : $product;
                        $cardKey = $isCard ? ($product->id . '-' . \Illuminate\Support\Str::slug($product->colorName ?? 'var')) : (string) $product->id;
                        $primaryImgUrl = $isCard ? $product->primary_image_url : ($product->images->first()?->url ?? '');
                        $primaryImgAlt = $isCard ? $product->name : ($product->images->first()?->alt_text ?: $product->name);
                        $productUrl = $isCard ? $product->url : url('/product/' . $product->slug);
                        $productName = $product->name;
                        $shortDesc = $baseProd->short_description ?? '';
                        $defaultVariant = $isCard ? $product->firstVariant : $product->variants->first();
                        $variantsList = $isCard ? $product->variants : $product->variants->whereNull('archived_at');

                        if ($isCard) {
                            $cardPrice = $product->formatted_price;
                            $cardMrp = $product->formatted_mrp;
                            $cardDiscount = $product->discount_percentage ? ($product->discount_percentage . '% OFF') : '';
                            $cardDiscountPct = $product->discount_percentage;
                        } else {
                            $rawPrice = $defaultVariant?->price_rupees ?? $product->price_rupees ?? 599;
                            $rawMrp = $defaultVariant?->mrp_rupees ?? $product->mrp_rupees ?? 1299;
                            $calc = $store->calculateDiscountedPrice($rawPrice, $rawMrp);
                            $cardPrice = $calc['formatted_price'];
                            $cardMrp = $calc['formatted_mrp'];
                            $cardDiscount = $calc['discount_percentage'] ? ($calc['discount_percentage'] . '% OFF') : '';
                            $cardDiscountPct = $calc['discount_percentage'];
                        }
                        $catBadgeName = $baseProd->category?->name ?? 'Imitation Jewellery';
                        $searchBlob = strtolower($productName . ' ' . $catBadgeName . ' ' . $shortDesc . ' ' . ($isCard ? ($product->colorName ?? '') : ''));
                    @endphp

                    <div x-show="!searchQuery.trim() || {{ \Illuminate\Support\Js::from($searchBlob) }}.includes(searchQuery.trim().toLowerCase())"
                         class="bg-white rounded-2xl overflow-hidden border border-[#e7d6b9] hover:border-[#b58927] shadow-xs hover:shadow-xl transition-all duration-300 flex flex-col group">
                        <a href="{{ $productUrl }}"
                           class="block relative {{ ($isCard && $product->isSquareCard()) ? 'aspect-square' : 'aspect-[4/5]' }} overflow-hidden bg-[#f7f1e7]">
                            @if($primaryImgUrl)
                                <img src="{{ $primaryImgUrl }}"
                                     alt="{{ $primaryImgAlt }}"
                                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700"
                                     loading="lazy">
                            @endif

                            <div class="absolute top-3 inset-x-3 flex items-center justify-between pointer-events-none z-10">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-[#180d14]/90 text-[#f5d88e] text-[10px] font-bold border border-[#d4af37]/40 backdrop-blur-xs">
                                    <span>✨</span>
                                    <span>{{ $catBadgeName }}</span>
                                </span>
                                @if(!empty($cardDiscountPct))
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-white/95 text-[#7a1d35] text-[10px] font-extrabold shadow-xs">
                                        {{ $cardDiscountPct }}% OFF
                                    </span>
                                @endif
                            </div>

                            @if($isCard && !empty($product->colorName))
                                <div class="absolute bottom-2.5 left-2.5 z-10 pointer-events-none">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/95 text-[#1c1419] text-[11px] font-bold border border-[#e0cea9] shadow-sm">
                                        {{ $product->colorName }}
                                    </span>
                                </div>
                            @endif
                        </a>

                        <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between space-y-3.5">
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="text-[#b58927] font-bold">★★★★★ <span class="text-[#5e5156] font-semibold">(4.9)</span></span>
                                    <span class="font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200/70">In Stock</span>
                                </div>
                                <h3 class="font-serif text-base sm:text-lg font-medium text-[#1c1419] group-hover:text-[#7a1d35] transition-colors line-clamp-2 leading-snug">
                                    <a href="{{ $productUrl }}">{{ $productName }}</a>
                                </h3>
                                @if($shortDesc)
                                    <p class="text-xs text-[#6a5c61] line-clamp-2 leading-relaxed">{{ $shortDesc }}</p>
                                @endif
                            </div>

                            <div class="space-y-3 pt-2 border-t border-[#f0e5d2]">
                                @if($variantsList->count() > 1)
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @foreach($variantsList as $vItem)
                                            @php
                                                $vLabel = $vItem->size_option ?: $vItem->display_option_label ?: 'Standard';
                                                $vCalc = $store->calculateDiscountedPrice($vItem->price_rupees, $vItem->mrp_rupees);
                                            @endphp
                                            <button type="button"
                                                    @click="setProductVariant('{{ $cardKey }}', '{{ $vItem->id }}', '{{ $vCalc['formatted_price'] }}', '{{ $vCalc['formatted_mrp'] ?? '' }}', '{{ $vCalc['discount_percentage'] ? ($vCalc['discount_percentage'] . '% OFF') : '' }}')"
                                                    :class="selectedVariants['{{ $cardKey }}'] == '{{ $vItem->id }}' ? 'bg-[#1c1419] text-[#f5d88e] border-[#1c1419]' : 'bg-[#faf6ee] text-[#3a2c31] border-[#e4d3b6] hover:border-[#b58927]'"
                                                    class="px-2.5 py-1 rounded-md border text-[11px] font-semibold transition-colors">
                                                {{ $vLabel }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="flex items-baseline gap-2">
                                    <span class="text-xl font-bold text-[#7a1d35]" x-text="selectedPrices['{{ $cardKey }}']">{{ $cardPrice }}</span>
                                    <span class="text-xs text-[#948a81] line-through" x-show="selectedMrps['{{ $cardKey }}']" x-text="selectedMrps['{{ $cardKey }}']">{{ $cardMrp }}</span>
                                    <span class="text-[11px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded" x-show="selectedDiscounts['{{ $cardKey }}']" x-text="selectedDiscounts['{{ $cardKey }}']">{{ $cardDiscount }}</span>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button"
                                            @click="addToCart(selectedVariants['{{ $cardKey }}'], 1)"
                                            class="w-full py-2.5 rounded-lg border border-[#1c1419] text-[#1c1419] hover:bg-[#faf6ee] text-xs font-bold uppercase tracking-wider transition-colors">
                                        + Bag
                                    </button>
                                    <button type="button"
                                            @click="buyNow(selectedVariants['{{ $cardKey }}'], 1)"
                                            class="w-full py-2.5 rounded-lg bg-[#1c1419] hover:bg-[#7a1d35] text-[#f5d88e] hover:text-white text-xs font-bold uppercase tracking-wider transition-colors">
                                        Buy Now
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- ─── ALL JEWELLERY CATEGORIES BOUTIQUE SHOWCASE ─── --}}
    <section class="bg-[#f4ece0]/70 border-y border-[#e7d6b9] py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="text-center space-y-1.5">
                <span class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#9b6b19]">Complete Jewellery Wardrobe</span>
                <h2 class="font-serif text-2xl sm:text-3xl text-[#1c1419]">Every Imitation Style Under One Roof</h2>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3.5 sm:gap-4">
                @foreach($subcategories as $sub)
                    @php
                        $vis = $categoryVisuals[$sub->slug] ?? ['icon' => '✨', 'tagline' => 'Crafted Imitation Finery'];
                        $cnt = $categoryCounts[$sub->slug] ?? 0;
                    @endphp
                    <a href="{{ url('/jewellery/' . $sub->slug) }}"
                       class="group rounded-xl bg-white border border-[#e7d6b9] hover:border-[#b58927] p-4 shadow-2xs hover:shadow-md transition-all flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-[#1c1419] text-[#f5d88e] flex items-center justify-center text-xl shrink-0 group-hover:scale-105 transition-transform">
                            {{ $vis['icon'] }}
                        </div>
                        <div class="min-w-0">
                            <div class="font-serif text-sm sm:text-base font-semibold text-[#1c1419] truncate group-hover:text-[#7a1d35]">
                                {{ $sub->name }}
                            </div>
                            <div class="text-[11px] text-[#7a6b70] truncate">
                                {{ $vis['tagline'] }}{{ $cnt > 0 ? " • {$cnt} designs" : '' }}
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ─── IMITATION JEWELLERY CARE GUIDE ─── --}}
    <section class="py-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col md:flex-row items-center justify-between gap-6 p-6 sm:p-8 rounded-2xl bg-white border border-[#e7d6b9] shadow-xs">
            <div class="space-y-1 text-center md:text-left">
                <span class="text-xs font-bold uppercase tracking-wider text-[#9b6b19]">Shine Preservation Guide</span>
                <h3 class="font-serif text-xl sm:text-2xl text-[#1c1419]">Imitation Jewellery Care Tips</h3>
                <p class="text-xs sm:text-sm text-[#6a5c61]">Keep your Kundan, AD, and gold-plated pieces glowing across dozens of celebrations.</p>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                <div class="p-3 rounded-xl bg-[#fcf9f4] border border-[#ebd9bc]">
                    <div class="text-xl">🌸</div>
                    <div class="text-xs font-bold text-[#1c1419] mt-1">Wear Last</div>
                    <div class="text-[10px] text-[#6a5c61]">After perfume &amp; makeup</div>
                </div>
                <div class="p-3 rounded-xl bg-[#fcf9f4] border border-[#ebd9bc]">
                    <div class="text-xl">💧</div>
                    <div class="text-xs font-bold text-[#1c1419] mt-1">Keep Dry</div>
                    <div class="text-[10px] text-[#6a5c61]">Avoid water &amp; sweat</div>
                </div>
                <div class="p-3 rounded-xl bg-[#fcf9f4] border border-[#ebd9bc]">
                    <div class="text-xl">🧻</div>
                    <div class="text-xs font-bold text-[#1c1419] mt-1">Wipe Gently</div>
                    <div class="text-[10px] text-[#6a5c61]">Use soft dry cotton</div>
                </div>
                <div class="p-3 rounded-xl bg-[#fcf9f4] border border-[#ebd9bc]">
                    <div class="text-xl">🎁</div>
                    <div class="text-xs font-bold text-[#1c1419] mt-1">Zip Storage</div>
                    <div class="text-[10px] text-[#6a5c61]">In airtight box/pouch</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ─── FREQUENTLY ASKED QUESTIONS ─── --}}
    <section class="py-10 sm:py-12 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="text-center space-y-1.5">
            <span class="text-xs font-bold uppercase tracking-widest text-[#9b6b19]">Help &amp; Questions</span>
            <h2 class="font-serif text-2xl sm:text-3xl text-[#1c1419]">Frequently Asked Questions</h2>
        </div>

        <div class="space-y-3" x-data="{ openFaq: null }">
            <div class="bg-white rounded-xl border border-[#e7d6b9] p-4 cursor-pointer" @click="openFaq = openFaq === 1 ? null : 1">
                <div class="flex items-center justify-between font-semibold text-sm text-[#1c1419]">
                    <span>Is this real gold jewellery or artificial imitation jewellery?</span>
                    <span class="text-[#9b6b19] text-lg" x-text="openFaq === 1 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 1" x-collapse class="mt-2 text-xs sm:text-sm text-[#5e5156] pt-2 border-t border-[#f0e5d2]">
                    All pieces in the Dhansree Zaveri Atelier are handcrafted imitation/artificial jewellery crafted on brass or copper alloy with 24K matte gold, antique gold, rose-gold, or rhodium plating and hand-set Kundan, Polki, or American Diamond stones.
                </div>
            </div>
            <div class="bg-white rounded-xl border border-[#e7d6b9] p-4 cursor-pointer" @click="openFaq = openFaq === 2 ? null : 2">
                <div class="flex items-center justify-between font-semibold text-sm text-[#1c1419]">
                    <span>Is the plating skin-friendly and safe for all-day wedding wear?</span>
                    <span class="text-[#9b6b19] text-lg" x-text="openFaq === 2 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 2" x-collapse class="mt-2 text-xs sm:text-sm text-[#5e5156] pt-2 border-t border-[#f0e5d2]">
                    Yes. Every necklace set, choker, earring, mangalsutra, bangle, and ring uses nickel-free alloy with smooth back finishing for irritation-free wear.
                </div>
            </div>
            <div class="bg-white rounded-xl border border-[#e7d6b9] p-4 cursor-pointer" @click="openFaq = openFaq === 3 ? null : 3">
                <div class="flex items-center justify-between font-semibold text-sm text-[#1c1419]">
                    <span>Is Cash on Delivery (COD) available on Artificial Jewellery?</span>
                    <span class="text-[#9b6b19] text-lg" x-text="openFaq === 3 ? '−' : '+'">+</span>
                </div>
                <div x-show="openFaq === 3" x-collapse class="mt-2 text-xs sm:text-sm text-[#5e5156] pt-2 border-t border-[#f0e5d2]">
                    Yes! Cash on Delivery and express cushioned delivery are available across 19,000+ pin codes in India.
                </div>
            </div>
        </div>
    </section>

    @include('store.partials.explore-other-categories')
</div>
@endsection
