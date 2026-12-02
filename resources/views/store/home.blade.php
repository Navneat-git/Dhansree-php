@extends('layouts.store')

@section('has_page_quick_links', '1')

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

    // Check for approved real ProductVideos generated in Video Studio
    $realVideoItems = collect();
    try {
        $approvedVideos = \App\Models\ProductVideo::where('status', 'completed')
            ->approved()
            ->with(['product.defaultVariant'])
            ->latest('id')
            ->take(10)
            ->get();

        $realVideoItems = $approvedVideos->map(function ($v, $idx) {
            $item = new \App\Models\InstagramPost();
            $item->id = 'pv-' . $v->id;
            $item->type = 'reel';
            $item->caption = ($v->product?->name ?? $v->title) . ' • Exclusive Jaipur Motion Reel ✨ #dhansreetrends';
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
                    ->take(12)
                    ->get();
            }
        } catch (\Throwable $e) {
            $feedItems = collect();
        }
    }

    // Prepend real video reels at the front so users immediately see live model motion
    if ($realVideoItems->isNotEmpty()) {
        $feedItems = $realVideoItems->concat($feedItems)->unique('id')->take(12);
    }

    if ($feedItems->isEmpty()) {
        try {
            $fallbackProducts = \App\Models\Product::with(['defaultVariant', 'primaryImage'])
                ->where('status', \App\Enums\ProductStatus::ACTIVE)
                ->take(8)
                ->get();
            $feedItems = $fallbackProducts->map(function ($p, $idx) {
                $item = new \App\Models\InstagramPost();
                $item->id = $p->id;
                $item->type = 'reel';
                $item->caption = $p->name . ' • Trending Festive Jaipur Look ✨ #dhansreetrends';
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
            (object)['type' => 'PRODUCT_RAIL', 'is_visible' => true, 'heading' => $featuredBlock?->heading, 'eyebrow' => $featuredBlock?->eyebrow, 'primary_path' => $featuredBlock?->primary_path, 'primary_label' => $featuredBlock?->primary_label],
            (object)['type' => 'HERO', 'is_visible' => true, 'heading' => $heroBlock?->heading, 'eyebrow' => $heroBlock?->eyebrow, 'body' => $heroBlock?->body, 'primary_label' => $heroBlock?->primary_label, 'primary_path' => $heroBlock?->primary_path, 'secondary_label' => $heroBlock?->secondary_label, 'secondary_path' => $heroBlock?->secondary_path, 'image_url' => $heroBlock?->image_url],
            (object)['type' => 'TILE_GRID', 'is_visible' => true, 'tile_source' => 'CATEGORIES', 'heading' => 'Shop By Category', 'eyebrow' => 'Handpicked Collections', 'featured_per_view' => 3, 'homeBlockItems' => collect()],
            (object)['type' => 'PROMO_BANNER', 'is_visible' => false, 'image_url' => null, 'heading' => null, 'eyebrow' => null, 'body' => null, 'primary_path' => '/women-fashion', 'primary_label' => null, 'secondary_label' => null],
            (object)['type' => 'FEATURES', 'is_visible' => true],
            (object)['type' => 'INSTAGRAM', 'is_visible' => (bool) ($instagramBlock ? $instagramBlock->is_visible : true), 'heading' => $instagramBlock?->heading, 'eyebrow' => $instagramBlock?->eyebrow, 'body' => $instagramBlock?->body, 'primary_label' => $instagramBlock?->primary_label, 'primary_path' => $instagramBlock?->primary_path],
        ]);

    $quickLinksRendered = false;
    $firstVisibleBlock = $orderedBlocks->first(fn($b) => (bool) ($b->is_visible ?? false));
    $firstBlockType = $firstVisibleBlock
        ? (is_string($firstVisibleBlock->type) ? $firstVisibleBlock->type : ($firstVisibleBlock->type->value ?? (string) $firstVisibleBlock->type))
        : null;
    $carouselHasTitle = !empty($banners) && $banners->contains(fn($b) => trim((string) ($b->title ?? '')) !== '');
    $topBlockProvidesH1 = ($firstBlockType === 'HERO') || ($firstBlockType === 'PROMO_CAROUSEL' && $carouselHasTitle);
    $primaryH1Rendered = !$topBlockProvidesH1;
@endphp

@if(!$topBlockProvidesH1)
    <h1 class="sr-only">Dhansree Trends — Ethnic Elegance Timeless You | Handcrafted Women's Ethnic Wear &amp; Jaipuri Bedsheets</h1>
@endif

<style>
.insta-slider-card {
    width: 170px !important;
    min-width: 170px !important;
    max-width: 170px !important;
    height: 300px !important;
    flex: 0 0 170px !important;
}
@media (min-width: 640px) {
    .insta-slider-card {
        width: 205px !important;
        min-width: 205px !important;
        max-width: 205px !important;
        height: 360px !important;
        flex: 0 0 205px !important;
    }
}
@media (min-width: 1024px) {
    .insta-slider-card {
        width: 220px !important;
        min-width: 220px !important;
        max-width: 220px !important;
        height: 380px !important;
        flex: 0 0 220px !important;
    }
}
</style>

{{-- Dynamic Home Sections Sorted by Admin Sequence --}}
@foreach($orderedBlocks as $block)
    @php
        $blockType = is_string($block->type) ? $block->type : ($block->type->value ?? (string)$block->type);
    @endphp

    @if(!$block->is_visible)
        @continue
    @endif

    {{-- SECTION: PROMO_CAROUSEL --}}
    @if($blockType === 'PROMO_CAROUSEL')
        <!-- Hero Section (Dynamic Banners or Brand Fallback) -->
        <style>
            .ds-hero-wrap{position:absolute;inset:0;z-index:10;display:flex;align-items:center}
            .ds-hero-copy{box-sizing:border-box;width:40%;padding:0 2.5% 0 5.5%;display:flex;flex-direction:column;align-items:flex-start;text-align:left}
            .ds-hero--light .ds-hero-copy{color:#fff8ec}
            .ds-hero--dark .ds-hero-copy{color:#3a0b12}
            
            /* Anti-aliasing & crisp rendering for desktop typography */
            .ds-hero-title, .ds-hero-text, .ds-gold-italic, .ds-hero-btn, .ds-hero-badge {
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
                text-rendering: optimizeLegibility;
            }

            /* High-End Festive Badge */
            .ds-hero-badge{display:inline-flex;align-items:center;gap:8px;padding:6px 8px 6px 14px;border:1.5px solid #d4af37;border-radius:999px;background:rgba(54,7,15,.92);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);font-size:11px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#fde68a;box-shadow:0 4px 14px rgba(54,7,15,.25)}
            .ds-hero-badge b{background:linear-gradient(135deg,#fbbf24 0%,#f59e0b 50%,#d97706 100%);color:#1a0408;padding:3px 9px;border-radius:999px;font-size:10px;font-weight:800;letter-spacing:.06em;box-shadow:0 2px 6px rgba(217,119,6,.4)}
            
            /* Razor-Sharp Royal Title */
            .ds-hero-title{font-family:'Cormorant Garamond',Georgia,serif;font-weight:700;font-size:clamp(30px,3.1vw,56px);line-height:1.1;letter-spacing:-.01em;margin:16px 0 0;color:#3a070f;text-shadow:0 1px 0 rgba(255,255,255,.6)}
            .ds-hero--light .ds-hero-title{color:#ffffff;text-shadow:0 1px 3px rgba(0,0,0,.5)}
            .ds-gold-italic{font-style:italic;color:#b86c07;font-family:'Cormorant Garamond',Georgia,serif;font-weight:700;display:inline-block;text-shadow:0 1px 0 rgba(255,255,255,.6)}
            .ds-hero--light .ds-gold-italic{color:#fde047;text-shadow:0 1px 3px rgba(0,0,0,.5)}
            
            /* Crystal Clear Subtitle */
            .ds-hero-text{margin:14px 0 0;max-width:440px;font-size:clamp(13px,.95vw,16px);line-height:1.65;color:#2e080f;font-weight:500;opacity:1;text-shadow:none}
            .ds-hero--light .ds-hero-text{color:#f8fafc;text-shadow:0 1px 3px rgba(0,0,0,.5)}
            
            /* Radiant Festive Gold Button */
            .ds-hero-ctas{margin-top:26px}
            .ds-hero-btn{display:inline-flex;align-items:center;gap:12px;padding:14px 34px;border-radius:6px;background:linear-gradient(135deg,#fbbf24 0%,#f59e0b 50%,#d97706 100%);color:#1c0407 !important;font-size:12px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;text-decoration:none;white-space:nowrap;border:1px solid #fde68a;box-shadow:0 8px 24px -4px rgba(217,119,6,.6),0 2px 6px rgba(0,0,0,.15);transition:transform .25s,box-shadow .25s,background .25s}
            .ds-hero-btn span{transition:transform .25s}
            .ds-hero-btn:hover{transform:translateY(-2px);background:linear-gradient(135deg,#fde047 0%,#fbbf24 50%,#d97706 100%);box-shadow:0 12px 28px -4px rgba(217,119,6,.75)}
            .ds-hero-btn:hover span{transform:translateX(4px)}
            .ds-hero--dark .ds-hero-btn{background:linear-gradient(135deg,#fbbf24 0%,#f59e0b 50%,#d97706 100%);color:#1c0407;border:1px solid #fde68a}

            @media (max-width:640px){
                .ds-hero-wrap{align-items:flex-start}
                .ds-hero-copy{width:100%;height:100%;padding:18px 20px 48px;align-items:center;justify-content:flex-start;text-align:center}
                .ds-hero-badge{font-size:9.5px;letter-spacing:.14em;padding:4px 6px 4px 11px;gap:6px;box-shadow:0 4px 14px rgba(54,7,15,.3)}
                .ds-hero-badge b{font-size:9px;padding:2px 7px}
                .ds-hero-title{font-size:28px;margin-top:10px;line-height:1.15}
                .ds-hero-text{display:none}
                .ds-hero-ctas{margin-top:auto;padding-bottom:6px}
                .ds-hero-btn{padding:12px 28px;font-size:11.5px;letter-spacing:.16em;gap:8px;border-radius:6px;box-shadow:0 8px 24px -4px rgba(217,119,6,.65)}
            }
        </style>
        @if(!empty($banners) && $banners->isNotEmpty())
            <section class="relative bg-warm-beige/40 border-b border-light-gold overflow-hidden"
                     x-data="{
                         active: 0,
                         total: {{ $banners->count() }},
                         timer: null,
                         start() {
                             this.timer = setInterval(() => { this.next() }, 6000);
                         },
                         stop() {
                             clearInterval(this.timer);
                         },
                         next() {
                             this.active = (this.active + 1) % this.total;
                         },
                         prev() {
                             this.active = (this.active - 1 + this.total) % this.total;
                         }
                     }"
                     x-init="start()"
                     @mouseenter="stop()"
                     @mouseleave="start()">
                
                <div class="relative w-full aspect-[4/5] sm:aspect-[16/5] overflow-hidden bg-warm-beige flex items-center">
                    @php
                        $storeSettings = $store ?? \App\Models\StoreSettings::current();
                    @endphp
                    @foreach($banners as $idx => $b)
                        @php
                            $veiled = ($b->word_mode === 'ON_LIGHTENED');
                            $light = ($b->word_mode === 'LIGHT_ON_PICTURE');
                            $bTitle = $storeSettings ? $storeSettings->formatAnnouncementMessage($b->title) : $b->title;
                            $bEyebrow = $storeSettings ? $storeSettings->formatAnnouncementMessage($b->eyebrow) : $b->eyebrow;
                            $bSubtitle = $storeSettings ? $storeSettings->formatAnnouncementMessage($b->subtitle) : $b->subtitle;
                            $hasWords = !empty($bTitle) || !empty($bEyebrow) || !empty($bSubtitle);
                            $isFestive = ($idx === 0 || str_contains(strtolower(($b->title ?? '') . ' ' . ($b->eyebrow ?? '')), 'diwali') || str_contains(strtolower(($b->title ?? '') . ' ' . ($b->eyebrow ?? '')), 'festive'));
                        @endphp
                        <div x-show="active === {{ $idx }}"
                             x-transition:enter="transition ease-out duration-500"
                             x-transition:enter-start="opacity-0 translate-x-4"
                             x-transition:enter-end="opacity-100 translate-x-0"
                             x-transition:leave="transition ease-in duration-300"
                             x-transition:leave-start="opacity-100 translate-x-0"
                             x-transition:leave-end="opacity-0 -translate-x-4"
                             class="absolute inset-0 w-full h-full flex items-center">
                            
                            <!-- Background Image (Crisp & High Priority for First Slide) -->
                            @if($b->image_url)
                                <picture class="absolute inset-0 w-full h-full">
                                    @if($b->mobile_image_url)
                                        <source media="(max-width: 640px)" srcset="{{ $b->mobile_image_url }}">
                                    @endif
                                    <img src="{{ $b->image_url }}"
                                         alt="{{ $b->image_alt_text ?? $bTitle }}"
                                         class="w-full h-full object-cover"
                                         loading="{{ $idx === 0 ? 'eager' : 'lazy' }}"
                                         fetchpriority="{{ $idx === 0 ? 'high' : 'auto' }}">
                                </picture>
                            @endif

                            <!-- Readability Overlays -->
                            @if($hasWords)
                                @if($light)
                                    <div aria-hidden class="absolute inset-0 bg-gradient-to-b from-black/60 via-black/20 to-transparent sm:hidden pointer-events-none"></div>
                                    <div aria-hidden class="absolute inset-y-0 left-0 hidden sm:block w-3/5 bg-gradient-to-r from-black/65 via-black/30 to-transparent pointer-events-none"></div>
                                @else
                                    <div aria-hidden class="absolute inset-x-0 top-0 h-[38%] bg-gradient-to-b from-amber-50/90 via-amber-50/50 to-transparent sm:hidden pointer-events-none"></div>
                                    <div aria-hidden class="absolute inset-y-0 left-0 hidden sm:block w-1/2 bg-gradient-to-r from-[#faf6ee]/80 via-[#faf6ee]/35 to-transparent pointer-events-none"></div>
                                @endif

                                @if($veiled)
                                    <div aria-hidden class="absolute inset-0 hidden sm:block bg-gradient-to-r from-ivory/90 via-ivory/60 to-transparent w-2/3 pointer-events-none"></div>
                                @endif

                                <div class="ds-hero-wrap {{ $light ? 'ds-hero--light' : 'ds-hero--dark' }}">
                                    <div class="ds-hero-copy">
                                        @if($bEyebrow)
                                            <div class="ds-hero-badge">
                                                <span>{{ $bEyebrow }}</span>
                                                @if($storeSettings && $isFestive)
                                                    <b>{{ $storeSettings->getActiveDiscountText(false) }}</b>
                                                @endif
                                            </div>
                                        @endif

                                        @php
                                            $rawTitle = $bTitle ?: '';
                                            if (preg_match('/\*(.*?)\*/', $rawTitle)) {
                                                $renderedTitle = preg_replace(
                                                    '/\*(.*?)\*/',
                                                    '<span class="ds-gold-italic">$1</span>',
                                                    e($rawTitle)
                                                );
                                            } else {
                                                $renderedTitle = preg_replace(
                                                    '/\b(diwali)\b/i',
                                                    '<span class="ds-gold-italic">$1</span>',
                                                    e($rawTitle)
                                                );
                                            }
                                        @endphp

                                        @php
                                            $bannerHeadingTag = !$primaryH1Rendered ? 'h1' : 'h2';
                                            $primaryH1Rendered = true;
                                        @endphp
                                        <{{ $bannerHeadingTag }} class="ds-hero-title">{!! $renderedTitle !!}</{{ $bannerHeadingTag }}>

                                        @if($bSubtitle)
                                            <p class="ds-hero-text">{{ $bSubtitle }}</p>
                                        @endif

                                        @if($b->link_path)
                                            <div class="ds-hero-ctas">
                                                <a href="{{ url($b->link_path) }}" class="ds-hero-btn">
                                                    {{ $b->cta_label ?: 'Shop Now' }}
                                                    <span aria-hidden="true">&rarr;</span>
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @elseif($b->link_path)
                                <a href="{{ url($b->link_path) }}" class="absolute inset-0 z-10" aria-label="{{ $b->image_alt_text ?? 'Promotion' }}"></a>
                            @endif
                        </div>
                    @endforeach
                </div>

                <!-- Navigation Dots & Arrows -->
                @if($banners->count() > 1)
                    <div class="absolute bottom-6 left-0 right-0 z-20 flex items-center justify-center gap-2">
                        @foreach($banners as $idx => $b)
                            <button type="button"
                                    @click="active = {{ $idx }}"
                                    class="size-2.5 rounded-full transition-all cursor-pointer"
                                    :class="active === {{ $idx }} ? 'bg-amber-500 w-8' : 'bg-slate-400/60 hover:bg-slate-500'">
                            </button>
                        @endforeach
                    </div>
                    <button type="button"
                            @click="prev()"
                            class="hidden sm:flex absolute left-4 top-1/2 -translate-y-1/2 z-20 size-10 rounded-full bg-white/80 hover:bg-white text-slate-800 items-center justify-center shadow-md backdrop-blur-xs transition-colors cursor-pointer"
                            title="Previous">
                        ‹
                    </button>
                    <button type="button"
                            @click="next()"
                            class="hidden sm:flex absolute right-4 top-1/2 -translate-y-1/2 z-20 size-10 rounded-full bg-white/80 hover:bg-white text-slate-800 items-center justify-center shadow-md backdrop-blur-xs transition-colors cursor-pointer"
                            title="Next">
                        ›
                    </button>
                @endif
            </section>
        @endif


    {{-- SECTION: PRODUCT_RAIL (Featured Ethnic Styles / New Arrivals) --}}
    @elseif($blockType === 'PRODUCT_RAIL')
        <!-- Featured Products Section -->
        @if(!empty($featuredProducts) && count($featuredProducts) > 0)
            <section class="py-12 md:py-16 bg-warm-beige/20 border-t border-b border-light-gold/60">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    
                    <div class="flex flex-col md:flex-row items-center justify-between gap-4 mb-10">
                        <div>
                            <p class="text-xs uppercase tracking-widest text-gold-600 font-semibold">{{ $block->eyebrow ?: 'Festive Radiance' }}</p>
                            <h2 class="font-serif text-3xl sm:text-4xl text-maroon-800">{{ $block->heading ?: 'Featured Ethnic Styles' }}</h2>
                        </div>
                        <a href="{{ $block->primary_path ?: url('/kurta-set') }}"
                           class="text-xs font-semibold uppercase tracking-wider text-maroon-800 hover:text-maroon-900 flex items-center gap-1 group">
                            <span>{{ $block->primary_label ?: 'View All Products' }}</span>
                            <span class="group-hover:translate-x-1 transition-transform">➔</span>
                        </a>
                    </div>

                    <!-- 4-Column Product Grid -->
                    @php
                        $displayProducts = collect($featuredProducts)->filter(function($p) {
                            if (method_exists($p, 'isBedsheet') && $p->isBedsheet()) return false;
                            $slug = strtolower($p->slug ?? '');
                            $name = strtolower($p->name ?? '');
                            $catSlug = strtolower($p->category?->slug ?? '');
                            return !str_contains($slug, 'bedsheet') && !str_contains($name, 'bedsheet') && !str_contains($catSlug, 'bedsheet');
                        });
                    @endphp
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                        @foreach($displayProducts as $product)
                            @php
                                $firstVariant = $product->firstVariant ?? $product->variants->whereNull('archived_at')->first();
                                $hasMultipleVariants = $product->hasMultipleVariants ?? ($product->variants->whereNull('archived_at')->count() > 1);
                                $prodVideo = $product->approved_video;
                            @endphp
                            <div class="group bg-white rounded-xl p-3 border border-light-gold/80 shadow-xs hover:shadow-md transition-all flex flex-col justify-between"
                                 x-data="{ selectedVariantId: {{ $firstVariant?->id ?? 'null' }}, isHovered: false }"
                                 @mouseenter="isHovered = true; if ($refs.cardVideo) { $refs.cardVideo.play().catch(() => {}); }"
                                 @mouseleave="isHovered = false; if ($refs.cardVideo) { $refs.cardVideo.pause(); $refs.cardVideo.currentTime = 0; }">
                                
                                <div>
                                    <!-- Image Container (Dynamic 4:5 portrait or 1:1 square) with video play on hover -->
                                    <div class="relative {{ $product->isSquareCard() ? 'aspect-square' : 'aspect-[4/5]' }} rounded-lg overflow-hidden bg-warm-beige mb-3">
                                        <a href="{{ $product->url ?? url('/product/' . $product->slug) }}" class="block w-full h-full relative">
                                            <img src="{{ $product->primary_image_url }}"
                                                 alt="{{ $product->name }}"
                                                 class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                                                 loading="lazy">

                                            @if($prodVideo)
                                                <video x-ref="cardVideo"
                                                       x-show="isHovered"
                                                       playsinline
                                                       loop
                                                       muted
                                                       preload="none"
                                                       class="absolute inset-0 w-full h-full object-cover">
                                                    @if($prodVideo->webm_url)
                                                        <source src="{{ $prodVideo->webm_url }}" type="video/webm">
                                                    @endif
                                                    <source src="{{ $prodVideo->video_url }}" type="video/mp4">
                                                </video>
                                            @endif
                                        </a>

                                        <!-- Top Left: Reel Video Button -->
                                        @if($prodVideo)
                                            <button type="button"
                                                    @click.stop.prevent="window.dhansreeOpenReel({
                                                        videoUrl: '{{ addslashes($prodVideo->video_url) }}',
                                                        webmUrl: '{{ addslashes($prodVideo->webm_url ?? '') }}',
                                                        poster: '{{ addslashes($prodVideo->thumbnail_url ?? $product->primary_image_url) }}',
                                                        productName: '{{ addslashes($product->name) }}',
                                                        productUrl: '{{ addslashes($product->url ?? url('/product/' . $product->slug)) }}',
                                                        price: '{{ addslashes($product->formatted_price) }}',
                                                        mrp: '{{ addslashes($product->formatted_mrp ?? '') }}',
                                                        discount: '{{ $product->discount_percentage ? $product->discount_percentage . '% OFF' : '' }}',
                                                        isAi: {{ $prodVideo->isAiGenerated() ? 'true' : 'false' }},
                                                        variantId: {{ $firstVariant?->id ?? 'null' }}
                                                    })"
                                                    class="absolute top-2 left-2 z-20 pointer-events-auto h-5 sm:h-6 px-1.5 sm:px-2 rounded-full bg-white/90 hover:bg-white text-maroon-800 text-[10px] font-bold tracking-wide flex items-center justify-center gap-1 border border-light-gold/80 shadow-xs hover:scale-105 active:scale-95 transition-all cursor-pointer backdrop-blur-xs"
                                                    title="Watch video reel in motion"
                                                    aria-label="Play product video"
                                                    style="line-height: 1;">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse shrink-0"></span>
                                                <svg class="w-2.5 h-2.5 sm:w-3 sm:h-3 fill-maroon-800 shrink-0 translate-x-[0.5px]" viewBox="0 0 24 24" style="width: 10px; height: 10px;"><path d="M8 5v14l11-7z"/></svg>
                                                <span class="hidden sm:inline text-[9.5px] font-bold text-rich-black uppercase tracking-tight">Reel</span>
                                            </button>
                                        @endif

                                        <!-- Top Right: Wishlist Heart Button -->
                                        <button type="button"
                                                @click.stop.prevent="toggleWishlist({{ $product->id }})"
                                                class="absolute top-2 right-2 w-8 h-8 rounded-full bg-white/90 backdrop-blur-xs flex items-center justify-center shadow-xs hover:scale-110 transition-transform z-10"
                                                :title="isInWishlist({{ $product->id }}) ? 'Remove from wishlist' : 'Add to wishlist'"
                                                :aria-label="isInWishlist({{ $product->id }}) ? 'Remove from wishlist' : 'Add to wishlist'">
                                            <svg class="w-4 h-4 transition-colors"
                                                 :class="isInWishlist({{ $product->id }}) ? 'fill-rose-500 text-rose-500' : 'text-slate-400 hover:text-rose-500'"
                                                 viewBox="0 0 24 24"
                                                 fill="none"
                                                 stroke="currentColor"
                                                 stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"/>
                                            </svg>
                                        </button>

                                        <!-- Bottom Left: Color Badge -->
                                        @if(!empty($product->color_name))
                                            <div class="absolute bottom-2 left-2 z-10 pointer-events-none max-w-[calc(100%-80px)]">
                                                <span class="px-1.5 py-0.5 rounded-full bg-white/95 backdrop-blur-xs font-bold text-rich-black shadow-xs flex items-center gap-1 border border-light-gold/60 shrink-0"
                                                      style="font-size: 9px; line-height: 1.2;">
                                                    <span class="w-1.5 h-1.5 rounded-full border border-black/10 inline-block shrink-0" style="background-color: {{ $product->color_hex ?? '#8b4513' }};"></span>
                                                    <span class="truncate max-w-[50px]">{{ $product->color_name }}</span>
                                                </span>
                                            </div>
                                        @endif

                                        <!-- Bottom Right: % OFF Badge -->
                                        @if($product->discount_percentage)
                                            <div class="absolute bottom-2 right-2 z-10 pointer-events-none">
                                                <span class="px-3 py-0.9 rounded-full bg-maroon-800 text-white font-bold tracking-tight uppercase shadow-xs shrink-0 inline-block"
                                                      style="font-size: 8.5px; line-height: 1.2; padding-top: 2px; padding-bottom: 2px;">
                                                    {{ $product->discount_percentage }}% OFF
                                                </span>
                                            </div>
                                        @endif
                                    </div>

                                    <!-- Product Info -->
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-1">
                                            <p class="text-[0.625rem] uppercase tracking-wider text-rich-black/50 font-semibold truncate">
                                                {{ $product->brand ?? 'DHANSREE TRENDS' }}
                                            </p>
                                        </div>
                                        <h3 class="text-xs sm:text-sm font-medium text-rich-black leading-snug line-clamp-2 min-h-[2.5rem]"
                                            style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;"
                                            title="{{ $product->name }}">
                                            <a href="{{ $product->url ?? url('/product/' . $product->slug) }}" class="hover:text-maroon-800 transition-colors">
                                                {{ $product->name }}
                                            </a>
                                        </h3>

                                        <!-- Price Display -->
                                        <div class="flex items-baseline gap-2 pt-1">
                                            <span class="text-sm sm:text-base font-bold text-maroon-800">
                                                {{ $product->formatted_price }}
                                            </span>
                                            @if($product->formatted_mrp)
                                                <del class="text-xs text-rich-black/40">
                                                    {{ $product->formatted_mrp }}
                                                </del>
                                            @endif
                                            @if($product->discount_percentage)
                                                <span class="font-bold text-emerald-700" style="font-size: 11px;">
                                                    {{ $product->discount_percentage }}% OFF
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Variant Selector (Sizes) -->
                                    @if($hasMultipleVariants)
                                        <div class="mt-2.5 flex flex-wrap gap-1">
                                            @foreach($product->variants->take(6) as $v)
                                                @php
                                                    $sizeOption = $v->optionValues?->first(function($ov) {
                                                        return strtolower($ov->option?->name ?? '') === 'size';
                                                    }) ?? $v->optionValues?->first(function($ov) {
                                                        return !in_array(strtolower($ov->option?->name ?? ''), ['color', 'colour']);
                                                    }) ?? $v->optionValues?->first();
                                                    $label = $sizeOption?->value ?? $v->display_option_label ?? $v->title ?? 'Std';
                                                @endphp
                                                <button type="button"
                                                        @click="selectedVariantId = {{ $v->id }}"
                                                        :class="selectedVariantId === {{ $v->id }} ? 'border-maroon-800 bg-maroon-50 text-maroon-800 font-bold' : 'border-light-gold text-rich-black/70'"
                                                        class="px-2 py-0.5 text-[0.625rem] rounded border transition-colors font-medium">
                                                    {{ $label }}
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>

                                <!-- Quick Add CTA Button -->
                                <div class="mt-3 pt-2 border-t border-light-gold/50">
                                    @if($firstVariant)
                                        <button type="button"
                                                @click="addToCart(selectedVariantId, 1)"
                                                class="w-full py-2.5 rounded-lg border border-maroon-800 text-maroon-800 text-xs font-semibold hover:bg-maroon-800 hover:text-white transition-all flex items-center justify-center gap-1.5 shadow-xs">
                                            <span>+</span>
                                            <span>Quick Add</span>
                                        </button>
                                    @else
                                        <a href="{{ $product->url ?? url('/product/' . $product->slug) }}"
                                           class="w-full py-2.5 rounded-lg border border-light-gold text-rich-black/60 text-xs font-semibold text-center block hover:border-maroon-800 hover:text-maroon-800 transition-colors">
                                            View Details
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

    {{-- SECTION: HERO (Festive Signature Edit / Hero Showcase) --}}
    @elseif($blockType === 'HERO')
        <!-- Festive Signature Edit / Hero Showcase Section -->
        <section class="relative bg-gradient-to-b from-warm-beige/60 via-ivory to-ivory py-12 md:py-20 border-b border-light-gold/60 overflow-hidden">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
                    
                    <!-- Left Copy -->
                    <div class="lg:col-span-7 space-y-6 text-center lg:text-left">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-gold-200/70 border border-gold-400 text-maroon-900 text-xs font-semibold uppercase tracking-wider">
                            <span>✨</span>
                            <span>{{ $block->eyebrow ?: 'New Season Festive Collection' }}</span>
                        </div>

                        @php
                            $heroHeadingTag = !$primaryH1Rendered ? 'h1' : 'h2';
                            $primaryH1Rendered = true;
                        @endphp
                        <{{ $heroHeadingTag }} class="font-serif text-4xl sm:text-5xl lg:text-6xl font-normal text-maroon-800 leading-[1.15] tracking-tight">
                            @if(!empty($block->heading))
                                @php
                                    $parts = explode('.', $block->heading, 2);
                                @endphp
                                @if(count($parts) === 2 && trim($parts[1]) !== '')
                                    {{ trim($parts[0]) }}.<br>
                                    <span class="italic font-medium text-rich-black">{{ trim($parts[1]) }}</span>
                                @else
                                    {!! nl2br(e($block->heading)) !!}
                                @endif
                            @else
                                Ethnic Elegance.<br>
                                <span class="italic font-medium text-rich-black">Timeless You.</span>
                            @endif
                        </{{ $heroHeadingTag }}>

                        <p class="text-sm sm:text-base text-rich-black/75 max-w-xl mx-auto lg:mx-0 leading-relaxed">
                            {{ $block->body ?: 'Immerse yourself in handcrafted pure cotton kurta sets, contemporary two-piece co-ords, and regal salwar suits. Designed for graceful everyday comfort and festive radiance.' }}
                        </p>

                        <div class="flex flex-col sm:flex-row items-center justify-center lg:justify-start gap-3 pt-2">
                            <a href="{{ url($block->primary_path ?: '/kurta-set') }}"
                               class="w-full sm:w-auto px-8 py-3.5 rounded-lg bg-maroon-800 text-white text-xs font-bold uppercase tracking-wider hover:bg-maroon-900 transition-all shadow-md text-center">
                                {{ $block->primary_label ?: 'Shop Kurta Sets' }}
                            </a>
                            @if($block->secondary_label || empty($block->primary_label))
                            <a href="{{ url($block->secondary_path ?: '/women-two-piece-sets-co-ord') }}"
                               class="w-full sm:w-auto px-8 py-3.5 rounded-lg border border-maroon-800 text-maroon-800 text-xs font-bold uppercase tracking-wider hover:bg-maroon-50 transition-all text-center">
                                {{ $block->secondary_label ?: 'Explore Co-ords' }}
                            </a>
                            @endif
                        </div>

                        <!-- Trust badges under hero -->
                        <div class="pt-4 flex flex-wrap items-center justify-center lg:justify-start gap-6 text-xs text-rich-black/60 font-medium">
                            <div class="flex items-center gap-1.5">
                                <span class="text-gold-600 font-bold">✓</span>
                                <span>100% Pure Breathable Cotton</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="text-gold-600 font-bold">✓</span>
                                <span>Authentic Handblock &amp; Motifs</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="text-gold-600 font-bold">✓</span>
                                <span>Sizes S to XXL</span>
                            </div>
                        </div>
                    </div>

                    <!-- Right Visual Collage / Featured Banner -->
                    <div class="lg:col-span-5 relative">
                        <div class="relative mx-auto max-w-md lg:max-w-none">
                            @php
                                $heroProd = $store->homeHeroProduct ?? $featuredProducts->first();
                                $heroImg = $block->image_url ?: ($store->home_hero_image_url ?: ($heroProd?->primary_image_url ?: 'https://assets.dhansree.com/ds-web/products/1/d875fada-3006-41f8-91ed-257d4d47077e.webp'));
                                $heroTag = $store->home_hero_subtitle ?: ($block->eyebrow ?: 'Festive Signature Edit');
                                $heroTitle = $store->home_hero_title ?: ($block->heading ?: ($heroProd?->name ?: 'DHANSREE Mustard Yellow Embroidered Kurta Pant Set for Women'));
                                $heroPrice = $heroProd ? 'From ' . $heroProd->formatted_price : 'From ₹1,199';
                                $heroLink = $block->primary_path ? url($block->primary_path) : ($heroProd ? url('/product/' . $heroProd->slug) : url('/kurta-set'));
                            @endphp
                            <a href="{{ $heroLink }}" class="block group">
                                <div class="aspect-[4/5] rounded-2xl overflow-hidden shadow-2xl border-2 border-gold-300 bg-warm-beige relative">
                                    <img src="{{ $heroImg }}"
                                         alt="{{ $heroTitle }}"
                                         class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
                                    <div class="absolute inset-0 bg-gradient-to-t from-rich-black/75 via-transparent to-transparent"></div>
                                    <div class="absolute bottom-6 left-6 right-6 text-white space-y-1">
                                        <span class="text-[0.625rem] uppercase tracking-widest text-gold-300 font-semibold">{{ $heroTag }}</span>
                                        <{{ $heroHeadingTag === 'h1' ? 'h2' : 'h3' }} class="font-serif text-xl sm:text-2xl font-normal leading-snug group-hover:text-gold-200 transition-colors">{{ $heroTitle }}</{{ $heroHeadingTag === 'h1' ? 'h2' : 'h3' }}>
                                        <p class="text-xs text-gold-200">{{ $heroPrice }} • Inclusive of all taxes</p>
                                    </div>
                                </div>
                            </a>
                            <!-- Decorative badge -->
                            <div class="absolute -bottom-4 -left-4 bg-ivory rounded-xl p-3 shadow-lg border border-light-gold flex items-center gap-2 pointer-events-none">
                                <span class="text-xl">🌸</span>
                                <div>
                                    <p class="text-[0.6875rem] font-bold text-maroon-800">Direct From Artisans</p>
                                    <p class="text-[0.625rem] text-rich-black/60">No Middlemen Markup</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    {{-- SECTION: TILE_GRID (Curated Categories Row / Custom Tiles) --}}
    @elseif($blockType === 'TILE_GRID')
        <!-- Curated Categories Row -->
        <section class="py-12 md:py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center space-y-2 mb-10">
                <p class="text-xs uppercase tracking-widest text-gold-600 font-semibold">{{ $block->eyebrow ?: 'Handpicked Collections' }}</p>
                <h2 class="font-serif text-3xl sm:text-4xl text-maroon-800">{{ $block->heading ?: 'Shop By Category' }}</h2>
                <div class="w-16 h-0.5 bg-gold-400 mx-auto mt-2"></div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-3 gap-4 sm:gap-6">
                @if($block->tile_source === 'CUSTOM' && isset($block->homeBlockItems) && $block->homeBlockItems->isNotEmpty())
                    @foreach($block->homeBlockItems->sortBy('position')->take(6) as $item)
                        @php
                            $itemImg = $item->image_storage_key ? url('/media/' . ltrim($item->image_storage_key, '/')) : null;
                            $itemLink = $item->link_path ? url($item->link_path) : url('/shop');
                        @endphp
                        <a href="{{ $itemLink }}"
                           class="group relative aspect-[3/4] sm:aspect-[4/5] rounded-xl overflow-hidden bg-warm-beige border border-light-gold shadow-sm flex flex-col justify-end p-4 sm:p-6 transition-all duration-300 hover:shadow-lg">
                            @if($itemImg)
                                <img src="{{ $itemImg }}" alt="{{ $item->label }}" class="absolute inset-0 w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-105" loading="lazy">
                            @endif
                            <div class="absolute inset-0 bg-gradient-to-t from-rich-black/85 via-rich-black/30 to-transparent"></div>

                            <div class="relative z-10 text-white space-y-1">
                                <h3 class="font-serif text-xl sm:text-2xl font-normal group-hover:text-gold-300 transition-colors">
                                    {{ $item->label }}
                                </h3>
                                @if($item->body)
                                    <p class="text-xs text-gold-200/90 line-clamp-1">{{ $item->body }}</p>
                                @endif
                                <span class="inline-flex items-center text-[0.6875rem] uppercase font-semibold text-white group-hover:translate-x-1 transition-transform pt-1">
                                    Explore ➔
                                </span>
                            </div>
                        </a>
                    @endforeach
                @else
                    @foreach($categories->take($block->featured_per_view ?: 3) as $cat)
                        @php
                            $catImg = $cat->image_url
                                ?? $cat->products->first()?->primary_image_url
                                ?? \App\Models\Product::whereHas('category', function ($q) use ($cat) {
                                    $q->where('id', $cat->id)->orWhere('parent_id', $cat->id);
                                })->where('status', \App\Enums\ProductStatus::ACTIVE)->first()?->primary_image_url;
                        @endphp
                        <a href="{{ url('/' . $cat->slug) }}"
                           class="group relative aspect-[3/4] sm:aspect-[4/5] rounded-xl overflow-hidden bg-warm-beige border border-light-gold shadow-sm flex flex-col justify-end p-4 sm:p-6 transition-all duration-300 hover:shadow-lg">
                            @if($catImg)
                                <img src="{{ $catImg }}"
                                     alt="{{ $cat->name }}"
                                     class="absolute inset-0 w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-105"
                                     loading="lazy">
                            @endif
                            <div class="absolute inset-0 bg-gradient-to-t from-rich-black/85 via-rich-black/30 to-transparent"></div>

                            <div class="relative z-10 text-white space-y-1">
                                <h3 class="font-serif text-xl sm:text-2xl font-normal group-hover:text-gold-300 transition-colors">
                                    {{ $cat->name }}
                                </h3>
                                <p class="text-xs text-gold-200/90 line-clamp-1">Explore latest designs</p>
                                <span class="inline-flex items-center text-[0.6875rem] uppercase font-semibold text-white group-hover:translate-x-1 transition-transform pt-1">
                                    View Collection ➔
                                </span>
                            </div>
                        </a>
                    @endforeach
                @endif
            </div>
        </section>

    {{-- SECTION: PROMO_BANNER (Spotlight / Promo Banner) --}}
    @elseif($blockType === 'PROMO_BANNER')
        <!-- Cross-Hub Spotlight Banner: Smart Living & Tech Essentials -->
        <section class="py-12 md:py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if(!empty($block->image_url))
                <a href="{{ url($block->primary_path ?: '/shop') }}" class="block rounded-2xl overflow-hidden shadow-xl border border-light-gold/60 group">
                    <picture class="w-full">
                        @if($block->mobile_image_url)
                            <source media="(max-width: 640px)" srcset="{{ $block->mobile_image_url }}">
                        @endif
                        <img src="{{ $block->image_url }}" alt="{{ $block->heading ?: 'Promotion' }}" class="w-full h-auto object-cover transition-transform duration-700 group-hover:scale-[1.02]" loading="lazy">
                    </picture>
                </a>
            @else
                <div class="rounded-2xl bg-gradient-to-r from-maroon-900 to-maroon-800 text-white p-8 sm:p-12 border border-gold-400/30 relative overflow-hidden shadow-xl">
                    <div class="absolute -right-20 -bottom-20 w-80 h-80 rounded-full bg-gold-500/10 blur-3xl pointer-events-none"></div>
                    <div class="absolute -left-20 -top-20 w-80 h-80 rounded-full bg-maroon-700/20 blur-3xl pointer-events-none"></div>

                    <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                        <div class="lg:col-span-8 space-y-4">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-gold-400/20 text-gold-300 text-xs font-semibold tracking-wider uppercase border border-gold-400/30">
                                <span>🌸</span>
                                <span>{{ $block->eyebrow ?: 'Jaipur Handcrafted Fashion' }}</span>
                            </div>

                            <h2 class="font-serif text-3xl sm:text-4xl lg:text-5xl font-normal leading-tight text-white">
                                @if($block->heading)
                                    {{ $block->heading }}
                                @else
                                    Artisanal Grace.<br>
                                    <span class="text-gold-300 italic font-medium">Pure Cotton Kurties &amp; Suit Sets.</span>
                                @endif
                            </h2>

                            <p class="text-sm text-white/80 max-w-xl leading-relaxed">
                                {{ $block->body ?: 'Immerse yourself in authentic Jaipur craftsmanship with breathable cotton fabrics, intricate hand-block prints, and flattering silhouettes tailored for festive moments and everyday comfort.' }}
                            </p>

                            <div class="pt-2 flex flex-wrap gap-4">
                                <a href="{{ url($block->primary_path ?: '/women-fashion') }}"
                                   class="px-8 py-3.5 rounded-lg bg-gold-500 text-rich-black text-xs font-bold uppercase tracking-wider hover:bg-gold-400 transition-all shadow-md">
                                    {{ $block->primary_label ?: 'Explore Ethnic Collection ➔' }}
                                </a>
                                @if($block->secondary_label)
                                <a href="{{ url($block->secondary_path ?: '/kurta-set') }}"
                                   class="px-6 py-3.5 rounded-lg border border-white/30 text-white text-xs font-semibold uppercase tracking-wider hover:bg-white/10 transition-all">
                                    {{ $block->secondary_label }}
                                </a>
                                @endif
                            </div>
                        </div>

                        <div class="lg:col-span-4 flex justify-center">
                            <div class="grid grid-cols-2 gap-3 max-w-xs w-full">
                                <div class="bg-maroon-950/60 rounded-xl p-4 border border-gold-400/20 text-center space-y-1">
                                    <span class="text-2xl">🌸</span>
                                    <h3 class="text-xs font-bold text-white">Pure Cotton</h3>
                                    <p class="text-[0.625rem] text-white/70">Breathable weaves</p>
                                </div>
                                <div class="bg-maroon-950/60 rounded-xl p-4 border border-gold-400/20 text-center space-y-1">
                                    <span class="text-2xl">✨</span>
                                    <h3 class="text-xs font-bold text-white">Festive Suits</h3>
                                    <p class="text-[0.625rem] text-white/70">With mulmul dupatta</p>
                                </div>
                                <div class="bg-maroon-950/60 rounded-xl p-4 border border-gold-400/20 text-center space-y-1">
                                    <span class="text-2xl">👗</span>
                                    <h3 class="text-xs font-bold text-white">Chic Co-ords</h3>
                                    <p class="text-[0.625rem] text-white/70">Sizes S to XXL</p>
                                </div>
                                <div class="bg-maroon-950/60 rounded-xl p-4 border border-gold-400/20 text-center space-y-1">
                                    <span class="text-2xl">🚚</span>
                                    <h3 class="text-xs font-bold text-white">Direct Value</h3>
                                    <p class="text-[0.625rem] text-white/70">Jaipur to you</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </section>

    {{-- SECTION: FEATURES (Trust & Quality Strip) --}}
    @elseif($blockType === 'FEATURES')
        <!-- Trust & Quality Strip (Positioned immediately below Hero Banner) -->
        <section class="border-b border-light-gold/60 bg-warm-beige/35 py-6 sm:py-7">
            <h2 class="sr-only">{{ $block->heading ?: 'Why Shop With Dhansree Trends' }}</h2>
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 sm:gap-6 text-center">
                    <div class="p-3 rounded-xl bg-ivory/50 border border-light-gold/40 shadow-xs hover:border-gold-400 transition-colors">
                        <div class="text-xl sm:text-2xl text-maroon-800 mb-1">✨</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">100% Authentic Quality</h3>
                        <p class="text-[0.6875rem] text-rich-black/65 mt-0.5">Finest pure cotton &amp; certified fabrics</p>
                    </div>
                    <div class="p-3 rounded-xl bg-ivory/50 border border-light-gold/40 shadow-xs hover:border-gold-400 transition-colors">
                        <div class="text-xl sm:text-2xl text-maroon-800 mb-1">🚚</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">Free Express Delivery</h3>
                        <p class="text-[0.6875rem] text-rich-black/65 mt-0.5">On all prepaid orders over ₹999</p>
                    </div>
                    <div class="p-3 rounded-xl bg-ivory/50 border border-light-gold/40 shadow-xs hover:border-gold-400 transition-colors">
                        <div class="text-xl sm:text-2xl text-maroon-800 mb-1">🔄</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">Easy 7-Day Returns</h3>
                        <p class="text-[0.6875rem] text-rich-black/65 mt-0.5">Hassle-free replacement &amp; return</p>
                    </div>
                    <div class="p-3 rounded-xl bg-ivory/50 border border-light-gold/40 shadow-xs hover:border-gold-400 transition-colors">
                        <div class="text-xl sm:text-2xl text-maroon-800 mb-1">🛡️</div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-rich-black">Secure Checkout</h3>
                        <p class="text-[0.6875rem] text-rich-black/65 mt-0.5">UPI, Cards, NetBanking &amp; COD</p>
                    </div>
                </div>
            </div>
        </section>

    {{-- SECTION: INSTAGRAM (Reels & Styles Slider) --}}
    @elseif($blockType === 'INSTAGRAM')
        <!-- Instagram Reels & Styles Single-Row Slider -->
        @if(!empty($feedItems) && $feedItems->isNotEmpty())
            <section class="py-12 md:py-16 bg-white border-t border-b border-light-gold/60 overflow-hidden"
                     x-data="{
                         scrollLeft() {
                             this.$refs.instaSlider.scrollBy({ left: -240, behavior: 'smooth' });
                         },
                         scrollRight() {
                             this.$refs.instaSlider.scrollBy({ left: 240, behavior: 'smooth' });
                         }
                     }">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    
                    <!-- Section Header -->
                    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8">
                        <div class="space-y-1">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-50 border border-rose-200/70 text-rose-700 text-xs font-semibold uppercase tracking-wider">
                                <span class="inline-block size-2 rounded-full bg-gradient-to-tr from-amber-400 via-rose-500 to-purple-600"></span>
                                <span>{{ $block->eyebrow ?: 'As Seen On Instagram • @dhansreetrends' }}</span>
                            </div>
                            <h2 class="font-serif text-3xl sm:text-4xl text-maroon-800 tracking-tight">
                                {{ $block->heading ?: 'Shop Our Instagram Reels & Styles' }}
                            </h2>
                            <p class="text-xs sm:text-sm text-rich-black/70 max-w-xl">
                                {{ $block->body ?: 'Tap any reel to explore trending Jaipur fits, festive styling & shop the exact looks.' }}
                            </p>
                        </div>

                        <!-- Action CTAs & Slider Controls -->
                        <div class="flex items-center gap-2.5 shrink-0">
                            <a href="{{ url($block->primary_path ?: '/instragram') }}"
                               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider text-white bg-maroon-800 hover:bg-maroon-900 transition-all shadow-xs">
                                <span>{{ $block->primary_label ?: 'View All Reels' }} ➔</span>
                            </a>

                            <a href="https://www.instagram.com/dhansreetrends" target="_blank" rel="noopener noreferrer"
                               class="hidden sm:inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold border border-light-gold text-rich-black hover:bg-warm-beige transition-colors">
                                <svg class="size-3.5 fill-current text-rose-600" viewBox="0 0 24 24">
                                    <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                                </svg>
                                <span>Follow</span>
                            </a>

                            <!-- Slider Arrows -->
                            <div class="flex items-center gap-1.5 pl-1">
                                <button type="button" @click="scrollLeft()"
                                        class="size-9 rounded-full border border-light-gold bg-white hover:bg-warm-beige text-rich-black flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                                        title="Scroll Left">
                                    ‹
                                </button>
                                <button type="button" @click="scrollRight()"
                                        class="size-9 rounded-full border border-light-gold bg-white hover:bg-warm-beige text-rich-black flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                                        title="Scroll Right">
                                    ›
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Single Row Horizontal Slider Container -->
                    <div x-ref="instaSlider"
                         class="flex gap-4 sm:gap-5 overflow-x-auto scrollbar-none snap-x snap-mandatory py-2 scroll-smooth -mx-4 px-4 sm:mx-0 sm:px-0">
                        @foreach($feedItems as $item)
                            @php
                                $targetUrl = $item->taggedProduct
                                    ? ($item->taggedProduct->url ?? url('/product/' . $item->taggedProduct->slug))
                                    : url($block->primary_path ?: '/instragram');
                                $hasRealVideo = !empty($item->real_video_url);
                            @endphp
                            <a href="{{ $targetUrl }}"
                               class="insta-slider-card group relative rounded-2xl overflow-hidden bg-warm-beige snap-start border border-light-gold/60 shadow-sm hover:shadow-xl transition-all duration-300 block"
                               x-data="{ isVideoHovered: false }"
                               @mouseenter="isVideoHovered = true; if ($refs.reelVideo) $refs.reelVideo.play();"
                               @mouseleave="isVideoHovered = false; if ($refs.reelVideo) { $refs.reelVideo.pause(); $refs.reelVideo.currentTime = 0; }">
                                
                                @if($hasRealVideo)
                                    <!-- Real Playable Video with auto-play on hover -->
                                    <video x-ref="reelVideo"
                                           poster="{{ $item->display_media_url }}"
                                           playsinline
                                           loop
                                           muted
                                           preload="metadata"
                                           class="w-full h-full object-cover">
                                        @if(!empty($item->taggedProduct?->approved_video?->webm_url))
                                            <source src="{{ $item->taggedProduct->approved_video->webm_url }}" type="video/webm">
                                        @endif
                                        <source src="{{ $item->real_video_url }}" type="video/mp4">
                                    </video>
                                @else
                                    <img src="{{ $item->display_media_url }}"
                                         alt="{{ $item->caption ?: 'Instagram Reel' }}"
                                         class="w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-105"
                                         loading="lazy">
                                @endif

                                <!-- Top Scrim with Reel Icon & Views (Only shown when real video exists) -->
                                <div class="absolute inset-x-0 top-0 p-2.5 sm:p-3 bg-gradient-to-b from-black/60 via-black/20 to-transparent flex items-center justify-between z-10">
                                    @if($hasRealVideo)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-full bg-amber-500/90 text-slate-950 font-bold backdrop-blur-xs text-[10px] sm:text-[11px]">
                                            <span class="text-rose-700">🎬</span>
                                            <span>Model Reel</span>
                                        </span>
                                        <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-white drop-shadow-sm">
                                            <span>▶</span>
                                            <span>{{ $item->formatted_views }}</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-full bg-black/50 text-white backdrop-blur-xs text-[10px] sm:text-[11px] font-semibold">
                                            <span>📸</span>
                                            <span>Look</span>
                                        </span>
                                        <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-white/90 drop-shadow-sm">
                                            @if($item->formatted_views)
                                                <svg class="size-3 text-white/80" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                                </svg>
                                                <span>{{ $item->formatted_views }}</span>
                                            @else
                                                <span>❤️</span>
                                                <span>{{ $item->formatted_likes }}</span>
                                            @endif
                                        </span>
                                    @endif
                                </div>

                                @if($hasRealVideo)
                                    <!-- Center Play Button Overlay on Hover (ONLY shown if product has real video) -->
                                    <div class="absolute inset-0 flex items-center justify-center transition-opacity duration-300 pointer-events-none z-10"
                                         :class="isVideoHovered ? 'opacity-0' : 'opacity-100 sm:opacity-80 group-hover:opacity-100'">
                                        <span class="w-11 h-11 rounded-full bg-black/60 backdrop-blur-md text-white flex items-center justify-center shadow-lg transform group-hover:scale-110 transition-transform">
                                            <svg class="size-5 sm:size-6 fill-white translate-x-0.5" viewBox="0 0 24 24">
                                                <path d="M8 5v14l11-7z"/>
                                            </svg>
                                        </span>
                                    </div>
                                @endif

                                <!-- Bottom Gradient Overlay with Tagged Product, Likes & Caption -->
                                <div class="absolute inset-x-0 bottom-0 p-2.5 sm:p-3 bg-gradient-to-t from-black/85 via-black/50 to-transparent text-white space-y-1.5 z-10">
                                    @if($item->taggedProduct)
                                        <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-white/20 backdrop-blur-md text-white text-[10px] font-semibold border border-white/20 shadow-xs max-w-full">
                                            <span class="truncate">🛍️ {{ $item->taggedProduct->name }}</span>
                                        </div>
                                    @endif

                                    @if($item->caption)
                                        <p class="text-[11px] leading-snug font-medium line-clamp-2 text-white/90 drop-shadow-xs">
                                            {{ $item->caption }}
                                        </p>
                                    @endif

                                    <div class="flex items-center justify-between pt-0.5 text-[10px] text-white/80">
                                        <span class="font-semibold flex items-center gap-1">
                                            <span>❤️</span>
                                            <span>{{ $item->formatted_likes }}</span>
                                        </span>
                                        <span class="text-[10px] font-bold text-amber-300 group-hover:translate-x-0.5 transition-transform flex items-center gap-0.5">
                                            <span>Shop</span>
                                            <span>➔</span>
                                        </span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>

                    <!-- Bottom CTA button for dedicated lookbook -->
                    <div class="mt-8 text-center sm:hidden">
                        <a href="{{ url($block->primary_path ?: '/instragram') }}"
                           class="inline-block w-full py-3 rounded-lg text-xs font-bold uppercase tracking-wider text-white bg-maroon-800 hover:bg-maroon-900 transition-all shadow-xs text-center">
                            View All {{ count($feedItems) }} Looks &amp; Reels ➔
                        </a>
                    </div>

                </div>
            </section>
        @endif
    @endif
@endforeach

<!-- Cross-Hub Spotlight Banner: Authentic Jaipuri Pure Cotton Bedsheets -->
<section class="py-12 md:py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="rounded-3xl text-white p-8 sm:p-12 lg:p-14 relative overflow-hidden shadow-2xl"
         style="background: linear-gradient(135deg, #280407 0%, #440a12 50%, #1a0205 100%); border: 1.5px solid rgba(212, 175, 55, 0.45); box-shadow: 0 20px 50px rgba(40, 4, 7, 0.3);">
        
        <!-- Top Decorative Jaipur Golden Border -->
        <div class="absolute top-0 inset-x-0 h-1.5" style="background: linear-gradient(90deg, #b45309 0%, #fbbf24 50%, #b45309 100%);"></div>

        <!-- Authentic Rajasthani Block Print / Jali Lattice Dot Pattern Grid -->
        <div class="absolute inset-0 pointer-events-none" style="background-image: radial-gradient(#d4af37 1px, transparent 1px); background-size: 24px 24px; opacity: 0.12;"></div>

        <!-- Warm Palace Lighting Glow Accents -->
        <div class="absolute -right-24 -bottom-24 w-96 h-96 rounded-full pointer-events-none" style="background: radial-gradient(circle, rgba(245, 158, 11, 0.22) 0%, transparent 70%); filter: blur(50px);"></div>
        <div class="absolute -left-24 -top-24 w-96 h-96 rounded-full pointer-events-none" style="background: radial-gradient(circle, rgba(225, 29, 72, 0.22) 0%, transparent 70%); filter: blur(50px);"></div>

        <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
            <!-- Left Info Column -->
            <div class="lg:col-span-7 space-y-5">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold tracking-wider uppercase shadow-md"
                     style="background: rgba(0, 0, 0, 0.5); border: 1px solid rgba(245, 158, 11, 0.5); color: #fde68a;">
                    <span class="text-sm">🛏️</span>
                    <span>NEW ARRIVALS • THE JAIPUR HERITAGE LIVING</span>
                </div>

                <h2 class="font-serif text-3xl sm:text-4xl lg:text-5xl font-normal leading-tight text-white" style="text-shadow: 0 2px 10px rgba(0,0,0,0.6);">
                    Royal Comfort, Handcrafted in Jaipur.<br>
                    <span class="italic font-medium" style="color: #fde68a; text-shadow: 0 2px 14px rgba(245, 158, 11, 0.4);">100% Pure Cotton Bedsheets &amp; Pillow Sets.</span>
                </h2>

                <p class="text-sm sm:text-base max-w-xl leading-relaxed" style="color: #ffe4e6; text-shadow: 0 1px 3px rgba(0,0,0,0.5);">
                    Transform your bedroom into a palace sanctuary with authentic Sanganeri and Bagru handblock prints. Woven from 100% breathable pure cotton with fast colors and luxurious 210+ thread count softness.
                </p>

                <!-- Value Features -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 py-1">
                    <div class="rounded-xl p-3 shadow-sm" style="background: rgba(0, 0, 0, 0.4); border: 1px solid rgba(245, 158, 11, 0.35); backdrop-filter: blur(4px);">
                        <span class="text-lg">🌿</span>
                        <h3 class="text-xs font-bold text-white mt-1">100% Cotton</h3>
                        <p class="text-[11px] font-medium" style="color: #fde68a;">210 Thread Count</p>
                    </div>
                    <div class="rounded-xl p-3 shadow-sm" style="background: rgba(0, 0, 0, 0.4); border: 1px solid rgba(245, 158, 11, 0.35); backdrop-filter: blur(4px);">
                        <span class="text-lg">🖨️</span>
                        <h3 class="text-xs font-bold text-white mt-1">Handblock Prints</h3>
                        <p class="text-[11px] font-medium" style="color: #fde68a;">Sanganeri &amp; Bagru</p>
                    </div>
                    <div class="rounded-xl p-3 shadow-sm" style="background: rgba(0, 0, 0, 0.4); border: 1px solid rgba(245, 158, 11, 0.35); backdrop-filter: blur(4px);">
                        <span class="text-lg">👑</span>
                        <h3 class="text-xs font-bold text-white mt-1">King &amp; Queen</h3>
                        <p class="text-[11px] font-medium" style="color: #fde68a;">+2 Pillow Covers</p>
                    </div>
                    <div class="rounded-xl p-3 shadow-sm" style="background: rgba(0, 0, 0, 0.4); border: 1px solid rgba(245, 158, 11, 0.35); backdrop-filter: blur(4px);">
                        <span class="text-lg">🚚</span>
                        <h3 class="text-xs font-bold text-white mt-1">Free Delivery</h3>
                        <p class="text-[11px] font-medium" style="color: #fde68a;">Cash on Delivery</p>
                    </div>
                </div>

                <!-- CTA Buttons -->
                <div class="pt-2 flex flex-wrap gap-4 items-center">
                    <a href="{{ url('/jaipuri-bedsheets') }}"
                       class="px-8 py-3.5 rounded-xl text-slate-950 text-xs sm:text-sm font-extrabold uppercase tracking-wider transition-all shadow-xl hover:-translate-y-0.5 flex items-center gap-2"
                       style="background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%); box-shadow: 0 4px 18px rgba(245, 158, 11, 0.4);">
                        <span>Explore Jaipuri Bedsheets</span>
                        <span>➔</span>
                    </a>
                    <a href="{{ url('/jaipuri-bedsheets') }}"
                       class="px-6 py-3.5 rounded-xl text-xs sm:text-sm font-semibold uppercase tracking-wider transition-all shadow-sm flex items-center gap-1.5"
                       style="background: rgba(0, 0, 0, 0.45); border: 1px solid rgba(245, 158, 11, 0.45); color: #fde68a;">
                        <span>Starting from</span>
                        <strong class="text-white">₹1,039</strong>
                    </a>
                </div>
            </div>

            <!-- Right Preview Showcase Grid -->
            <div class="lg:col-span-5">
                @php
                    $activeBedsheetProducts = \App\Models\Product::with(['images', 'variants.optionValues.option', 'category'])
                        ->where('status', \App\Enums\ProductStatus::ACTIVE)
                        ->where(function($q) {
                            $q->whereHas('category', fn($cq) => $cq->whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])->orWhere('slug', 'like', '%bedsheet%'))
                              ->orWhere('slug', 'like', '%bedsheet%');
                        })
                        ->whereDoesntHave('category', function($q) {
                            $q->whereIn('slug', ['home-essentials', 'smart-gadgets', 'mobile-accessories', 'car-accessories', 'kitchen-essentials', 'home-and-lifestyle'])
                              ->where('slug', 'not like', '%bedsheet%');
                        })
                        ->orderBy('ranking')
                        ->orderByDesc('id')
                        ->take(4)
                        ->get();
                @endphp
                <div class="grid grid-cols-2 gap-3 sm:gap-4">
                    @foreach($activeBedsheetProducts as $bProduct)
                        @php
                            $bVariant = $bProduct->variants->first();
                            $bRawPrice = $bVariant?->price_rupees ?? $bProduct->price_rupees ?? 1299;
                            $bRawMrp = $bVariant?->mrp_rupees ?? $bProduct->mrp_rupees ?? 1799;
                            $bPriceCalc = $store->calculateDiscountedPrice($bRawPrice, $bRawMrp);

                            $bImgUrl = $bProduct->images->first()?->url ?? asset('media/bedsheets/banner.webp');
                            $bSearchText = strtolower($bProduct->name . ' ' . $bProduct->slug . ' ' . ($bProduct->short_description ?? ''));

                            if (str_contains($bSearchText, '120')) {
                                $bTag = 'Super Jumbo 120" × 120"';
                            } elseif (str_contains($bSearchText, '100x108') || str_contains($bSearchText, '108') || str_contains($bSearchText, 'king')) {
                                $bTag = 'King Size 100" × 108"';
                            } elseif (str_contains($bSearchText, 'phookali') || str_contains($bSearchText, 'phoolkali')) {
                                $bTag = 'Phoolkali Floral';
                            } elseif (str_contains($bSearchText, 'sanganeri')) {
                                $bTag = 'Sanganeri Print';
                            } else {
                                $bTag = 'Pure Cotton';
                            }

                            $bTitle = \Illuminate\Support\Str::limit($bProduct->name, 28);
                            if (str_contains($bSearchText, 'super jumbo')) {
                                $bTitle = 'Super Jumbo Cotton Bedsheet';
                            } elseif ($bProduct->id === 61 || str_contains($bProduct->slug, 'with-pillow-cover')) {
                                $bTitle = 'Phoolkali Floral King Bedsheet';
                            } elseif ($bProduct->id === 60 || str_contains($bProduct->slug, 'super-king-bedsheet-set-100x108-inch')) {
                                $bTitle = 'Phoolkali Festive Bedding Set';
                            }
                        @endphp
                        <a href="{{ url('/product/' . $bProduct->slug) }}"
                           class="group relative rounded-2xl overflow-hidden shadow-lg transition-all hover:scale-[1.02]"
                           style="background: #180305; border: 1.5px solid rgba(212, 175, 55, 0.4);">
                            <div class="aspect-4/3 overflow-hidden bg-rose-950">
                                <img src="{{ $bImgUrl }}"
                                     alt="{{ $bProduct->name }}"
                                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                     loading="lazy">
                            </div>
                            <div class="p-2.5 sm:p-3" style="background: linear-gradient(180deg, rgba(20, 2, 4, 0.8) 0%, rgba(12, 1, 2, 0.96) 100%);">
                                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: #fde68a;">{{ $bTag }}</span>
                                <h3 class="text-xs font-bold text-white truncate mt-0.5" title="{{ $bProduct->name }}">{{ $bTitle }}</h3>
                                <div class="flex items-center justify-between mt-1 text-[11px]">
                                    <span class="font-bold" style="color: #fbbf24;">{{ $bPriceCalc['formatted_price'] }} <span class="line-through text-white/50 text-[10px]">{{ $bPriceCalc['formatted_mrp'] }}</span></span>
                                    <span class="font-semibold text-[10px] group-hover:translate-x-0.5 transition-transform" style="color: #fde68a;">View ➔</span>
                                </div>
                            </div>
                        </a>
                    @endforeach

                    @if($activeBedsheetProducts->count() < 4)
                        <a href="{{ url('/jaipuri-bedsheets') }}"
                           class="group relative rounded-2xl overflow-hidden shadow-lg transition-all hover:scale-[1.02]"
                           style="background: #180305; border: 1.5px solid rgba(212, 175, 55, 0.4);">
                            <div class="aspect-4/3 overflow-hidden bg-rose-950 relative">
                                <img src="{{ asset('media/bedsheets/banner.webp') }}"
                                     alt="Explore Jaipuri Bedsheets Collection"
                                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                     loading="lazy">
                                <div class="absolute inset-0 bg-maroon-950/40 flex items-center justify-center">
                                    <span class="px-3 py-1 rounded-full text-[11px] font-bold text-amber-300 bg-black/60 backdrop-blur-xs border border-amber-400/40 shadow-sm">
                                        ✨ 26+ Designs
                                    </span>
                                </div>
                            </div>
                            <div class="p-2.5 sm:p-3" style="background: linear-gradient(180deg, rgba(20, 2, 4, 0.8) 0%, rgba(12, 1, 2, 0.96) 100%);">
                                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: #fde68a;">Jaipuri Heritage</span>
                                <h3 class="text-xs font-bold text-white truncate mt-0.5">Explore All Designs &amp; Sizes</h3>
                                <div class="flex items-center justify-between mt-1 text-[11px]">
                                    <span class="font-bold" style="color: #fbbf24;">From ₹1,039</span>
                                    <span class="font-semibold text-[10px] group-hover:translate-x-0.5 transition-transform" style="color: #fde68a;">View All ➔</span>
                                </div>
                            </div>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

@if(!$quickLinksRendered)
    @include('store.partials.quick-links')
    @php $quickLinksRendered = true; @endphp
@endif

<!-- Brand Craftsmanship / Heritage Narrative -->
<section class="py-12 md:py-16 bg-warm-beige/40 border-t border-light-gold/60">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center space-y-6">
        <span class="text-xs uppercase tracking-[0.2em] text-gold-600 font-semibold">The Dhansree Philosophy</span>
        <h2 class="font-serif text-3xl sm:text-4xl text-maroon-800 leading-snug">
            Crafted for Comfort, Styled for Celebration.
        </h2>
        <p class="text-sm text-rich-black/75 leading-relaxed">
            At Dhansree, we believe that true elegance lies in effortless comfort. Every stitch, paisley print, and embroidered motif is thoughtfully created with breathable natural fabrics so you feel poised from morning meetings to festive family evenings.
        </p>
        <div class="pt-2 flex justify-center items-center gap-8 text-xs font-semibold text-maroon-800 uppercase tracking-wider">
            <span>Natural Fibers</span>
            <span>•</span>
            <span>Artisan Heritage</span>
            <span>•</span>
            <span>Direct to Customer</span>
        </div>
    </div>
</section>
@endsection