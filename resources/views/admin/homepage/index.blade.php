@extends('layouts.admin')

@section('title', 'Home Page Sections')

@section('content')
@php
    $blockLabels = [
        'PROMO_CAROUSEL' => ['title' => 'Hero Banner Carousel', 'badge' => 'bg-amber-100 text-amber-900 border-amber-200', 'desc' => 'Full-bleed top hero slides. Manage slides, mobile/desktop images, and CTAs in Manage Banners.'],
        'STORY_RAIL' => ['title' => 'Circular Category Stories', 'badge' => 'bg-fuchsia-100 text-fuchsia-800 border-fuchsia-200', 'desc' => 'Aachho-style circular gradient-ring category stories below the hero.'],
        'FEATURES' => ['title' => 'Brand Promise USP Strip', 'badge' => 'bg-teal-100 text-teal-800 border-teal-200', 'desc' => '4-column trust & quality strip (Cotton, Shipping, COD, Exchanges).'],
        'PRODUCT_RAIL' => ['title' => 'Curated New Arrivals Tabs', 'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-200', 'desc' => 'Bunai-style tabbed product grid with hover swap & Quick Add.'],
        'CRAFT_GRID' => ['title' => 'Shop By Iconic Print', 'badge' => 'bg-indigo-100 text-indigo-800 border-indigo-200', 'desc' => '4 editorial heritage craft cards (Sanganeri, Bagru, Jaipur Floral, Mughal Gold).'],
        'BEDSHEETS_SPOTLIGHT' => ['title' => 'Jaipuri Bedsheets Spotlight', 'badge' => 'bg-rose-100 text-rose-800 border-rose-200', 'desc' => '50/50 split spotlight featuring Jaipuri Pure Cotton Bedsheets.'],
        'JEWELLERY_SPOTLIGHT' => ['title' => 'Imitation Jewellery Atelier Spotlight', 'badge' => 'bg-amber-100 text-amber-900 border-amber-300', 'desc' => 'Luxury jewellery split spotlight featuring Kundan, AD & Bridal Imitation Jewellery (shown when Jewellery section is live in Settings).'],
        'INSTAGRAM' => ['title' => 'Watch in Motion (Reels)', 'badge' => 'bg-gradient-to-r from-rose-600 to-amber-600 text-white border-0', 'desc' => '5-column vertical fashion reels powered by Video Studio & Instagram Feed.'],
        'OCCASION_GRID' => ['title' => 'Shop By Occasion', 'badge' => 'bg-orange-100 text-orange-800 border-orange-200', 'desc' => '3 editorial occasion cards (Festive, Everyday Cotton, Co-ords).'],
        'REVIEWS_GRID' => ['title' => 'Voices of Dhansree Women', 'badge' => 'bg-yellow-100 text-yellow-800 border-yellow-200', 'desc' => 'Verified customer reviews showcase (auto-pulls approved reviews or custom items).'],
        'NEWSLETTER' => ['title' => 'Newsletter VIP Band', 'badge' => 'bg-red-100 text-red-900 border-red-200', 'desc' => 'Full-width newsletter opt-in section with ₹50 first-order reward.'],
        'HERO' => ['title' => 'Legacy Split Hero', 'badge' => 'bg-purple-100 text-purple-800 border-purple-200', 'desc' => 'Optional secondary editorial showcase block.'],
        'TILE_GRID' => ['title' => 'Legacy Category Tiles', 'badge' => 'bg-blue-100 text-blue-800 border-blue-200', 'desc' => 'Optional category/custom tile grid.'],
        'PROMO_BANNER' => ['title' => 'Legacy Promo Banner', 'badge' => 'bg-slate-100 text-slate-800 border-slate-200', 'desc' => 'Optional full-width promotional banner image or card.'],
    ];
    $itemCapableTypes = ['STORY_RAIL', 'FEATURES', 'CRAFT_GRID', 'OCCASION_GRID', 'TILE_GRID', 'REVIEWS_GRID'];
@endphp

