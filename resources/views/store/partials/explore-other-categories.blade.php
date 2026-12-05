@php
    $exploreCats = collect($exploreCategories ?? []);
    $exploreCards = collect($exploreProductCards ?? []);
    $meta = is_array($exploreMeta ?? null) ? $exploreMeta : [];
    $isBedsheetExplore = !empty($meta['is_bedsheet']);
    $exploreEyebrow = $meta['eyebrow'] ?? 'Keep Exploring';
    $exploreHeading = $meta['heading'] ?? 'Explore Other Ethnic Collections';
    $exploreSubtitle = $meta['subtitle'] ?? "Switch effortlessly to our other handcrafted women's styles and heritage weaves.";
    $exploreCtaLabel = $meta['cta_label'] ?? 'View All Ethnic Wear';
    $exploreCtaUrl = $meta['cta_url'] ?? url('/women-fashion');
    $exploreProductsEyebrow = $meta['products_eyebrow'] ?? 'More Styles You May Love';
    $exploreProductsHeading = $meta['products_heading'] ?? 'Trending Across Similar Categories';
@endphp

@if($exploreCats->isNotEmpty() || $exploreCards->isNotEmpty())
<section aria-labelledby="explore-other-categories-heading" class="mt-14 pt-12 border-t border-light-gold/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">

        @if($exploreCats->isNotEmpty())
            <div class="space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                    <div>
                        <p class="text-[11px] uppercase tracking-[0.2em] text-gold-600 font-bold">{{ $exploreEyebrow }}</p>
                        <h2 id="explore-other-categories-heading" class="font-serif text-2xl sm:text-3xl text-maroon-800 mt-1">
                            {{ $exploreHeading }}
                        </h2>
                        <p class="text-xs sm:text-sm text-rich-black/65 mt-1">
                            {{ $exploreSubtitle }}
                        </p>
                    </div>
                    <a href="{{ $exploreCtaUrl }}"
                       class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-maroon-800 hover:text-gold-600 transition-colors shrink-0">
                        <span>{{ $exploreCtaLabel }}</span>
                        <span>&rarr;</span>
                    </a>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-5">
                    @foreach($exploreCats as $ec)
                        <a href="{{ $ec['url'] }}"
                           class="group bg-white rounded-2xl overflow-hidden border border-light-gold/80 hover:border-maroon-800/60 shadow-xs hover:shadow-md transition-all flex flex-col">
                            <div class="aspect-[4/3] bg-warm-beige overflow-hidden relative">
                                @if(!empty($ec['image_url']))
                                    <img src="{{ $ec['image_url'] }}"
                                         alt="{{ $ec['name'] }}"
                                         loading="lazy"
                                         class="w-full h-full object-cover {{ $isBedsheetExplore ? 'object-center' : 'object-top' }} group-hover:scale-105 transition-transform duration-500">
                                @else
                                    <div class="w-full h-full flex items-center justify-center bg-gradient-to-br from-warm-beige to-ivory text-maroon-800 font-serif text-lg">
                                        {{ $ec['name'] }}
                                    </div>
                                @endif
                                @if(!empty($ec['starting_price']))
                                    <span class="absolute bottom-2 left-2 px-2.5 py-0.5 rounded-full bg-white/95 backdrop-blur-xs text-[10px] font-bold text-maroon-900 border border-light-gold/70 shadow-xs">
                                        From {{ $ec['starting_price'] }}
                                    </span>
                                @endif
                            </div>
                            <div class="p-3 sm:p-4 flex items-center justify-between gap-2 bg-white">
                                <div class="min-w-0">
                                    <h3 class="font-serif text-sm sm:text-base font-semibold text-rich-black group-hover:text-maroon-800 truncate">
                                        {{ $ec['name'] }}
                                    </h3>
                                    <p class="text-[11px] text-rich-black/55 mt-0.5">
                                        @if(($ec['product_count'] ?? 0) > 0)
                                            {{ $ec['product_count'] }} {{ Str::plural('Design', $ec['product_count']) }}
                                        @else
                                            Pure Cotton Collection
                                        @endif
                                    </p>
                                </div>
                                <span class="size-7 rounded-full bg-warm-beige/70 group-hover:bg-maroon-800 text-maroon-800 group-hover:text-white flex items-center justify-center text-xs font-bold transition-colors shrink-0">
                                    &rarr;
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($exploreCards->isNotEmpty())
            <div class="space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2">
                    <div>
                        <p class="text-[11px] uppercase tracking-[0.2em] text-gold-600 font-bold">{{ $exploreProductsEyebrow }}</p>
                        <h2 class="font-serif text-2xl sm:text-3xl text-rich-black mt-1">
                            {{ $exploreProductsHeading }}
                        </h2>
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 sm:gap-5">
                    @foreach($exploreCards as $rel)
                        @php
                            $relFirstVariant = $rel->firstVariant ?? $rel->variants->whereNull('archived_at')->first();
                            $relVideo = $rel->approved_video;
                        @endphp
                        <div class="group bg-white rounded-xl p-3 border border-light-gold/80 shadow-xs hover:shadow-md transition-all flex flex-col justify-between"
                             x-data="{ isHovered: false }"
                             @mouseenter="isHovered = true; if ($refs.cardVideo) { $refs.cardVideo.play().catch(() => {}); }"
                             @mouseleave="isHovered = false; if ($refs.cardVideo) { $refs.cardVideo.pause(); $refs.cardVideo.currentTime = 0; }">

                            <div>
                                <div class="relative {{ $rel->isSquareCard() ? 'aspect-square' : 'aspect-[4/5]' }} rounded-lg overflow-hidden bg-warm-beige mb-3">
                                    <a href="{{ $rel->url ?? url('/product/' . $rel->slug) }}" class="block w-full h-full relative">
                                        <img src="{{ $rel->primary_image_url }}"
                                             alt="{{ $rel->name }}"
                                             loading="lazy"
                                             class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">
                                        @if($relVideo)
                                            <video x-ref="cardVideo"
                                                   x-show="isHovered"
                                                   playsinline
                                                   loop
                                                   muted
                                                   preload="none"
                                                   class="absolute inset-0 w-full h-full object-cover">
                                                @if($relVideo->webm_url)
                                                    <source src="{{ $relVideo->webm_url }}" type="video/webm">
                                                @endif
                                                <source src="{{ $relVideo->video_url }}" type="video/mp4">
                                            </video>
                                        @endif
                                    </a>

                                    <button type="button"
                                            @click.stop.prevent="toggleWishlist({{ $rel->id }})"
                                            class="absolute top-2 right-2 w-7 h-7 rounded-full bg-white/90 backdrop-blur-xs flex items-center justify-center shadow-xs hover:scale-110 transition-transform z-10"
                                            :title="isInWishlist({{ $rel->id }}) ? 'Remove from wishlist' : 'Add to wishlist'"
                                            :aria-label="isInWishlist({{ $rel->id }}) ? 'Remove from wishlist' : 'Add to wishlist'">
                                        <svg class="w-3.5 h-3.5 transition-colors"
                                             :class="isInWishlist({{ $rel->id }}) ? 'fill-rose-500 text-rose-500' : 'text-slate-400 hover:text-rose-500'"
                                             viewBox="0 0 24 24"
                                             fill="none"
                                             stroke="currentColor"
                                             stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"/>
                                        </svg>
                                    </button>

                                    @if(!empty($rel->color_name))
                                        <div class="absolute bottom-2 left-2 z-10 pointer-events-none max-w-[calc(100%-75px)]">
                                            <span class="px-1.5 py-0.5 rounded-full bg-white/95 backdrop-blur-xs font-bold text-rich-black shadow-xs flex items-center gap-1 border border-light-gold/60 shrink-0"
                                                  style="font-size: 9px; line-height: 1.2;">
                                                <span class="w-1.5 h-1.5 rounded-full border border-black/10 inline-block shrink-0" style="background-color: {{ $rel->color_hex ?? '#8b4513' }};"></span>
                                                <span class="truncate max-w-[50px]">{{ $rel->color_name }}</span>
                                            </span>
                                        </div>
                                    @endif

                                    @if($rel->discount_percentage)
                                        <div class="absolute bottom-2 right-2 z-10 pointer-events-none">
                                            <span class="px-2.5 py-0.5 rounded-full bg-maroon-800 text-white font-bold tracking-tight uppercase shadow-xs inline-block"
                                                  style="font-size: 8.5px; line-height: 1.2;">
                                                {{ $rel->discount_percentage }}% OFF
                                            </span>
                                        </div>
                                    @endif
                                </div>

                                <div class="space-y-1">
                                    <p class="text-[0.625rem] uppercase tracking-wider text-gold-600 font-bold truncate">
                                        {{ $rel->category?->name ?? ($rel->brand ?? 'DHANSREE TRENDS') }}
                                    </p>
                                    <h3 class="text-xs sm:text-sm font-medium text-rich-black leading-snug line-clamp-2 min-h-[2.4rem]"
                                        style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;"
                                        title="{{ $rel->name }}">
                                        <a href="{{ $rel->url ?? url('/product/' . $rel->slug) }}" class="hover:text-maroon-800 transition-colors">
                                            {{ $rel->name }}
                                        </a>
                                    </h3>

                                    <div class="flex items-baseline gap-2 pt-0.5">
                                        <span class="text-sm font-bold text-maroon-800">{{ $rel->formatted_price }}</span>
                                        @if($rel->formatted_mrp)
                                            <del class="text-xs text-rich-black/40">{{ $rel->formatted_mrp }}</del>
                                        @endif
                                        @if($rel->discount_percentage)
                                            <span class="font-bold text-emerald-700" style="font-size: 11px;">{{ $rel->discount_percentage }}% OFF</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3 pt-2 border-t border-light-gold/50">
                                @if($relFirstVariant)
                                    <button type="button"
                                            @click="addToCart({{ $relFirstVariant->id }}, 1)"
                                            class="w-full py-2 rounded-lg border border-maroon-800 text-maroon-800 text-xs font-semibold hover:bg-maroon-800 hover:text-white transition-all flex items-center justify-center gap-1.5 shadow-xs">
                                        <span>+</span>
                                        <span>Quick Add</span>
                                    </button>
                                @else
                                    <a href="{{ $rel->url ?? url('/product/' . $rel->slug) }}"
                                       class="w-full py-2 rounded-lg border border-light-gold text-rich-black/60 text-xs font-semibold text-center block hover:border-maroon-800 hover:text-maroon-800 transition-colors">
                                        View Details
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </div>
</section>
@endif
