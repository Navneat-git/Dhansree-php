@extends('layouts.store')

@section('has_page_quick_links', '1')
@section('skip_bottom_narrative', '1')

@push('head')
@php
    $homeStoreSettings = $store ?? \App\Models\StoreSettings::current();
    $homePageSchema = \App\Support\Seo\SchemaBuilder::webPage(
        'WebPage',
        $seoTitle ?? 'Dhansree Trends — Ethnic Elegance Timeless You',
        url('/'),
        $seoDescription ?? null,
        $seoImage ?? null
    );
    $homeProductsListSchema = \App\Support\Seo\SchemaBuilder::itemList(
        'Featured Women Ethnic Wear & New Arrivals',
        collect($featuredProducts ?? [])->filter(function ($p) {
            if (method_exists($p, 'isBedsheet') && $p->isBedsheet()) return false;
            $s = strtolower(($p->slug ?? '') . ' ' . ($p->name ?? ''));
            return !str_contains($s, 'bedsheet');
        })->take(16),
        $homeStoreSettings
    );
@endphp
<script type="application/ld+json">
{!! json_encode($homePageSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@if($homeProductsListSchema)
<script type="application/ld+json">
{!! json_encode($homeProductsListSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endif
@endpush

@section('content')
@php
    $instagramBlock = $instagramBlock ?? null;
    $feedItems = $instagramFeed ?? collect();

    // Prepend approved real ProductVideos generated in Video Studio
    $realVideoItems = collect();
    try {
        $approvedVideos = \App\Models\ProductVideo::where('status', 'completed')
            ->approved()
            ->with(['product.defaultVariant', 'product.category'])
            ->whereHas('product', fn($q) => $q->where('status', \App\Enums\ProductStatus::ACTIVE))
            ->latest('id')
            ->take(10)
            ->get()
            ->filter(function ($v) {
                $slug = strtolower((string) ($v->product?->category?->slug ?? ''));
                return !in_array($slug, \App\Services\Storefront\CatalogBrowsingService::SMART_LIVING_SLUGS, true);
            });

        $realVideoItems = $approvedVideos->map(function ($v, $idx) {
            $item = new \App\Models\InstagramPost();
            $item->id = 'pv-' . $v->id;
            $item->type = 'reel';
            $item->caption = ($v->product?->name ?? $v->title) . ' • Exclusive Jaipur Motion Reel ✨';
            $item->media_url = $v->thumbnail_url ?: $v->product?->primary_image_url;
            $item->likes_count = 1850 + ($idx * 340);
            $item->views_count = (21 + ($idx * 4)) . '.6K';
            $item->tagged_product_id = $v->product_id;
            if ($v->product) {
                $item->setRelation('taggedProduct', $v->product);
            }
            $item->real_video_url = $v->video_url;
            $item->real_duration = $v->duration_seconds;
            return $item;
        });
    } catch (\Throwable $e) {
        $realVideoItems = collect();
    }

    if ($feedItems->isEmpty()) {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('instagram_posts')) {
                $feedItems = \App\Models\InstagramPost::visible()
                    ->with(['taggedProduct.defaultVariant'])
                    ->orderBy('position')
                    ->orderByDesc('id')
                    ->take(10)
                    ->get();
            }
        } catch (\Throwable $e) {
            $feedItems = collect();
        }
    }

    if ($realVideoItems->isNotEmpty()) {
        $feedItems = $realVideoItems->concat($feedItems)->unique('id')->take(10);
    }

    if ($feedItems->isEmpty()) {
        try {
            $fallbackProducts = \App\Models\Product::with(['defaultVariant', 'primaryImage'])
                ->where('status', \App\Enums\ProductStatus::ACTIVE)
                ->take(5)
                ->get();
            $feedItems = $fallbackProducts->map(function ($p, $idx) {
                $item = new \App\Models\InstagramPost();
                $item->id = $p->id;
                $item->type = 'reel';
                $item->caption = $p->name . ' • Trending Jaipur Look ✨';
                $item->media_url = $p->primary_image_url;
                $item->likes_count = 1450 + ($idx * 310);
                $item->views_count = (18 + ($idx * 3)) . '.5K';
                $item->tagged_product_id = $p->id;
                $item->setRelation('taggedProduct', $p);
                return $item;
            });
        } catch (\Throwable $e) {
            $feedItems = collect();
        }
    }

    $orderedBlocks = (!empty($homeBlocks) && $homeBlocks->isNotEmpty())
        ? $homeBlocks
        : collect([
            (object)['type' => 'PROMO_CAROUSEL', 'is_visible' => true],
            (object)['type' => 'STORY_RAIL', 'is_visible' => true, 'homeBlockItems' => collect()],
            (object)['type' => 'FEATURES', 'is_visible' => true, 'homeBlockItems' => collect()],
            (object)['type' => 'PRODUCT_RAIL', 'is_visible' => true, 'heading' => $featuredBlock?->heading, 'eyebrow' => $featuredBlock?->eyebrow, 'primary_path' => $featuredBlock?->primary_path, 'primary_label' => $featuredBlock?->primary_label],
            (object)['type' => 'CRAFT_GRID', 'is_visible' => true, 'homeBlockItems' => collect()],
            (object)['type' => 'BEDSHEETS_SPOTLIGHT', 'is_visible' => true],
            (object)['type' => 'JEWELLERY_SPOTLIGHT', 'is_visible' => true],
            (object)['type' => 'INSTAGRAM', 'is_visible' => true, 'heading' => $instagramBlock?->heading, 'eyebrow' => $instagramBlock?->eyebrow, 'body' => $instagramBlock?->body, 'primary_label' => $instagramBlock?->primary_label, 'primary_path' => $instagramBlock?->primary_path],
            (object)['type' => 'OCCASION_GRID', 'is_visible' => true, 'homeBlockItems' => collect()],
            (object)['type' => 'REVIEWS_GRID', 'is_visible' => true, 'homeBlockItems' => collect()],
            (object)['type' => 'NEWSLETTER', 'is_visible' => true],
        ]);

    $firstVisibleBlock = $orderedBlocks->first(fn($b) => (bool) ($b->is_visible ?? false));
    $firstBlockType = $firstVisibleBlock
        ? (is_string($firstVisibleBlock->type) ? $firstVisibleBlock->type : ($firstVisibleBlock->type->value ?? (string) $firstVisibleBlock->type))
        : null;
    $carouselHasTitle = !empty($banners) && $banners->contains(fn($b) => trim((string) ($b->title ?? '')) !== '');
    $topBlockProvidesH1 = ($firstBlockType === 'HERO') || ($firstBlockType === 'PROMO_CAROUSEL' && $carouselHasTitle);
    $primaryH1Rendered = !$topBlockProvidesH1;

    $catFallbackMap = $categoryImageMap ?? [];
    $tabDefs = !empty($homeTabDefs) ? $homeTabDefs : ['ALL' => 'All New Arrivals'];
    $tabCollections = !empty($homeTabCollections) ? $homeTabCollections : ['ALL' => collect($featuredProducts ?? [])];
@endphp

@if(!$topBlockProvidesH1)
    <h1 class="sr-only">Dhansree Trends — Ethnic Elegance Timeless You | Handcrafted Women's Ethnic Wear &amp; Jaipuri Bedsheets</h1>
@endif

<style>
    .ds-gutter {
        padding-left: clamp(16px, 2.8vw, 48px);
        padding-right: clamp(16px, 2.8vw, 48px);
    }
    .ds-section-pad {
        padding-top: clamp(36px, 4.5vw, 68px);
        padding-bottom: clamp(36px, 4.5vw, 68px);
    }
    .ds-hero-stage {
        aspect-ratio: 4 / 5;
        width: 100%;
    }
    @media (min-width: 640px) {
        .ds-hero-stage {
            aspect-ratio: 3 / 1;
            max-height: 760px;
        }
    }
    .ds-story-ring {
        background: linear-gradient(135deg, #c99c58, #7b2230);
        padding: 3px;
    }
    .ds-product-quick {
        transform: translateY(115%);
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .ds-product-card:hover .ds-product-quick {
        transform: translateY(0);
    }
    .scrollbar-none {
        scrollbar-width: none;
        -ms-overflow-style: none;
    }
    .scrollbar-none::-webkit-scrollbar {
        display: none;
    }
</style>

@foreach($orderedBlocks as $block)
    @php
        $blockType = is_string($block->type) ? $block->type : ($block->type->value ?? (string) $block->type);
    @endphp

    @if(!($block->is_visible ?? false))
        @continue
    @endif

    {{-- ================================================================= --}}
    {{-- 1. PROMO_CAROUSEL — Full-Bleed Editorial Hero Banner Carousel      --}}
    {{-- ================================================================= --}}
    @if($blockType === 'PROMO_CAROUSEL')
        @if(!empty($banners) && $banners->isNotEmpty())
            <section class="relative w-full overflow-hidden bg-[#231d19] border-b border-light-gold/50"
                     x-data="{
                         active: 0,
                         total: {{ $banners->count() }},
                         timer: null,
                         start() { if (this.total > 1) { this.stop(); this.timer = setInterval(() => this.next(), 6500); } },
                         stop() { if (this.timer) { clearInterval(this.timer); this.timer = null; } },
                         next() { this.active = (this.active + 1) % this.total; },
                         prev() { this.active = (this.active - 1 + this.total) % this.total; }
                     }"
                     x-init="start()"
                     @mouseenter="stop()"
                     @mouseleave="start()">

                <div class="relative w-full ds-hero-stage overflow-hidden">
                    @php
                        $storeSettings = $store ?? \App\Models\StoreSettings::current();
                    @endphp
                    @foreach($banners as $idx => $b)
                        @php
                            $light = ($b->word_mode === 'LIGHT_ON_PICTURE');
                            $veiled = ($b->word_mode === 'ON_LIGHTENED');
                            $bTitle = $storeSettings ? $storeSettings->formatAnnouncementMessage($b->title) : $b->title;
                            $bEyebrow = $storeSettings ? $storeSettings->formatAnnouncementMessage($b->eyebrow) : $b->eyebrow;
                            $bSubtitle = $storeSettings ? $storeSettings->formatAnnouncementMessage($b->subtitle) : $b->subtitle;
                            $hasWords = !empty($bTitle) || !empty($bEyebrow) || !empty($bSubtitle);
                            $bannerHeadingTag = !$primaryH1Rendered ? 'h1' : 'h2';
                            if ($hasWords && !empty($bTitle)) {
                                $primaryH1Rendered = true;
                            }
                        @endphp
                        <div x-show="active === {{ $idx }}"
                             x-transition:enter="transition ease-out duration-700"
                             x-transition:enter-start="opacity-0"
                             x-transition:enter-end="opacity-100"
                             x-transition:leave="transition ease-in duration-400"
                             x-transition:leave-start="opacity-100"
                             x-transition:leave-end="opacity-0"
                             class="absolute inset-0 w-full h-full">

                            @if($b->image_url)
                                <picture class="absolute inset-0 w-full h-full">
                                    @if($b->mobile_image_url)
                                        <source media="(max-width: 639px)" srcset="{{ $b->mobile_image_url }}">
                                    @endif
                                    <img src="{{ $b->image_url }}"
                                         alt="{{ $b->image_alt_text ?? ($bTitle ?: 'Dhansree™ Festive Collection') }}"
                                         class="w-full h-full object-cover object-center"
                                         loading="{{ $idx === 0 ? 'eager' : 'lazy' }}"
                                         fetchpriority="{{ $idx === 0 ? 'high' : 'auto' }}">
                                </picture>
                            @endif

                            @if($hasWords)
                                @if($veiled)
                                    <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-t sm:bg-gradient-to-r from-[#faf5ed]/92 via-[#faf5ed]/60 to-transparent pointer-events-none"></div>
                                @elseif($light)
                                    <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-t sm:bg-gradient-to-r from-[#16100d]/78 via-[#16100d]/35 to-transparent pointer-events-none"></div>
                                @else
                                    <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-t sm:bg-gradient-to-r from-[#faf5ed]/85 via-[#faf5ed]/40 to-transparent pointer-events-none"></div>
                                @endif

                                <div class="relative z-10 h-full flex items-end sm:items-center px-5 pb-10 sm:pb-0 sm:px-[clamp(24px,5.5vw,92px)]">
                                    <div class="max-w-lg lg:max-w-xl {{ $light ? 'text-white' : 'text-[#240a0e]' }} text-center sm:text-left mx-auto sm:mx-0">
                                        @if($bEyebrow)
                                            <span class="inline-block text-[9.5px] sm:text-[10px] lg:text-[11px] font-bold tracking-[0.2em] uppercase mb-1.5 sm:mb-2.5 {{ $light ? 'text-[#f0d095]' : 'text-maroon-800 bg-white/85 px-3 py-0.5 rounded-full border border-gold-400/50' }}">
                                                {{ $bEyebrow }}
                                            </span>
                                        @endif

                                        @if($bTitle)
                                            @php
                                                $renderedTitle = preg_match('/\*(.*?)\*/', $bTitle)
                                                    ? preg_replace('/\*(.*?)\*/', '<em class="italic font-semibold ' . ($light ? 'text-[#f6dfb3]' : 'text-maroon-800') . '">$1</em>', e($bTitle))
                                                    : e($bTitle);
                                            @endphp
                                            <{{ $bannerHeadingTag }} class="font-serif text-3xl sm:text-2xl md:text-4xl lg:text-5xl xl:text-[54px] font-medium leading-[1.06] mb-2.5 sm:mb-3">
                                                {!! $renderedTitle !!}
                                            </{{ $bannerHeadingTag }}>
                                        @endif

                                        @if($bSubtitle)
                                            <p class="hidden md:block text-xs lg:text-sm xl:text-[15px] leading-relaxed mb-4 lg:mb-6 max-w-md {{ $light ? 'text-white/90' : 'text-[#2e0b10]/85' }}">
                                                {{ $bSubtitle }}
                                            </p>
                                        @endif

                                        @if($b->link_path)
                                            <div class="flex flex-wrap items-center justify-center sm:justify-start gap-3">
                                                <a href="{{ url($b->link_path) }}"
                                                   class="inline-flex items-center gap-2 px-6 sm:px-7 py-3 sm:py-3.5 text-[11px] sm:text-xs font-bold tracking-[0.14em] uppercase transition-all shadow-lg {{ $light ? 'bg-white text-ink hover:bg-[#e9c785]' : 'bg-maroon-800 text-white hover:bg-maroon-900' }}">
                                                    <span>{{ $b->cta_label ?: 'Shop New Arrivals' }}</span>
                                                    <span aria-hidden="true">&rarr;</span>
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @elseif($b->link_path)
                                <a href="{{ url($b->link_path) }}" class="absolute inset-0 z-10" aria-label="{{ $b->image_alt_text ?? 'Explore Collection' }}"></a>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if($banners->count() > 1)
                    <button type="button" @click="prev()" aria-label="Previous banner"
                            class="hidden sm:flex absolute left-4 lg:left-6 top-1/2 -translate-y-1/2 z-20 size-11 rounded-full bg-white/88 hover:bg-white text-ink items-center justify-center shadow-lg transition-transform hover:scale-105 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
                    </button>
                    <button type="button" @click="next()" aria-label="Next banner"
                            class="hidden sm:flex absolute right-4 lg:right-6 top-1/2 -translate-y-1/2 z-20 size-11 rounded-full bg-white/88 hover:bg-white text-ink items-center justify-center shadow-lg transition-transform hover:scale-105 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
                    </button>
                    <div class="absolute bottom-4 sm:bottom-5 left-1/2 -translate-x-1/2 z-20 flex items-center gap-2">
                        @foreach($banners as $idx => $b)
                            <button type="button" @click="active = {{ $idx }}" aria-label="Slide {{ $idx + 1 }}"
                                    class="h-[3px] rounded-full transition-all cursor-pointer"
                                    :class="active === {{ $idx }} ? 'w-10 bg-white' : 'w-6 bg-white/45 hover:bg-white/75'"></button>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

    {{-- ================================================================= --}}
    {{-- 2. STORY_RAIL — Circular Category Stories (Aachho Style)           --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'STORY_RAIL')
        @php
            $storyItems = isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty()
                ? $block->homeBlockItems->sortBy('position')
                : collect([
                    (object)['label' => 'New Arrivals', 'link_path' => '/women-fashion', 'image_url' => $catFallbackMap['/women-fashion'] ?? null],
                    (object)['label' => 'Anarkali Suits', 'link_path' => '/anarkali-kurta-sets', 'image_url' => $catFallbackMap['/anarkali-kurta-sets'] ?? null],
                    (object)['label' => 'Farshi Suit Sets', 'link_path' => '/women-suit-set', 'image_url' => $catFallbackMap['/women-suit-set'] ?? null],
                    (object)['label' => 'Kurta Sets', 'link_path' => '/kurta-set', 'image_url' => $catFallbackMap['/kurta-set'] ?? null],
                    (object)['label' => 'Co-ord Sets', 'link_path' => '/women-two-piece-sets-co-ord', 'image_url' => $catFallbackMap['/women-two-piece-sets-co-ord'] ?? null],
                    (object)['label' => 'Jaipuri Bedsheets', 'link_path' => '/jaipuri-bedsheets', 'image_url' => asset('images/bedsheets/sanganeri_indigo.webp')],
                    ...(($store?->isJewelleryEnabled() ?? false)
                        ? [(object)['label' => 'Artificial Jewellery', 'link_path' => '/jewellery', 'image_url' => $catFallbackMap['/jewellery'] ?? null]]
                        : []),
                    (object)['label' => 'Watch Reels ✨', 'link_path' => '/instragram', 'image_url' => $catFallbackMap['/instragram'] ?? null],
                ]);
        @endphp
        <section class="w-full ds-gutter pt-7 sm:pt-10 pb-6 sm:pb-8 bg-[#fdfbf8]">
            @if(!empty($block->heading))
                <h2 class="sr-only">{{ $block->heading }}</h2>
            @endif
            <div class="flex items-start justify-start xl:justify-between gap-4 sm:gap-6 lg:gap-7 overflow-x-auto scrollbar-none py-1">
                @foreach($storyItems as $st)
                    @php
                        $stLink = $st->link_path ?: '/women-fashion';
                        $stImg = $st->image_url ?: ($catFallbackMap[$stLink] ?? ($featuredProducts->first()?->primary_image_url ?: asset('images/bedsheets/sanganeri_indigo.webp')));
                    @endphp
                    <a href="{{ url($stLink) }}" class="group flex-none w-[84px] sm:w-[106px] lg:w-[122px] flex flex-col items-center text-center gap-2.5">
                        <div class="w-[78px] h-[78px] sm:w-[98px] sm:h-[98px] lg:w-[114px] lg:h-[114px] rounded-full ds-story-ring transition-transform duration-300 group-hover:scale-105 shadow-xs">
                            <img src="{{ $stImg }}"
                                 alt="{{ $st->label }}"
                                 loading="lazy"
                                 class="w-full h-full rounded-full object-cover object-top border-[3px] border-[#fdfbf8]">
                        </div>
                        <span class="text-[11.5px] sm:text-[12.5px] font-medium text-[#191614] leading-tight group-hover:text-maroon-800 transition-colors">
                            {{ $st->label }}
                        </span>
                    </a>
                @endforeach
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 3. FEATURES — Luxury Brand Promise Strip                           --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'FEATURES')
        @php
            $uspItems = isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty()
                ? $block->homeBlockItems->sortBy('position')->take(4)
                : collect([
                    (object)['icon' => '🪡', 'label' => 'Pure 60×60 Jaipur Cotton', 'body' => 'Breathable skin-friendly handloom fabrics'],
                    (object)['icon' => '🚚', 'label' => 'Free Pan-India Shipping', 'body' => 'Express dispatch from Jaipur atelier'],
                    (object)['icon' => '💵', 'label' => 'COD & Secure Razorpay', 'body' => 'Pay via Cash on Delivery, UPI, or Card'],
                    (object)['icon' => '✨', 'label' => 'Easy 7-Day Exchanges', 'body' => 'Hassle-free sizing & dedicated WhatsApp help'],
                ]);
        @endphp
        <section class="w-full bg-white border-y border-[#ebe3d8] ds-gutter py-5">
            <h2 class="sr-only">{{ $block->heading ?: 'Why Shop With Dhansree' }}</h2>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                @foreach($uspItems as $u)
                    <div class="flex items-center sm:justify-center gap-3 sm:gap-3.5 text-left">
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-[#f6f1ea] text-maroon-800 flex items-center justify-center text-base sm:text-lg shrink-0">
                            {{ $u->icon ?: '✨' }}
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs sm:text-[13px] font-semibold text-[#191614] leading-snug">{{ $u->label }}</p>
                            @if(!empty($u->body))
                                <p class="text-[11px] text-[#655d56] leading-tight mt-0.5 line-clamp-2">{{ $u->body }}</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 4. PRODUCT_RAIL — Curated New Arrivals with Category Filter Tabs   --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'PRODUCT_RAIL')
        <!-- Featured Products Section -->
        <section id="new-arrivals"
                 class="w-full ds-gutter ds-section-pad bg-[#fdfbf8]"
                 x-data="{ activeTab: 'ALL' }">
            <div class="text-center mb-6 sm:mb-8">
                <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">
                    {{ $block->eyebrow ?: 'Fresh From Our Jaipur Atelier' }}
                </span>
                <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#191614] leading-tight">
                    {{ $block->heading ?: 'Curated New Arrivals' }}
                </h2>
            </div>

            <!-- Interactive Category Tabs -->
            <div class="flex items-center justify-start sm:justify-center gap-2 sm:gap-2.5 overflow-x-auto scrollbar-none pb-2 mb-6 sm:mb-8">
                @foreach($tabDefs as $tabKey => $tabLabel)
                    @if(isset($tabCollections[$tabKey]) && $tabCollections[$tabKey]->isNotEmpty())
                        <button type="button"
                                @click="activeTab = '{{ $tabKey }}'"
                                class="flex-none px-4 sm:px-5 py-2 rounded-full text-[11px] sm:text-xs font-semibold tracking-[0.06em] uppercase border transition-all cursor-pointer whitespace-nowrap"
                                :class="activeTab === '{{ $tabKey }}' ? 'bg-[#191614] text-white border-[#191614] shadow-xs' : 'bg-white text-[#655d56] border-[#ddd3c5] hover:border-[#191614] hover:text-[#191614]'">
                            {{ $tabLabel }}
                        </button>
                    @endif
                @endforeach
            </div>

            <!-- Product Grid per Tab -->
            @foreach($tabCollections as $tabKey => $cards)
                @if($cards->isNotEmpty())
                    <div x-show="activeTab === '{{ $tabKey }}'"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0"
                         x-transition:enter-end="opacity-100"
                         class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-3 sm:gap-5 xl:gap-6">
                        @foreach($cards as $product)
                            @php
                                $firstVariant = $product->firstVariant ?? $product->variants->whereNull('archived_at')->first();
                                $hasMultipleVariants = $product->hasMultipleVariants ?? ($product->variants->whereNull('archived_at')->count() > 1);
                                $prodVideo = $product->approved_video;
                                $secondImgUrl = $product->product->images
                                    ->first(fn($im) => $im->url && $im->url !== $product->primary_image_url)?->url;
                                $prodUrl = $product->url ?? url('/product/' . $product->slug);
                            @endphp
                            <article class="ds-product-card group flex flex-col justify-between bg-transparent"
                                     x-data="{ selectedVariantId: {{ $firstVariant?->id ?? 'null' }}, isHovered: false }"
                                     @mouseenter="isHovered = true; if ($refs.cardVideo) { $refs.cardVideo.play().catch(() => {}); }"
                                     @mouseleave="isHovered = false; if ($refs.cardVideo) { $refs.cardVideo.pause(); $refs.cardVideo.currentTime = 0; }">

                                <div>
                                    <!-- Product Image / Hover Swap / Hover Reel -->
                                    <div class="relative aspect-[3/4] rounded-[5px] overflow-hidden bg-[#efe9df]">
                                        <a href="{{ $prodUrl }}" class="block w-full h-full relative">
                                            <img src="{{ $product->primary_image_url }}"
                                                 alt="{{ $product->name }}"
                                                 loading="lazy"
                                                 class="w-full h-full object-cover object-top transition-transform duration-700 group-hover:scale-[1.03]">

                                            @if($secondImgUrl)
                                                <img src="{{ $secondImgUrl }}"
                                                     alt="{{ $product->name }} alternate view"
                                                     loading="lazy"
                                                     class="absolute inset-0 w-full h-full object-cover object-top opacity-0 group-hover:opacity-100 transition-all duration-500 group-hover:scale-[1.03]">
                                            @endif

                                            @if($prodVideo)
                                                <video x-ref="cardVideo"
                                                       x-show="isHovered"
                                                       playsinline
                                                       loop
                                                       muted
                                                       preload="none"
                                                       class="absolute inset-0 w-full h-full object-cover z-10">
                                                    @if($prodVideo->webm_url)
                                                        <source src="{{ $prodVideo->webm_url }}" type="video/webm">
                                                    @endif
                                                    <source src="{{ $prodVideo->video_url }}" type="video/mp4">
                                                </video>
                                            @endif
                                        </a>

                                        <!-- Top-Left Badge / Reel Trigger -->
                                        <div class="absolute top-2.5 left-2.5 z-20 flex flex-col gap-1.5 items-start">
                                            @if($product->discount_percentage)
                                                <span class="px-2 py-0.5 text-[10px] font-bold tracking-[0.06em] uppercase bg-white/92 text-maroon-800 rounded-[2px] shadow-2xs">
                                                    {{ $product->discount_percentage }}% OFF
                                                </span>
                                            @endif
                                            @if($prodVideo)
                                                <button type="button"
                                                        @click.stop.prevent="window.dhansreeOpenReel({
                                                            videoUrl: @js($prodVideo->video_url),
                                                            webmUrl: @js($prodVideo->webm_url ?? ''),
                                                            poster: @js($prodVideo->thumbnail_url ?? $product->primary_image_url),
                                                            productName: @js($product->name),
                                                            productUrl: @js($prodUrl),
                                                            price: @js($product->formatted_price),
                                                            mrp: @js($product->formatted_mrp ?? ''),
                                                            discount: @js($product->discount_percentage ? $product->discount_percentage . '% OFF' : ''),
                                                            isAi: {{ $prodVideo->isAiGenerated() ? 'true' : 'false' }},
                                                            variantId: {{ $firstVariant?->id ?? 'null' }}
                                                        })"
                                                        class="h-6 px-2 rounded-full bg-white/92 hover:bg-white text-maroon-800 text-[10px] font-bold flex items-center gap-1 shadow-xs border border-light-gold/70 cursor-pointer">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                                    <span>▶ Reel</span>
                                                </button>
                                            @endif
                                        </div>

                                        <!-- Top-Right Wishlist Button -->
                                        <button type="button"
                                                @click.stop.prevent="toggleWishlist({{ $product->id }})"
                                                class="absolute top-2.5 right-2.5 z-20 w-8 h-8 rounded-full bg-white/90 hover:bg-white flex items-center justify-center shadow-xs transition-transform hover:scale-105 cursor-pointer"
                                                :aria-label="isInWishlist({{ $product->id }}) ? 'Remove from wishlist' : 'Add to wishlist'">
                                            <svg class="w-4 h-4 transition-colors"
                                                 :class="isInWishlist({{ $product->id }}) ? 'fill-rose-600 text-rose-600' : 'text-[#191614]'"
                                                 viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"/>
                                            </svg>
                                        </button>

                                        <!-- Desktop Hover Quick-Add Bar with Sizes -->
                                        @if($firstVariant)
                                            <div class="hidden sm:block ds-product-quick absolute left-2 right-2 bottom-2 z-20 bg-white/95 backdrop-blur-md p-2 rounded-[4px] shadow-xl">
                                                @if($hasMultipleVariants)
                                                    <div class="flex flex-wrap justify-center gap-1 mb-1.5">
                                                        @foreach($product->variants->whereNull('archived_at')->take(5) as $v)
                                                            @php
                                                                $sizeOpt = $v->optionValues?->first(fn($ov) => strtolower($ov->option?->name ?? '') === 'size')
                                                                    ?? $v->optionValues?->first(fn($ov) => !in_array(strtolower($ov->option?->name ?? ''), ['color', 'colour']))
                                                                    ?? $v->optionValues?->first();
                                                                $sLabel = $sizeOpt?->value ?? $v->display_option_label ?? $v->title ?? 'Std';
                                                            @endphp
                                                            <button type="button"
                                                                    @click.stop.prevent="selectedVariantId = {{ $v->id }}"
                                                                    class="px-1.5 py-0.5 text-[10px] font-semibold border rounded-[2px] cursor-pointer transition-colors"
                                                                    :class="selectedVariantId === {{ $v->id }} ? 'bg-[#191614] text-white border-[#191614]' : 'border-[#dfd7cc] text-[#191614] hover:border-[#191614]'">
                                                                {{ $sLabel }}
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                <button type="button"
                                                        @click.stop.prevent="addToCart(selectedVariantId, 1)"
                                                        class="w-full py-1.5 bg-maroon-800 hover:bg-maroon-900 text-white text-[10.5px] font-bold tracking-[0.1em] uppercase rounded-[2px] transition-colors cursor-pointer">
                                                    + Quick Add to Bag
                                                </button>
                                            </div>
                                        @endif
                                    </div>

                                    <!-- Product Info -->
                                    <div class="pt-3 px-0.5">
                                        <p class="text-[10px] uppercase tracking-[0.08em] text-[#948a81] font-medium truncate mb-0.5">
                                            {{ $product->product->category?->name ?? ($product->brand ?? 'DHANSREE') }}
                                        </p>
                                        <h3 class="text-[13px] sm:text-[13.5px] font-medium text-[#191614] leading-snug line-clamp-2 min-h-[36px]">
                                            <a href="{{ $prodUrl }}" class="hover:text-maroon-800 transition-colors">{{ $product->name }}</a>
                                        </h3>
                                        <div class="flex items-baseline gap-2 mt-1.5 flex-wrap">
                                            <span class="text-sm font-bold text-[#191614]">{{ $product->formatted_price }}</span>
                                            @if($product->formatted_mrp)
                                                <del class="text-xs text-[#948a81]">{{ $product->formatted_mrp }}</del>
                                            @endif
                                            @if($product->discount_percentage)
                                                <span class="text-[11px] font-bold text-emerald-700">{{ $product->discount_percentage }}% OFF</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Mobile Compact Quick Add -->
                                @if($firstVariant)
                                    <div class="sm:hidden mt-2">
                                        <button type="button"
                                                @click="addToCart(selectedVariantId, 1)"
                                                class="w-full py-2 rounded-[4px] border border-maroon-800 text-maroon-800 text-[11px] font-bold uppercase tracking-wider hover:bg-maroon-800 hover:text-white transition-colors">
                                            + Quick Add
                                        </button>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            @endforeach

            @if($block->primary_label || $block->primary_path)
                <div class="text-center mt-8 sm:mt-10">
                    <a href="{{ url($block->primary_path ?: '/women-fashion') }}"
                       class="inline-flex items-center gap-2 px-7 py-3 border border-[#191614] text-[#191614] hover:bg-[#191614] hover:text-white text-xs font-bold uppercase tracking-[0.14em] transition-colors">
                        <span>{{ $block->primary_label ?: 'View All Collections' }}</span>
                        <span>&rarr;</span>
                    </a>
                </div>
            @endif
        </section>

    {{-- ================================================================= --}}
    {{-- 5. CRAFT_GRID — Shop By Iconic Print (4 Tall Editorial Portraits)  --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'CRAFT_GRID')
        @php
            $craftItems = isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty()
                ? $block->homeBlockItems->sortBy('position')
                : collect([
                    (object)['icon' => 'Handblock Heritage', 'label' => 'Sanganeri Indigo', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'image_url' => asset('images/bedsheets/sanganeri_indigo.webp')],
                    (object)['icon' => 'Earthy Dabu Craft', 'label' => 'Bagru Maroon', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'image_url' => asset('images/bedsheets/bagru_maroon.webp')],
                    (object)['icon' => 'Pink City Motifs', 'label' => 'Jaipur Floral Pink', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'image_url' => asset('images/bedsheets/jaipur_pink.webp')],
                    (object)['icon' => 'Royal Architecture', 'label' => 'Mughal Gold Boota', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'image_url' => asset('images/bedsheets/mughal_gold.webp')],
                ]);
        @endphp
        <section class="w-full bg-[#f6f1ea] ds-gutter ds-section-pad">
            <div class="flex flex-wrap items-end justify-between gap-4 mb-6 sm:mb-9">
                <div>
                    <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">
                        {{ $block->eyebrow ?: 'Rajasthani Heritage Craftsmanship' }}
                    </span>
                    <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#191614] leading-tight">
                        {{ $block->heading ?: 'Shop By Iconic Print' }}
                    </h2>
                </div>
                <a href="{{ url($block->primary_path ?: '/jaipuri-bedsheets') }}"
                   class="text-xs font-semibold tracking-[0.12em] uppercase border-b border-[#191614] pb-0.5 hover:text-maroon-800 hover:border-maroon-800 transition-colors">
                    {{ $block->primary_label ?: 'Explore Heritage Prints' }} &rarr;
                </a>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5">
                @foreach($craftItems as $craft)
                    <a href="{{ url($craft->link_path ?: '/jaipuri-bedsheets') }}"
                       class="group relative aspect-[3/4] rounded-[6px] overflow-hidden bg-[#2b221e] shadow-sm">
                        @if($craft->image_url)
                            <img src="{{ $craft->image_url }}"
                                 alt="{{ $craft->label }}"
                                 loading="lazy"
                                 class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
                        @endif
                        <div class="absolute inset-0 bg-gradient-to-t from-[#140e0b]/85 via-[#140e0b]/20 to-transparent flex flex-col justify-end p-4 sm:p-6 text-white">
                            @if(!empty($craft->icon))
                                <span class="text-[10px] font-semibold tracking-[0.16em] uppercase text-[#f0d095] mb-1">{{ $craft->icon }}</span>
                            @endif
                            <h3 class="font-serif text-xl sm:text-2xl lg:text-[27px] font-medium leading-tight mb-1.5">{{ $craft->label }}</h3>
                            <span class="text-[11px] font-semibold tracking-[0.12em] uppercase inline-flex items-center gap-1.5 group-hover:translate-x-1 transition-transform">
                                {{ $craft->body ?: 'Explore Print' }} &rarr;
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 6. BEDSHEETS_SPOTLIGHT — Full-Bleed 50/50 Bedsheets Spotlight     --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'BEDSHEETS_SPOTLIGHT')
        @php
            $spotImg = $block->image_url ?: asset('images/bedsheets/banner.webp');
            $spotMobImg = $block->mobile_image_url;
            $spotProducts = collect($bedsheetSpotlightProducts ?? [])->take(2);
            $spotStore = $store ?? \App\Models\StoreSettings::current();
        @endphp
        <section id="bedsheets-spotlight" class="w-full grid grid-cols-1 lg:grid-cols-[1.15fr_0.85fr] bg-[#f3ece2]">
            <div class="relative min-h-[280px] sm:min-h-[400px] lg:min-h-[520px] overflow-hidden">
                <picture class="block w-full h-full">
                    @if($spotMobImg)
                        <source media="(max-width: 639px)" srcset="{{ $spotMobImg }}">
                    @endif
                    <img src="{{ $spotImg }}"
                         alt="{{ $block->heading ?: 'Jaipuri Pure Cotton Bedsheets Collection' }}"
                         loading="lazy"
                         class="w-full h-full object-cover">
                </picture>
            </div>

            <div class="flex flex-col justify-center px-5 py-9 sm:px-10 lg:px-[clamp(32px,4.5vw,68px)] lg:py-12">
                <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">
                    {{ $block->eyebrow ?: 'Home & Living Atelier' }}
                </span>
                <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#191614] leading-[1.12]">
                    {{ $block->heading ?: 'Jaipuri Handcrafted Cotton Bedsheets' }}
                </h2>
                <p class="text-sm sm:text-[15px] text-[#655d56] leading-relaxed mt-3.5 mb-6 max-w-md">
                    {{ $block->body ?: 'Transform your sanctuary with extra-generous Super Jumbo (120×120 in) and King Size (100×108 in) 100% pure cotton weaves printed in traditional Sanganeri & Phookali motifs.' }}
                </p>

                @if($spotProducts->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-6">
                        @foreach($spotProducts as $bProd)
                            @php
                                $bVar = $bProd->variants->first();
                                $bRaw = $bVar?->price_rupees ?? $bProd->min_price_rupees ?? 1299;
                                $bMrp = $bVar?->mrp_rupees ?? $bProd->mrp_rupees ?? 1799;
                                $bCalc = $spotStore->calculateDiscountedPrice($bRaw, $bMrp);
                                $bThumb = $bProd->primary_image_url ?? asset('images/bedsheets/banner.webp');
                            @endphp
                            <a href="{{ $bProd->url ?? url('/product/' . $bProd->slug) }}"
                               class="flex items-center gap-3 bg-white p-2.5 rounded-[6px] border border-[#ebe3d8] hover:border-maroon-800 transition-colors shadow-2xs">
                                <img src="{{ $bThumb }}" alt="{{ $bProd->name }}" loading="lazy" class="w-13 h-13 rounded-[4px] object-cover shrink-0">
                                <div class="min-w-0">
                                    <p class="text-[11.5px] font-semibold text-[#191614] line-clamp-2 leading-tight">{{ $bProd->name }}</p>
                                    <p class="text-xs font-bold text-maroon-800 mt-1">
                                        {{ $bCalc['formatted_price'] }}
                                        @if(!empty($bCalc['formatted_mrp']))
                                            <span class="text-[11px] font-normal text-[#948a81] line-through ml-1">{{ $bCalc['formatted_mrp'] }}</span>
                                        @endif
                                    </p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif

                <a href="{{ url($block->primary_path ?: '/jaipuri-bedsheets') }}"
                   class="inline-flex items-center justify-center gap-2 px-7 py-3.5 bg-[#191614] hover:bg-maroon-800 text-white text-xs font-bold tracking-[0.14em] uppercase self-start transition-colors">
                    <span>{{ $block->primary_label ?: 'Shop All Bedsheets' }}</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 6B. JEWELLERY_SPOTLIGHT — Bridal & Imitation Jewellery Atelier    --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'JEWELLERY_SPOTLIGHT' && ($store?->isJewelleryEnabled() ?? false))
        @php
            $jewelSpotProducts = collect($jewellerySpotlightProducts ?? [])->take(2);
            $jewelStore = $store ?? \App\Models\StoreSettings::current();
            $jewelHeroImg = $block->image_url ?: ($jewelSpotProducts->first()?->primary_image_url);
        @endphp
        <section id="jewellery-spotlight" class="w-full grid grid-cols-1 lg:grid-cols-[0.95fr_1.05fr] bg-[#170c12] text-[#fcf9f4] border-y border-[#d4af37]/25">
            <div class="flex flex-col justify-center px-5 py-10 sm:px-10 lg:px-[clamp(32px,4.5vw,68px)] lg:py-14 order-2 lg:order-1">
                <span class="block text-[11px] font-semibold tracking-[0.22em] uppercase text-[#d4af37] mb-2">
                    {{ $block->eyebrow ?: 'Dhansree Zaveri • Imitation Jewellery' }}
                </span>
                <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#fcf9f4] leading-[1.12]">
                    {{ $block->heading ?: 'Kundan, AD & Bridal Imitation Jewellery' }}
                </h2>
                <p class="text-sm sm:text-[15px] text-[#e8dfd1]/85 leading-relaxed mt-3.5 mb-5 max-w-md">
                    {{ $block->body ?: 'Handcrafted nickel-free brass and alloy imitation jewellery — Kundan sets, American Diamond necklaces, bridal chokers, earrings, bangles & mangalsutras with skin-safe gold and rhodium finish.' }}
                </p>

                <div class="flex flex-wrap gap-2 mb-6">
                    <a href="{{ url('/jewellery/kundan-jewellery') }}" class="px-3 py-1.5 rounded-full border border-[#d4af37]/40 text-[11px] font-semibold text-[#f5d88e] hover:bg-[#d4af37] hover:text-[#170c12] transition-colors">Kundan Jewellery</a>
                    <a href="{{ url('/jewellery/american-diamond-necklace-set') }}" class="px-3 py-1.5 rounded-full border border-[#d4af37]/40 text-[11px] font-semibold text-[#f5d88e] hover:bg-[#d4af37] hover:text-[#170c12] transition-colors">American Diamond Sets</a>
                    <a href="{{ url('/jewellery/ladies-choker-set') }}" class="px-3 py-1.5 rounded-full border border-[#d4af37]/40 text-[11px] font-semibold text-[#f5d88e] hover:bg-[#d4af37] hover:text-[#170c12] transition-colors">Bridal Choker Sets</a>
                    <a href="{{ url('/jewellery/ladies-earrings') }}" class="px-3 py-1.5 rounded-full border border-[#d4af37]/40 text-[11px] font-semibold text-[#f5d88e] hover:bg-[#d4af37] hover:text-[#170c12] transition-colors">Statement Earrings</a>
                </div>

                @if($jewelSpotProducts->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-6">
                        @foreach($jewelSpotProducts as $jProd)
                            @php
                                $jVar = $jProd->variants->first();
                                $jRaw = $jVar?->price_rupees ?? $jProd->min_price_rupees ?? 999;
                                $jMrp = $jVar?->mrp_rupees ?? $jProd->mrp_rupees ?? 1799;
                                $jCalc = $jewelStore->calculateDiscountedPrice($jRaw, $jMrp);
                                $jThumb = $jProd->primary_image_url;
                            @endphp
                            <a href="{{ $jProd->url ?? url('/product/' . $jProd->slug) }}"
                               class="flex items-center gap-3 bg-[#24141d] p-2.5 rounded-[8px] border border-[#d4af37]/30 hover:border-[#f5d88e] transition-colors">
                                @if($jThumb)
                                    <img src="{{ $jThumb }}" alt="{{ $jProd->name }}" loading="lazy" class="w-13 h-13 rounded-[5px] object-cover shrink-0">
                                @else
                                    <div class="w-13 h-13 rounded-[5px] bg-[#311c28] flex items-center justify-center text-[#d4af37] text-lg shrink-0">✨</div>
                                @endif
                                <div class="min-w-0">
                                    <p class="text-[11.5px] font-semibold text-[#fcf9f4] line-clamp-2 leading-tight">{{ $jProd->name }}</p>
                                    <p class="text-xs font-bold text-[#f5d88e] mt-1">
                                        {{ $jCalc['formatted_price'] }}
                                        @if(!empty($jCalc['formatted_mrp']))
                                            <span class="text-[11px] font-normal text-[#c5b6a6] line-through ml-1">{{ $jCalc['formatted_mrp'] }}</span>
                                        @endif
                                    </p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif

                <a href="{{ url($block->primary_path ?: '/jewellery') }}"
                   class="inline-flex items-center justify-center gap-2 px-7 py-3.5 bg-[#d4af37] hover:bg-[#f5d88e] text-[#170c12] text-xs font-bold tracking-[0.14em] uppercase self-start transition-colors">
                    <span>{{ $block->primary_label ?: 'Explore Jewellery Boutique' }}</span>
                    <span>&rarr;</span>
                </a>
            </div>

            <div class="relative min-h-[280px] sm:min-h-[380px] lg:min-h-[500px] overflow-hidden order-1 lg:order-2 bg-gradient-to-br from-[#2a1521] via-[#1c1018] to-[#0f070c] flex items-center justify-center">
                @if($jewelHeroImg)
                    <img src="{{ $jewelHeroImg }}"
                         alt="{{ $block->heading ?: 'Dhansree Imitation Jewellery Collection' }}"
                         loading="lazy"
                         class="w-full h-full object-cover">
                @else
                    <div class="p-10 text-center max-w-md border border-[#d4af37]/30 rounded-2xl bg-[#170c12]/80 backdrop-blur-xs m-6">
                        <div class="text-4xl mb-3">👑</div>
                        <p class="font-serif text-2xl text-[#f5d88e]">Jaipur Zaveri Craft</p>
                        <p class="text-xs text-[#e8dfd1]/80 mt-2 leading-relaxed">Anti-tarnish imitation Kundan, American Diamond, Mangalsutra, Choker &amp; Bangle sets curated to pair seamlessly with your Dhansree ethnic outfits.</p>
                    </div>
                @endif
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 7. INSTAGRAM — Watch in Motion Video Reels (5-Column Vertical)     --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'INSTAGRAM')
        @if(!empty($feedItems) && $feedItems->isNotEmpty())
            <section id="watch-motion" class="w-full ds-gutter ds-section-pad bg-[#fdfbf8]">
                <div class="flex flex-wrap items-end justify-between gap-4 mb-6 sm:mb-9">
                    <div>
                        <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">
                            {{ $block->eyebrow ?: 'See The Drape & Flow Live' }}
                        </span>
                        <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#191614] leading-tight">
                            {{ $block->heading ?: 'Watch in Motion' }}
                        </h2>
                    </div>
                    <a href="{{ url($block->primary_path ?: '/instragram') }}"
                       class="text-xs font-semibold tracking-[0.12em] uppercase border-b border-[#191614] pb-0.5 hover:text-maroon-800 hover:border-maroon-800 transition-colors">
                        {{ $block->primary_label ?: 'View All Reels' }} &rarr;
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-5">
                    @foreach($feedItems->take(5) as $item)
                        @php
                            $taggedProd = $item->taggedProduct;
                            $hasRealVideo = !empty($item->real_video_url);
                            $reelProdUrl = $taggedProd ? ($taggedProd->url ?? url('/product/' . $taggedProd->slug)) : url($block->primary_path ?: '/instragram');
                            $reelTitle = $taggedProd?->name ?: ($item->caption ?: 'Jaipur Motion Look');
                            $reelVariant = $taggedProd?->defaultVariant ?? $taggedProd?->variants?->first();
                            $reelThumb = $item->display_media_url ?? $item->media_url ?? $taggedProd?->primary_image_url;
                        @endphp
                        @if($hasRealVideo)
                            <div class="group relative aspect-[9/16] rounded-[10px] overflow-hidden bg-[#171412] cursor-pointer shadow-sm"
                                 x-data="{ hoverPlay: false }"
                                 @mouseenter="hoverPlay = true; if ($refs.motionVid) { $refs.motionVid.play().catch(() => {}); }"
                                 @mouseleave="hoverPlay = false; if ($refs.motionVid) { $refs.motionVid.pause(); $refs.motionVid.currentTime = 0; }"
                                 @click="window.dhansreeOpenReel({
                                     videoUrl: @js($item->real_video_url),
                                     webmUrl: @js($taggedProd?->approved_video?->webm_url ?? ''),
                                     poster: @js($reelThumb),
                                     productName: @js($reelTitle),
                                     productUrl: @js($reelProdUrl),
                                     price: @js($taggedProd?->formatted_price ?? ''),
                                     mrp: @js($taggedProd?->formatted_mrp ?? ''),
                                     discount: @js($taggedProd?->discount_percentage ? $taggedProd->discount_percentage . '% OFF' : ''),
                                     isAi: {{ $taggedProd?->approved_video?->isAiGenerated() ? 'true' : 'false' }},
                                     variantId: {{ $reelVariant?->id ?? 'null' }}
                                 })">
                                <img src="{{ $reelThumb }}" alt="{{ $reelTitle }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover">
                                <video x-ref="motionVid"
                                       x-show="hoverPlay"
                                       playsinline loop muted preload="none"
                                       class="absolute inset-0 w-full h-full object-cover z-10">
                                    <source src="{{ $item->real_video_url }}" type="video/mp4">
                                </video>
                                <div class="absolute inset-0 flex items-center justify-center z-20 pointer-events-none" :class="hoverPlay ? 'opacity-0' : 'opacity-100'">
                                    <span class="w-12 h-12 rounded-full bg-white/90 text-[#191614] flex items-center justify-center shadow-xl transition-transform group-hover:scale-110">
                                        <svg class="w-5 h-5 fill-current translate-x-0.5" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                    </span>
                                </div>
                                <div class="absolute inset-x-0 bottom-0 z-20 p-3.5 pt-10 bg-gradient-to-t from-[#100c0a]/90 via-[#100c0a]/45 to-transparent text-white">
                                    <p class="text-xs font-semibold line-clamp-2 leading-snug">{{ $reelTitle }}</p>
                                    <span class="inline-block mt-1.5 text-[10px] font-bold tracking-[0.1em] uppercase text-[#f0d095]">Watch &amp; Shop &rarr;</span>
                                </div>
                            </div>
                        @else
                            <a href="{{ $reelProdUrl }}" class="group relative aspect-[9/16] rounded-[10px] overflow-hidden bg-[#171412] shadow-sm block">
                                <img src="{{ $reelThumb }}" alt="{{ $reelTitle }}" loading="lazy" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
                                <div class="absolute inset-x-0 bottom-0 p-3.5 pt-10 bg-gradient-to-t from-[#100c0a]/90 via-[#100c0a]/45 to-transparent text-white">
                                    <p class="text-xs font-semibold line-clamp-2 leading-snug">{{ $reelTitle }}</p>
                                    <span class="inline-block mt-1.5 text-[10px] font-bold tracking-[0.1em] uppercase text-[#f0d095]">Shop Look &rarr;</span>
                                </div>
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif

    {{-- ================================================================= --}}
    {{-- 8. OCCASION_GRID — Shop By Occasion (3-Col Editorial Trio)         --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'OCCASION_GRID')
        @php
            $occasionItems = isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty()
                ? $block->homeBlockItems->sortBy('position')
                : collect([
                    (object)['icon' => 'Celebrations & Puja', 'label' => 'Festive & Wedding Glow', 'body' => 'Heavy mirror work, flared gheras & gossamer mulmul dupattas.', 'link_path' => '/anarkali-kurta-sets', 'image_url' => $catFallbackMap['/anarkali-kurta-sets'] ?? null],
                    (object)['icon' => 'Daily & Workwear', 'label' => 'Everyday Pure Cotton', 'body' => 'Tailored straight kurtas crafted from cool 60×60 pure cotton.', 'link_path' => '/women-suit-set', 'image_url' => $catFallbackMap['/women-suit-set'] ?? null],
                    (object)['icon' => 'Brunches & Travel', 'label' => 'Modern Co-ord & Jacket', 'body' => 'Appliqué jackets & flattering palazzos made to move effortlessly.', 'link_path' => '/women-two-piece-sets-co-ord', 'image_url' => $catFallbackMap['/women-two-piece-sets-co-ord'] ?? null],
                ]);
        @endphp
        <section class="w-full bg-[#fbf5f4] ds-gutter ds-section-pad">
            <div class="text-center mb-7 sm:mb-10">
                <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">
                    {{ $block->eyebrow ?: 'Styled For Every Moment' }}
                </span>
                <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#191614] leading-tight">
                    {{ $block->heading ?: 'Shop By Occasion' }}
                </h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
                @foreach($occasionItems as $occ)
                    @php
                        $occImg = $occ->image_url ?: ($catFallbackMap[$occ->link_path ?? ''] ?? ($featuredProducts->first()?->primary_image_url ?? asset('images/bedsheets/jaipur_pink.webp')));
                    @endphp
                    <a href="{{ url($occ->link_path ?: '/women-fashion') }}"
                       class="group relative aspect-[4/5] rounded-[6px] overflow-hidden bg-[#2b221e] shadow-sm">
                        <img src="{{ $occImg }}" alt="{{ $occ->label }}" loading="lazy"
                             class="w-full h-full object-cover object-top transition-transform duration-700 group-hover:scale-105">
                        <div class="absolute inset-0 bg-gradient-to-t from-[#150f0c]/85 via-[#150f0c]/20 to-transparent flex flex-col justify-end p-6 sm:p-7 text-white">
                            @if(!empty($occ->icon))
                                <span class="text-[10.5px] font-semibold tracking-[0.16em] uppercase text-[#f0d095] mb-1">{{ $occ->icon }}</span>
                            @endif
                            <h3 class="font-serif text-2xl sm:text-[30px] font-medium leading-tight mb-1.5">{{ $occ->label }}</h3>
                            @if(!empty($occ->body))
                                <p class="text-xs sm:text-[13px] text-white/85 mb-3 line-clamp-2">{{ $occ->body }}</p>
                            @endif
                            <span class="text-[11px] font-semibold tracking-[0.12em] uppercase inline-flex items-center gap-1.5 group-hover:translate-x-1 transition-transform">
                                Explore Edit &rarr;
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 9. REVIEWS_GRID — Voices of Dhansree Women                         --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'REVIEWS_GRID')
        @php
            $customReviewItems = isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty()
                ? $block->homeBlockItems->sortBy('position')->take(4)
                : collect();

            $liveReviews = collect($homeReviews ?? []);
            $displayReviews = collect();

            if ($customReviewItems->isNotEmpty()) {
                $displayReviews = $customReviewItems->map(fn($it) => (object)[
                    'title' => $it->label,
                    'body' => $it->body,
                    'author' => $it->icon ?: 'Verified Buyer',
                    'badge' => 'Verified Buyer',
                    'url' => $it->link_path ?: null,
                ]);
            } elseif ($liveReviews->isNotEmpty()) {
                $displayReviews = $liveReviews->map(fn($r) => (object)[
                    'title' => $r->title ?: '“Loved the craftsmanship”',
                    'body' => \Illuminate\Support\Str::limit(strip_tags((string) $r->body), 165),
                    'author' => $r->author_name,
                    'badge' => $r->is_verified_purchase ? 'Verified Purchase' : 'Verified Style',
                    'url' => $r->product ? ($r->product->url ?? url('/product/' . $r->product->slug)) : null,
                ]);
            } else {
                $displayReviews = collect([
                    (object)['title' => '“Beautiful details”', 'body' => 'Really lovely! It has the kind of effortless ethnic look that works for casual plans and family occasions alike. Breathable pure cotton fabric.', 'author' => 'Kriti S.', 'badge' => 'Verified Style', 'url' => null],
                    (object)['title' => '“Great combination”', 'body' => 'Excellent! The design looks super attractive and the coordinated pieces make the whole outfit look complete.', 'author' => 'Tanya M.', 'badge' => 'Verified Style', 'url' => null],
                    (object)['title' => '“Nice overall finish”', 'body' => 'The combination of print, pure cotton fabric and delicate detailing gives it a balanced traditional style without looking overly busy.', 'author' => 'Tanvi R.', 'badge' => 'Verified Style', 'url' => null],
                    (object)['title' => '“A pleasant purchase”', 'body' => 'Loved the coordinated suit set, soft cotton feel, and fast delivery. Will definitely shop more colours for upcoming family functions.', 'author' => 'Ishita K.', 'badge' => 'Verified Style', 'url' => null],
                ]);
            }
        @endphp
        <section class="w-full ds-gutter ds-section-pad bg-[#fdfbf8]">
            <div class="text-center mb-7 sm:mb-10">
                <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">
                    {{ \App\Support\BrandText::formatTrademark($block->eyebrow ?: '4.8 ★ Loved Across India') }}
                </span>
                <h2 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-medium text-[#191614] leading-tight">
                    {{ \App\Support\BrandText::formatTrademark($block->heading ?: 'Voices of Dhansree™ Women') }}
                </h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                @foreach($displayReviews as $rev)
                    <div class="bg-white border border-[#ebe3d8] rounded-[8px] p-5 sm:p-6 flex flex-col justify-between gap-4 shadow-2xs">
                        <div>
                            <div class="text-[#c78b2a] text-sm tracking-[2px]">★★★★★</div>
                            <h3 class="font-serif text-xl font-semibold text-[#191614] mt-1.5 mb-2 leading-snug">{{ $rev->title }}</h3>
                            <p class="text-[13px] leading-relaxed text-[#655d56]">{{ \App\Support\BrandText::formatTrademark($rev->body) }}</p>
                        </div>
                        <div class="flex items-center justify-between pt-3 border-t border-[#ebe3d8] text-xs font-semibold text-[#191614]">
                            @if(!empty($rev->url))
                                <a href="{{ $rev->url }}" class="hover:text-maroon-800 hover:underline">{{ $rev->author }}</a>
                            @else
                                <span>{{ $rev->author }}</span>
                            @endif
                            <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">{{ $rev->badge }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- 10. NEWSLETTER — Full-Width Maroon VIP Newsletter Opt-In Band      --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'NEWSLETTER')
        <section class="w-full bg-maroon-800 text-white ds-gutter py-12 sm:py-16 text-center">
            <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#f0d095] mb-2">
                {{ \App\Support\BrandText::formatTrademark($block->eyebrow ?: 'Join the Dhansree™ Family') }}
            </span>
            <h2 class="font-serif text-3xl sm:text-4xl font-medium leading-tight mb-2">
                {{ \App\Support\BrandText::formatTrademark($block->heading ?: 'Unlock Early Access & Festive Previews') }}
            </h2>
            <p class="text-xs sm:text-sm text-white/85 max-w-xl mx-auto mb-6">
                {{ \App\Support\BrandText::formatTrademark($block->body ?: 'Subscribe for private launches, restock alerts, and instant ₹50 off your first order.') }}
            </p>

            <div class="max-w-md mx-auto">
                <template x-if="newsletterSuccess">
                    <div class="p-4 rounded-lg bg-white text-left text-rich-black shadow-lg">
                        <p class="text-xs font-bold text-emerald-800 mb-1">🎉 You're on the VIP list!</p>
                        <p class="text-xs text-rich-black/75 mb-2" x-text="newsletterMessage"></p>
                        <div class="flex items-center justify-between px-3 py-1.5 rounded bg-warm-beige border border-light-gold font-mono font-bold text-maroon-800 text-sm">
                            <span x-text="newsletterCode"></span>
                            <span class="text-[10px] uppercase text-emerald-700 font-sans">Active</span>
                        </div>
                    </div>
                </template>

                <template x-if="!newsletterSuccess">
                    <form @submit.prevent="newsletterConsent = true; submitNewsletter()" class="space-y-2.5">
                        <div class="flex bg-white p-1 rounded-[4px] shadow-md">
                            <input type="email"
                                   x-model="newsletterEmail"
                                   required
                                   placeholder="Enter your email address..."
                                   class="flex-1 min-w-0 px-3.5 py-2.5 text-xs sm:text-sm text-[#191614] bg-transparent border-0 outline-none">
                            <button type="submit"
                                    :disabled="newsletterSubmitting"
                                    class="px-4 sm:px-5 py-2.5 bg-[#191614] hover:bg-black text-white text-[11px] font-bold tracking-[0.12em] uppercase rounded-[2px] shrink-0 cursor-pointer disabled:opacity-60">
                                <span x-show="!newsletterSubmitting">{{ $block->primary_label ?: 'Subscribe' }}</span>
                                <span x-show="newsletterSubmitting">Sending...</span>
                            </button>
                        </div>
                        <template x-if="newsletterError">
                            <p class="text-xs text-amber-200 font-medium" x-text="newsletterError"></p>
                        </template>
                    </form>
                </template>
            </div>
        </section>

    {{-- ================================================================= --}}
    {{-- OPTIONAL LEGACY BLOCKS (Render cleanly if Admin enables them)      --}}
    {{-- ================================================================= --}}
    @elseif($blockType === 'PROMO_BANNER')
        <section class="w-full ds-gutter py-8 bg-[#fdfbf8]">
            @if(!empty($block->image_url))
                <a href="{{ url($block->primary_path ?: '/women-fashion') }}" class="block rounded-xl overflow-hidden shadow-md border border-[#ebe3d8]">
                    <picture class="w-full">
                        @if($block->mobile_image_url)
                            <source media="(max-width: 639px)" srcset="{{ $block->mobile_image_url }}">
                        @endif
                        <img src="{{ $block->image_url }}" alt="{{ $block->heading ?: 'Dhansree Promotion' }}" class="w-full h-auto object-cover" loading="lazy">
                    </picture>
                </a>
            @endif
        </section>

    @elseif($blockType === 'TILE_GRID' && isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty())
        <section class="w-full ds-gutter ds-section-pad bg-[#fdfbf8]">
            <div class="text-center mb-7">
                <span class="block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846] mb-1.5">{{ $block->eyebrow ?: 'Handpicked Collections' }}</span>
                <h2 class="font-serif text-3xl sm:text-4xl font-medium text-[#191614]">{{ $block->heading ?: 'Shop By Category' }}</h2>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-4 sm:gap-6">
                @foreach($block->homeBlockItems->sortBy('position')->take(6) as $item)
                    <a href="{{ url($item->link_path ?: '/women-fashion') }}"
                       class="group relative aspect-[3/4] rounded-[6px] overflow-hidden bg-[#efe9df] shadow-sm">
                        @if($item->image_url)
                            <img src="{{ $item->image_url }}" alt="{{ $item->label }}" loading="lazy" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
                        @endif
                        <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent flex flex-col justify-end p-5 text-white">
                            <h3 class="font-serif text-xl sm:text-2xl">{{ $item->label }}</h3>
                            <span class="text-[11px] uppercase tracking-wider mt-1">Explore &rarr;</span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

    @elseif($blockType === 'HERO')
        <!-- Festive Signature Edit / Hero Showcase Section -->
        @php
            $heroHeadingTag = !$primaryH1Rendered ? 'h1' : 'h2';
            $primaryH1Rendered = true;
        @endphp
        <section class="w-full ds-gutter ds-section-pad bg-[#f6f1ea]">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                <div class="lg:col-span-7 space-y-4 text-center lg:text-left">
                    <span class="inline-block text-[11px] font-semibold tracking-[0.2em] uppercase text-[#b68846]">{{ $block->eyebrow ?: 'New Season Festive Collection' }}</span>
                    <{{ $heroHeadingTag }} class="font-serif text-4xl sm:text-5xl font-medium text-maroon-800 leading-tight">{{ $block->heading ?: 'Ethnic Elegance. Timeless You.' }}</{{ $heroHeadingTag }}>
                    <p class="text-sm text-[#655d56] max-w-xl mx-auto lg:mx-0">{{ $block->body }}</p>
                    <div class="pt-2 flex flex-wrap justify-center lg:justify-start gap-3">
                        <a href="{{ url($block->primary_path ?: '/kurta-set') }}" class="px-7 py-3 bg-maroon-800 text-white text-xs font-bold uppercase tracking-wider">{{ $block->primary_label ?: 'Shop Kurta Sets' }}</a>
                    </div>
                </div>
                @if($block->image_url)
                    <div class="lg:col-span-5">
                        <img src="{{ $block->image_url }}" alt="{{ $block->heading }}" loading="lazy" class="w-full aspect-[4/5] object-cover rounded-xl shadow-xl">
                    </div>
                @endif
            </div>
        </section>
    @endif
@endforeach
@endsection