<div class="space-y-6" x-data="{ editingBlock: null, editingItem: null, addingItemBlock: null, openItemsMap: {} }">
    <!-- Header -->
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Home Page Sections</h1>
                <span class="rounded-full bg-amber-500/10 border border-amber-500/20 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                    {{ $blocks->count() }} Sections
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">Manage text, section images, card items, visibility, and sequence for the live storefront homepage.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ url('/') }}" target="_blank"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors shadow-2xs">
                <svg class="size-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                </svg>
                View Live Store
            </a>
            <a href="{{ route('admin.banners.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-semibold tracking-wide uppercase transition-all shadow-sm">
                🖼️ Hero Banners
            </a>
            <a href="{{ route('admin.instagram.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-gradient-to-r from-rose-600 to-amber-600 hover:from-rose-700 hover:to-amber-700 text-white text-xs font-semibold tracking-wide uppercase transition-all shadow-sm">
                📸 Instagram Reels
            </a>
            <a href="{{ route('admin.video-studio.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors shadow-2xs">
                🎬 Video Studio
            </a>
            <a href="{{ route('admin.reviews.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors shadow-2xs">
                ⭐ Reviews
            </a>
            <a href="{{ route('admin.settings.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors shadow-2xs">
                📢 Top Bar &amp; Settings
            </a>
        </div>
    </div>

    <!-- Blocks List -->
    <div class="space-y-4">
        @forelse($blocks as $index => $block)
            @php
                $typeVal = $block->type->value;
                $meta = $blockLabels[$typeVal] ?? ['title' => str_replace('_', ' ', $typeVal), 'badge' => 'bg-slate-100 text-slate-800 border-slate-200', 'desc' => 'Homepage content block'];
                $supportsItems = in_array($typeVal, $itemCapableTypes, true);
                $itemsCount = $block->homeBlockItems->count();
            @endphp
            <div class="rounded-xl border {{ $block->is_visible ? 'border-slate-200/90 bg-white' : 'border-dashed border-slate-300 bg-slate-50/70 opacity-80' }} shadow-xs p-5 transition-all">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <!-- Left: Position & Type Details -->
                    <div class="flex items-start gap-4">
                        <div class="flex flex-col items-center justify-center w-8 h-8 rounded-lg bg-slate-100 text-slate-700 font-bold font-mono text-xs border border-slate-200 shrink-0 select-none">
                            {{ $index + 1 }}
                        </div>

                        @if($block->image_url)
                            <div class="hidden sm:block w-16 h-16 rounded-lg overflow-hidden border border-slate-200 shrink-0 bg-slate-100 shadow-2xs">
                                <img src="{{ $block->image_url }}" alt="Section visual" class="w-full h-full object-cover">
                            </div>
                        @endif

                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold tracking-wider uppercase border {{ $meta['badge'] }}">
                                    {{ $typeVal === 'PRODUCT_RAIL' ? 'PRODUCT RAIL (FEATURED ETHNIC STYLES)' : $meta['title'] }}
                                </span>

                                @if($typeVal === 'PROMO_CAROUSEL')
                                    <a href="{{ route('admin.banners.index') }}"
                                       class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-900 border border-amber-300 hover:bg-amber-100 transition">
                                        Manage Slide Images &amp; Texts ➔
                                    </a>
                                @endif

                                @if($typeVal === 'INSTAGRAM')
                                    <a href="{{ route('admin.instagram.index') }}"
                                       class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-300 hover:bg-rose-100 transition">
                                        Manage Reels &amp; Feed ➔
                                    </a>
                                @endif

                                @if($typeVal === 'PRODUCT_RAIL')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-900 border border-amber-300">
                                        {{ $block->rail_size ?: 15 }} Cards Displayed
                                    </span>
                                @endif

                                @if($supportsItems)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $itemsCount }} {{ $itemsCount === 1 ? 'Card' : 'Cards' }}
                                    </span>
                                @endif

                                @if($block->is_visible)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span> Live on page
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-200 text-slate-600 border border-slate-300">
                                        <span class="size-1.5 rounded-full bg-slate-400"></span> Hidden
                                    </span>
                                @endif
                            </div>

                            <h3 class="text-sm font-bold text-slate-900">
                                {{ $block->heading ?: $meta['title'] }}
                            </h3>

                            @if($block->eyebrow)
                                <p class="text-xs text-amber-700 font-medium tracking-wide uppercase">{{ $block->eyebrow }}</p>
                            @endif

                            <p class="text-xs text-slate-500 line-clamp-1 max-w-2xl">{{ $block->body ?: $meta['desc'] }}</p>

                            @if($block->primary_label || $block->primary_path)
                                <div class="flex items-center gap-2 pt-0.5 text-[11px] text-slate-400">
                                    <span>CTA:</span>
                                    <span class="font-semibold text-slate-700">{{ $block->primary_label ?: 'Button' }}</span>
                                    @if($block->primary_path)
                                        <span class="font-mono text-slate-400">({{ $block->primary_path }})</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Right: Actions -->
                    <div class="flex flex-wrap items-center gap-2 shrink-0 self-end lg:self-center">
                        @if($canEdit)
                            <form method="POST" action="{{ route('admin.homepage.move', ['id' => $block->id, 'direction' => 'up']) }}" class="inline">
                                @csrf
                                <button type="submit" {{ $index === 0 ? 'disabled' : '' }}
                                        class="p-1.5 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 disabled:opacity-30 transition-colors" title="Move Up">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 15.75 7.5-7.5 7.5 7.5" /></svg>
                                </button>
                            </form>

                            <form method="POST" action="{{ route('admin.homepage.move', ['id' => $block->id, 'direction' => 'down']) }}" class="inline">
                                @csrf
                                <button type="submit" {{ $index === $blocks->count() - 1 ? 'disabled' : '' }}
                                        class="p-1.5 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 disabled:opacity-30 transition-colors" title="Move Down">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                                </button>
                            </form>

                            <form method="POST" action="{{ route('admin.homepage.toggle', $block->id) }}" class="inline">
                                @csrf
                                <button type="submit"
                                        class="px-2.5 py-1.5 rounded text-xs font-semibold border transition-colors {{ $block->is_visible ? 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">
                                    {{ $block->is_visible ? 'Hide' : 'Show' }}
                                </button>
                            </form>

                            @if($supportsItems)
                                <button type="button"
                                        @click="openItemsMap[{{ $block->id }}] = !openItemsMap[{{ $block->id }}]"
                                        class="px-3 py-1.5 rounded border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-xs font-semibold transition-colors">
                                    <span x-text="openItemsMap[{{ $block->id }}] ? 'Hide Cards' : 'Manage Cards ({{ $itemsCount }})'"></span>
                                </button>
                            @endif

                            <button type="button" @click="editingBlock = {{ json_encode($block) }}"
                                    class="px-3 py-1.5 rounded bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-2xs transition-colors">
                                Edit Section
                            </button>
                        @endif
                    </div>
                </div>

                <!-- Expandable Cards / Items Manager for Item-Capable Sections -->
                @if($supportsItems)
                    <div x-show="openItemsMap[{{ $block->id }}]" x-cloak class="mt-5 pt-5 border-t border-slate-200 space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Cards &amp; Items in "{{ $block->heading ?: $meta['title'] }}"</h4>
                                <p class="text-[11px] text-slate-500">Upload custom images, change titles, tags, descriptions, and links shown inside this section.</p>
                            </div>
                            @if($canEdit)
                                <button type="button"
                                        @click="addingItemBlock = { id: {{ $block->id }}, title: @js($block->heading ?: $meta['title']), type: @js($typeVal) }"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-2xs">
                                    + Add Card / Item
                                </button>
                            @endif
                        </div>

                        @if($block->homeBlockItems->isEmpty())
                            <div class="p-4 rounded-lg bg-slate-50 border border-dashed border-slate-300 text-xs text-slate-500 text-center">
                                No custom cards saved yet. @if($typeVal === 'REVIEWS_GRID') Approved product reviews are shown automatically, or you can add custom featured cards here. @else Click "+ Add Card / Item" to add items. @endif
                            </div>
                        @else
                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                                @foreach($block->homeBlockItems as $item)
                                    <div class="rounded-lg border border-slate-200 bg-slate-50/60 p-3 flex flex-col justify-between gap-3">
                                        <div class="flex items-start gap-3">
                                            @if($item->image_url)
                                                <img src="{{ $item->image_url }}" alt="{{ $item->label }}" class="w-14 h-16 rounded object-cover border border-slate-200 shrink-0 bg-white">
                                            @elseif($item->icon)
                                                <div class="w-10 h-10 rounded-full bg-white border border-slate-200 flex items-center justify-center text-lg shrink-0">
                                                    {{ $item->icon }}
                                                </div>
                                            @endif
                                            <div class="min-w-0 flex-1 space-y-0.5">
                                                @if($item->icon && $item->image_url)
                                                    <span class="inline-block text-[10px] font-bold uppercase tracking-wider text-amber-700">{{ $item->icon }}</span>
                                                @endif
                                                <p class="text-xs font-bold text-slate-900 truncate">{{ $item->label }}</p>
                                                @if($item->body)
                                                    <p class="text-[11px] text-slate-500 line-clamp-2">{{ $item->body }}</p>
                                                @endif
                                                @if($item->link_path)
                                                    <p class="text-[10px] font-mono text-slate-400 truncate">{{ $item->link_path }}</p>
                                                @endif
                                            </div>
                                        </div>

                                        @if($canEdit)
                                            <div class="flex items-center justify-between pt-2 border-t border-slate-200/80 text-[11px]">
                                                <span class="text-slate-400 font-mono">#{{ $item->position + 1 }}</span>
                                                <div class="flex items-center gap-2">
                                                    <button type="button"
                                                            @click="editingItem = {{ json_encode($item) }}"
                                                            class="px-2.5 py-1 rounded bg-white border border-slate-300 hover:border-slate-500 text-slate-700 font-semibold">
                                                        Edit
                                                    </button>
                                                    <form method="POST" action="{{ route('admin.homepage.items.destroy', $item->id) }}" onsubmit="return confirm('Remove this card from homepage section?');" class="inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="px-2 py-1 rounded bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 font-semibold">
                                                            Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="p-12 text-center rounded-xl border-2 border-dashed border-slate-200 bg-white">
                <p class="text-sm font-semibold text-slate-700">No home page sections found</p>
                <p class="text-xs text-slate-400 mt-1">Configure your home page sections or run migrations.</p>
            </div>
        @endforelse
    </div>

    <!-- Edit Section Modal -->
    <div x-show="editingBlock" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-950/70 transition-opacity" @click="editingBlock = null" aria-hidden="true"></div>
        <div class="relative z-10 flex min-h-screen items-center justify-center p-4">
            <div class="relative w-full max-w-xl my-8 bg-white rounded-2xl text-left shadow-2xl border border-slate-200 overflow-hidden" @click.stop>
                <form method="POST" :action="'{{ url('/admin/homepage/blocks') }}/' + (editingBlock ? editingBlock.id : '')" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <div class="bg-white px-6 pt-5 pb-4 sm:p-6 space-y-4 max-h-[80vh] overflow-y-auto">
                        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">
                                    Edit Section: <span class="text-amber-600" x-text="editingBlock ? editingBlock.type : ''"></span>
                                </h3>
                                <p class="text-xs text-slate-500 mt-0.5">Update titles, copy, button links, and section image.</p>
                            </div>
                            <button type="button" @click="editingBlock = null" class="text-slate-400 hover:text-slate-700 p-1">
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                            </button>
                        </div>

                        <template x-if="editingBlock && editingBlock.image_url">
                            <div class="flex items-center justify-between gap-3 p-3 bg-amber-50/60 border border-amber-200/80 rounded-xl">
                                <div class="flex items-center gap-3">
                                    <img :src="editingBlock.image_url" alt="Current visual" class="w-16 h-16 rounded-lg object-cover border border-amber-300 shrink-0">
                                    <div class="space-y-0.5">
                                        <p class="text-xs font-bold text-amber-950">Current Section Image</p>
                                        <p class="text-[11px] text-slate-600">Upload a new file or paste URL below to replace.</p>
                                    </div>
                                </div>
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-rose-700 cursor-pointer shrink-0">
                                    <input type="checkbox" name="clear_image" value="1" class="rounded border-rose-300 text-rose-600">
                                    <span>Remove</span>
                                </label>
                            </div>
                        </template>

                        <template x-if="editingBlock && editingBlock.type === 'PRODUCT_RAIL'">
                            <div class="p-4 bg-gradient-to-r from-amber-50 to-orange-50/50 border border-amber-200/90 rounded-xl space-y-2">
                                <label class="block text-xs font-bold text-amber-950">Product Cards to Display (Count)</label>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <input type="number" min="1" max="100" name="rail_size" x-model="editingBlock.rail_size"
                                           class="w-24 px-3 py-1.5 bg-white border border-amber-300 rounded-lg text-sm font-bold text-amber-900 text-center">
                                    @foreach([8, 10, 12, 15, 20] as $preset)
                                        <button type="button" @click="editingBlock.rail_size = {{ $preset }}" class="text-[11px] px-2.5 py-1 bg-white border border-slate-300 hover:border-amber-500 rounded-lg font-bold">{{ $preset }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </template>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Eyebrow / Subheading</label>
                            <input type="text" name="eyebrow" :value="editingBlock ? editingBlock.eyebrow : ''"
                                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Section Heading / Title</label>
                            <input type="text" name="heading" :value="editingBlock ? editingBlock.heading : ''"
                                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Body / Description</label>
                            <textarea name="body" rows="2" :value="editingBlock ? editingBlock.body : ''"
                                      class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900"></textarea>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Primary Button Label</label>
                                <input type="text" name="primary_label" :value="editingBlock ? editingBlock.primary_label : ''"
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Primary Button URL</label>
                                <input type="text" name="primary_path" :value="editingBlock ? editingBlock.primary_path : ''"
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Secondary Button Label</label>
                                <input type="text" name="secondary_label" :value="editingBlock ? editingBlock.secondary_label : ''"
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Secondary Button URL</label>
                                <input type="text" name="secondary_path" :value="editingBlock ? editingBlock.secondary_path : ''"
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                            </div>
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-200">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Section Image (WebP / JPG / PNG)</label>
                                <input type="file" name="image" accept="image/*"
                                       class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Or Direct Image URL / Path</label>
                                <input type="text" name="image_url_direct" :value="editingBlock ? editingBlock.image_storage_key : ''" placeholder="/images/bedsheets/banner.webp or https://..."
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Optional Mobile Image Override</label>
                                <input type="file" name="mobile_image" accept="image/*"
                                       class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700">
                            </div>
                        </div>
                    </div>

                    <div class="bg-slate-50 px-6 py-3.5 flex items-center justify-end gap-3 border-t border-slate-200">
                        <button type="button" @click="editingBlock = null" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold shadow-xs">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Card / Item Modal -->
    <div x-show="editingItem" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-950/70" @click="editingItem = null"></div>
        <div class="relative z-10 flex min-h-screen items-center justify-center p-4">
            <div class="relative w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden" @click.stop>
                <form method="POST" :action="'{{ url('/admin/homepage/items') }}/' + (editingItem ? editingItem.id : '')" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 class="text-base font-bold text-slate-900">Edit Card / Item</h3>
                            <button type="button" @click="editingItem = null" class="text-slate-400 hover:text-slate-700 p-1">✕</button>
                        </div>

                        <template x-if="editingItem && editingItem.image_url">
                            <div class="flex items-center gap-3 p-2.5 bg-slate-50 border border-slate-200 rounded-lg">
                                <img :src="editingItem.image_url" class="w-14 h-16 rounded object-cover border">
                                <span class="text-xs text-slate-500">Current Card Image</span>
                            </div>
                        </template>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Title / Label *</label>
                            <input type="text" name="label" required :value="editingItem ? editingItem.label : ''"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tag / Eyebrow / Emoji</label>
                                <input type="text" name="icon" :value="editingItem ? editingItem.icon : ''" placeholder="e.g. Handblock Heritage"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Order Position</label>
                                <input type="number" name="position" min="0" :value="editingItem ? editingItem.position : 0"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Subtitle / Description / CTA Text</label>
                            <textarea name="body" rows="2" :value="editingItem ? editingItem.body : ''"
                                      class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Link Path</label>
                            <input type="text" name="link_path" :value="editingItem ? editingItem.link_path : ''" placeholder="/anarkali-kurta-sets"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-200">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Upload New Card Image</label>
                                <input type="file" name="image" accept="image/*" class="w-full text-xs text-slate-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Or Direct Image URL / Path</label>
                                <input type="text" name="image_url_direct" :value="editingItem ? editingItem.image_storage_key : ''" placeholder="/images/bedsheets/... or https://..."
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                            </div>
                        </div>
                    </div>
                    <div class="bg-slate-50 px-6 py-3.5 flex justify-end gap-3 border-t border-slate-200">
                        <button type="button" @click="editingItem = null" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold">Save Card</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Card / Item Modal -->
    <div x-show="addingItemBlock" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-950/70" @click="addingItemBlock = null"></div>
        <div class="relative z-10 flex min-h-screen items-center justify-center p-4">
            <div class="relative w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden" @click.stop>
                <form method="POST" :action="'{{ url('/admin/homepage/blocks') }}/' + (addingItemBlock ? addingItemBlock.id : '') + '/items'" enctype="multipart/form-data">
                    @csrf
                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 class="text-base font-bold text-slate-900">
                                Add Card to <span class="text-amber-600" x-text="addingItemBlock ? addingItemBlock.title : ''"></span>
                            </h3>
                            <button type="button" @click="addingItemBlock = null" class="text-slate-400 hover:text-slate-700 p-1">✕</button>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Title / Label *</label>
                            <input type="text" name="label" required placeholder="e.g. Festive Anarkalis"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tag / Eyebrow / Emoji</label>
                                <input type="text" name="icon" placeholder="e.g. Jaipur Craft"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Order Position</label>
                                <input type="number" name="position" min="0" placeholder="Auto"
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Subtitle / Description</label>
                            <textarea name="body" rows="2" placeholder="Optional description..."
                                      class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Link Path</label>
                            <input type="text" name="link_path" placeholder="/anarkali-kurta-sets"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-200">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Card Image</label>
                                <input type="file" name="image" accept="image/*" class="w-full text-xs text-slate-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Or Direct Image URL / Path</label>
                                <input type="text" name="image_url_direct" placeholder="/images/bedsheets/... or https://..."
                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                            </div>
                        </div>
                    </div>
                    <div class="bg-slate-50 px-6 py-3.5 flex justify-end gap-3 border-t border-slate-200">
                        <button type="button" @click="addingItemBlock = null" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Add Card</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
