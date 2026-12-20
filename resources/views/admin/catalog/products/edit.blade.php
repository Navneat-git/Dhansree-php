@extends('layouts.admin')

@section('title', 'Manage Product - ' . $product->name)

@section('content')
<div class="max-w-6xl mx-auto space-y-6" x-data="{ 
    activeTab: '{{ session('active_tab', request()->query('tab')) }}' || (new URLSearchParams(window.location.search).get('tab')) || 'details',
    setTab(t) {
        this.activeTab = t;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', t);
        window.history.replaceState({}, '', url.toString());
    }
}" x-init="$watch('activeTab', val => {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', val);
    window.history.replaceState({}, '', url.toString());
})">
    <!-- Breadcrumb -->
    <div class="flex items-center gap-2 text-sm text-slate-500">
        <a href="{{ route('admin.products.index') }}" class="hover:text-amber-600 transition-colors">Products</a>
        <span>&rsaquo;</span>
        <span class="text-slate-800 font-medium truncate max-w-sm">{{ $product->name }}</span>
    </div>

    @php
        $savedDefaultCostRupees = $product->default_cost_paise !== null ? ($product->default_cost_paise / 100) : null;
        $savedDefaultPriceRupees = $product->default_price_paise !== null ? ($product->default_price_paise / 100) : null;
        $savedDefaultMrpRupees = $product->default_mrp_paise !== null ? ($product->default_mrp_paise / 100) : null;
        $savedDefaultStock = $product->default_stock;

        $liveVariantsForSummary = $product->variants->whereNull('archived_at');
        $costValuesForSummary = $liveVariantsForSummary->pluck('cost_rupees')->filter(fn($c) => $c !== null);
        $minCostSummary = $costValuesForSummary->min() ?? $savedDefaultCostRupees;
        $maxCostSummary = $costValuesForSummary->max() ?? $savedDefaultCostRupees;
        $costSummaryLabel = ($minCostSummary === null)
            ? 'Not set'
            : ($minCostSummary == $maxCostSummary
                ? '₹' . number_format((float) $minCostSummary, 0)
                : '₹' . number_format((float) $minCostSummary, 0) . '–₹' . number_format((float) $maxCostSummary, 0));

        $priceValuesForSummary = $liveVariantsForSummary->pluck('price_rupees')->filter(fn($p) => $p !== null);
        $minPriceSummary = $priceValuesForSummary->min() ?? $product->min_price_rupees ?? $savedDefaultPriceRupees ?? 0;
        $maxPriceSummary = $priceValuesForSummary->max() ?? $savedDefaultPriceRupees ?? $minPriceSummary;
        $priceSummaryLabel = $minPriceSummary == $maxPriceSummary
            ? '₹' . number_format((float) $minPriceSummary, 0)
            : '₹' . number_format((float) $minPriceSummary, 0) . '–₹' . number_format((float) $maxPriceSummary, 0);

        $mrpValuesForSummary = $liveVariantsForSummary->pluck('mrp_rupees')->filter(fn($m) => $m !== null);
        $minMrpSummary = $mrpValuesForSummary->min() ?? $savedDefaultMrpRupees;
        $maxMrpSummary = $mrpValuesForSummary->max() ?? $savedDefaultMrpRupees;
        $mrpSummaryLabel = ($minMrpSummary === null)
            ? '—'
            : ($minMrpSummary == $maxMrpSummary
                ? '₹' . number_format((float) $minMrpSummary, 0)
                : '₹' . number_format((float) $minMrpSummary, 0) . '–₹' . number_format((float) $maxMrpSummary, 0));

        $actualMinCalc = $minPriceSummary > 0 ? $store->calculateDiscountedPrice((float) $minPriceSummary, $minMrpSummary ? (float) $minMrpSummary : null) : null;
        $actualMaxCalc = $maxPriceSummary > 0 ? $store->calculateDiscountedPrice((float) $maxPriceSummary, $maxMrpSummary ? (float) $maxMrpSummary : null) : null;
        $actualPriceSummaryLabel = !$actualMinCalc
            ? '—'
            : ($actualMinCalc['discounted_price'] == ($actualMaxCalc['discounted_price'] ?? $actualMinCalc['discounted_price'])
                ? '₹' . number_format((float) $actualMinCalc['discounted_price'], 0)
                : '₹' . number_format((float) $actualMinCalc['discounted_price'], 0) . '–₹' . number_format((float) $actualMaxCalc['discounted_price'], 0));

        $defaultMatrixCost = $minCostSummary;
        $defaultMatrixPrice = $product->min_price_rupees ?? $savedDefaultPriceRupees ?? 699;
        $defaultMatrixMrp = $product->mrp_rupees ?? $savedDefaultMrpRupees ?? 1299;
        $defaultMatrixStock = $savedDefaultStock ?? 10;
    @endphp

    <!-- Header & Action Bar -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-slate-200 pb-5">
        <div class="space-y-1.5 min-w-0">
            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 truncate">{{ $product->name }}</h1>
                @if($product->status->value === 'ACTIVE')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Active
                    </span>
                @elseif($product->status->value === 'DRAFT')
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                        Draft
                    </span>
                @else
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                        Archived
                    </span>
                @endif
            </div>

            <div class="flex items-center gap-3 text-xs text-slate-500 flex-wrap">
                <span>Category: <strong class="text-slate-700">{{ $product->category?->name ?? 'Unassigned' }}</strong></span>
                <span>&bull;</span>
                <span>Slug: <a href="{{ url('/product/' . $product->slug) }}" target="_blank" class="text-amber-700 hover:underline font-mono">/product/{{ $product->slug }}</a></span>
                <span>&bull;</span>
                <span>{{ $product->variants->count() }} Variants</span>
                <span>&bull;</span>
                <span>{{ $product->images->count() }} Images</span>
                <span>&bull;</span>
                <button type="button" @click="setTab('variants')" class="inline-flex items-center gap-1 hover:text-amber-700 transition-colors" title="View or update cost price per variant">
                    <span>Cost:</span>
                    <strong class="{{ $costValuesForSummary->isEmpty() ? 'text-amber-700' : 'text-slate-800' }}">{{ $costSummaryLabel }}</strong>
                </button>
            </div>
        </div>

        <!-- Publish / Lifecycle Controls -->
        <div class="flex items-center gap-2 shrink-0">
            @if($product->status->value === 'DRAFT')
                <form method="POST" action="{{ route('admin.products.publish', $product) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs shadow-xs transition-all">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Publish Product
                    </button>
                </form>
            @elseif($product->status->value === 'ACTIVE')
                <form method="POST" action="{{ route('admin.products.unpublish', $product) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-semibold transition-colors shadow-2xs">
                        Unpublish (Revert to Draft)
                    </button>
                </form>
            @endif

            <a href="{{ route('admin.meta-ads.index', ['product_id' => $product->id]) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-300 text-xs font-semibold transition-colors shadow-2xs"
               title="Generate Meta Ad Copy & Shop Now CTA with AI">
                <svg class="w-3.5 h-3.5 text-blue-600 fill-current" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                <span>Create Meta Ad</span>
            </a>

            <button type="button"
                    onclick="copyProductLink('{{ url('/product/' . $product->slug) }}', this)"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-semibold transition-colors shadow-2xs"
                    title="Copy direct product link to send to customer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                <span class="btn-text">Copy Link</span>
            </button>

            <a href="{{ url('/product/' . $product->slug) }}" target="_blank"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-semibold transition-colors shadow-2xs">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                Preview Store
            </a>
        </div>
    </div>

    <!-- Publish Issues Checklist Banner (if any) -->
    @if(!empty($publishIssues))
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-2">
            <div class="flex items-center gap-2 text-amber-900 font-bold text-xs">
                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                Publish Requirements Checklist ({{ count($publishIssues) }} pending):
            </div>
            <ul class="text-xs text-amber-800 space-y-1 list-disc pl-5">
                @foreach($publishIssues as $issue)
                    <li>{{ $issue['message'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Navigation Tabs -->
    <div class="flex items-center gap-2 border-b border-slate-200 overflow-x-auto text-xs font-semibold">
        <button type="button" @click="setTab('details')"
                :class="activeTab === 'details' ? 'border-amber-600 text-amber-700 bg-amber-50/60' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 rounded-t-md">
            Details & SEO
        </button>
        <button type="button" @click="setTab('variants')"
                :class="activeTab === 'variants' ? 'border-amber-600 text-amber-700 bg-amber-50/60' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 rounded-t-md">
            Variants & Stock
            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 text-[10px] text-slate-700">{{ $product->variants->count() }}</span>
        </button>
        <button type="button" @click="setTab('media')"
                :class="activeTab === 'media' ? 'border-amber-600 text-amber-700 bg-amber-50/60' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 rounded-t-md">
            Media & Images
            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 text-[10px] text-slate-700">
                {{ $product->images->count() }}@if($product->videos->count() > 0) + {{ $product->videos->count() }}v @endif
            </span>
        </button>
        <button type="button" @click="setTab('attributes')"
                :class="activeTab === 'attributes' ? 'border-amber-600 text-amber-700 bg-amber-50/60' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 rounded-t-md">
            Specifications
            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 text-[10px] text-slate-700">{{ $product->productAttributes->count() }}</span>
        </button>
        <button type="button" @click="setTab('faqs')"
                :class="activeTab === 'faqs' ? 'border-amber-600 text-amber-700 bg-amber-50/60' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 rounded-t-md">
            FAQs
            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 text-[10px] text-slate-700">{{ ($productContent?->faq_mode === 'CUSTOM') ? $customFaqs->count() : ($productContent?->faq_mode === 'NONE' ? 'Off' : 'Default') }}</span>
        </button>
        <button type="button" @click="setTab('quick-links')"
                :class="activeTab === 'quick-links' ? 'border-amber-600 text-amber-700 bg-amber-50/60' : 'border-transparent text-slate-600 hover:text-slate-900'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 rounded-t-md">
            Quick Links
            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 text-[10px] text-slate-700">{{ $productContent?->quick_links_mode ?: 'INHERIT' }}</span>
        </button>
        <button type="button" @click="setTab('danger')"
                :class="activeTab === 'danger' ? 'border-rose-600 text-rose-700 bg-rose-50/60' : 'border-transparent text-slate-600 hover:text-rose-600'"
                class="px-4 py-2.5 border-b-2 transition-all flex items-center gap-2 ml-auto text-rose-600 rounded-t-md">
            Danger Zone
        </button>
    </div>

    <!-- TAB 1: DETAILS & SEO -->
    <div x-show="activeTab === 'details'" class="space-y-6">
        <form method="POST" action="{{ route('admin.products.update', $product) }}" class="space-y-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="version" value="{{ $product->version }}">

            <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-200/80 pb-3">Product Information</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Product Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $product->name) }}" required maxlength="150"
                               class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        @error('name')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">URL Slug (301 redirect created on change)</label>
                        <div id="edit-slug-wrapper" class="flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden focus-within:border-amber-500 focus-within:ring-1 focus-within:ring-amber-500 shadow-2xs transition-colors">
                            <span class="px-3 text-xs text-slate-400 font-mono select-none bg-slate-50 border-r border-slate-200 py-2.5">/product/</span>
                            <input type="text" name="slug" id="edit-product-slug" value="{{ old('slug', $product->slug) }}" maxlength="100"
                                   data-check-url="{{ route('admin.products.check-slug') }}"
                                   data-ignore-id="{{ $product->id }}"
                                   data-original-slug="{{ $product->slug }}"
                                   class="w-full py-2.5 px-3 bg-transparent text-sm text-slate-900 font-mono focus:outline-none">
                        </div>
                        @error('slug')<p class="text-xs text-rose-600 mt-1 font-medium">{{ $message }}</p>@enderror
                        <p id="edit-slug-availability-status" class="text-[11px] text-slate-500 mt-1"></p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Category</label>
                        <select name="category_id" class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                            <option value="">Select Category...</option>
                            @foreach($categoryOptions as $opt)
                                <option value="{{ $opt['id'] }}" {{ old('category_id', $product->category_id) == $opt['id'] ? 'selected' : '' }}>
                                    {{ str_repeat('— ', $opt['depth'] - 1) }}{{ $opt['name'] }} ({{ $opt['label'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Brand</label>
                        <input type="text" name="brand" value="{{ old('brand', $product->brand) }}" maxlength="80"
                               class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Display Ranking / Priority</label>
                        <input type="number" name="ranking" value="{{ old('ranking', $product->ranking) }}" min="1" max="999999" placeholder="e.g. 1 (highest), 2, 3..."
                               class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        <p class="text-[11px] text-slate-500 mt-1">Products with ranking 1, 2, 3... appear first on the New Arrivals section and listing pages. Leave blank for unranked.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Card Image Aspect Ratio</label>
                        <select name="card_shape" class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                            <option value="PORTRAIT" {{ old('card_shape', $product->card_shape ?? 'PORTRAIT') === 'PORTRAIT' ? 'selected' : '' }}>Portrait (4:5 — 800×1000 / 1600×2000 Fashion & Tall Linen)</option>
                            <option value="SQUARE" {{ old('card_shape', $product->card_shape ?? 'PORTRAIT') === 'SQUARE' ? 'selected' : '' }}>Square (1:1 — 1000×1000 Square Bedsheets & Flatlays)</option>
                        </select>
                        <p class="text-[11px] text-slate-500 mt-1">Select Square (1000×1000) or Portrait (800×1000) based on your uploaded bedsheet or apparel image size.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">HSN Code</label>
                        <input type="text" name="hsn_code" value="{{ old('hsn_code', $product->hsn_code) }}" maxlength="8"
                               class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm font-mono text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        <p class="text-[11px] text-slate-500 mt-1">4, 6, or 8 digits. Required on GST tax invoices.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">GST Rate</label>
                        <select name="gst_rate_bps" class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                            <option value="">Inherit Store Default ({{ ($store->default_gst_rate_bps ?? 1800) / 100 }}%)</option>
                            <option value="500" {{ old('gst_rate_bps', $product->gst_rate_bps) === 500 ? 'selected' : '' }}>5% (Apparel &le; ₹1000)</option>
                            <option value="1200" {{ old('gst_rate_bps', $product->gst_rate_bps) === 1200 ? 'selected' : '' }}>12% (Apparel &gt; ₹1000)</option>
                            <option value="1800" {{ old('gst_rate_bps', $product->gst_rate_bps) === 1800 ? 'selected' : '' }}>18% (Standard / Gadgets)</option>
                            <option value="2800" {{ old('gst_rate_bps', $product->gst_rate_bps) === 2800 ? 'selected' : '' }}>28% (Luxury)</option>
                            <option value="0" {{ old('gst_rate_bps', $product->gst_rate_bps) === 0 ? 'selected' : '' }}>0% (Exempt)</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50/80 p-4 flex flex-wrap items-center justify-between gap-4">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 flex-1 min-w-[260px]">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Cost Price</p>
                                <p class="text-sm font-bold {{ $costValuesForSummary->isEmpty() ? 'text-amber-700' : 'text-slate-900' }} mt-0.5">{{ $costSummaryLabel }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Catalog Price</p>
                                <p class="text-sm font-bold text-slate-900 mt-0.5">{{ $priceSummaryLabel }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">MRP</p>
                                <p class="text-sm font-bold text-slate-700 mt-0.5">{{ $mrpSummaryLabel }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">
                                    Actual Price{{ !empty($defaultCouponConfig) ? ' (' . $defaultCouponConfig['code'] . ')' : '' }}
                                </p>
                                <p class="text-sm font-extrabold text-emerald-700 mt-0.5">{{ $actualPriceSummaryLabel }}</p>
                            </div>
                        </div>
                        <button type="button" @click="setTab('variants')"
                                class="px-3 py-1.5 rounded-lg bg-white hover:bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold shadow-2xs transition-colors shrink-0">
                            Edit Cost &amp; Prices per Variant &rarr;
                        </button>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Short Description</label>
                        <input type="text" name="short_description" value="{{ old('short_description', $product->short_description) }}" maxlength="300"
                               class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    </div>

                    @include('admin.catalog.partials.rich-description-helpers')
                    <div class="sm:col-span-2"
                         x-data="{
                             editorEl: null,
                             init() {
                                 this.editorEl = this.$refs.richEditDesc;
                                 const raw = this.$refs.hiddenDesc.value || '';
                                 this.editorEl.innerHTML = window.DhansreeRichEditor.normalizeHtml(raw);
                             },
                             sync() {
                                 this.$refs.hiddenDesc.value = window.DhansreeRichEditor.normalizeHtml(this.editorEl.innerHTML);
                             },
                             cmd(c) {
                                 window.DhansreeRichEditor.applyCommand(this.editorEl, c, (val) => {
                                     this.$refs.hiddenDesc.value = val;
                                 });
                             }
                         }">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label class="block text-xs font-semibold text-slate-700">Full Description</label>
                            <span class="text-[11px] text-slate-400">Visual editor &mdash; bold &amp; bullets display on website</span>
                        </div>
                        <div class="rounded-lg border border-slate-300 bg-white overflow-hidden focus-within:border-amber-500 focus-within:ring-1 focus-within:ring-amber-500 shadow-2xs">
                            <div class="flex flex-wrap items-center gap-1 px-2.5 py-1.5 bg-slate-50 border-b border-slate-200 text-xs">
                                <button type="button" @mousedown.prevent="cmd('bold')" class="px-2 py-1 rounded hover:bg-slate-200 font-bold text-slate-800" title="Bold">B</button>
                                <button type="button" @mousedown.prevent="cmd('italic')" class="px-2 py-1 rounded hover:bg-slate-200 italic font-serif text-slate-800" title="Italic">I</button>
                                <span class="w-px h-4 bg-slate-300 mx-0.5"></span>
                                <button type="button" @mousedown.prevent="cmd('insertUnorderedList')" class="px-2 py-1 rounded hover:bg-slate-200 font-medium text-slate-700" title="Bullet List">&bull; List</button>
                                <button type="button" @mousedown.prevent="cmd('insertOrderedList')" class="px-2 py-1 rounded hover:bg-slate-200 font-medium text-slate-700" title="Numbered List">1. List</button>
                                <span class="w-px h-4 bg-slate-300 mx-0.5"></span>
                                <button type="button" @mousedown.prevent="cmd('clearFormat')" class="px-2 py-1 rounded hover:bg-slate-200 text-[11px] text-slate-500" title="Clear Formatting">Clear</button>
                            </div>
                            <div x-ref="richEditDesc"
                                 contenteditable="true"
                                 @input="sync()"
                                 @blur="sync()"
                                 class="min-h-[140px] max-h-[340px] overflow-y-auto px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none leading-relaxed [&_p]:mb-2 [&_p:last-child]:mb-0 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:mb-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_li]:my-0.5 [&_strong]:font-bold [&_em]:italic"></div>
                        </div>
                        <textarea x-ref="hiddenDesc" name="description" class="hidden">{{ old('description', $product->description) }}</textarea>
                    </div>
                </div>
            </div>

            <!-- SEO Card -->
            <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-4">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-200/80 pb-3">Search Engine Optimization (SEO)</h2>

                <div class="p-4 rounded-lg bg-slate-50 border border-slate-200 font-sans space-y-1">
                    <div class="text-xs text-slate-500 font-mono">https://dhansree.com &rsaquo; product &rsaquo; <span>{{ $product->slug }}</span></div>
                    <div class="text-base text-blue-700 font-medium hover:underline">{{ $product->seo_title ?: $product->name . ' | Dhansree' }}</div>
                    <div class="text-xs text-slate-600 line-clamp-2">{{ $product->seo_description ?: Str::limit($product->short_description ?: $product->description, 160) }}</div>
                </div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">SEO Title</label>
                        <input type="text" name="seo_title" value="{{ old('seo_title', $product->seo_title) }}" maxlength="120"
                               class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">SEO Meta Description</label>
                        <textarea name="seo_description" rows="2" maxlength="320"
                                  class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">{{ old('seo_description', $product->seo_description) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3">
                <button type="submit" class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-sm shadow-xs transition-all">
                    Save Details
                </button>
            </div>
        </form>
    </div>

    <!-- TAB 2: VARIANTS & INVENTORY -->
    <div x-show="activeTab === 'variants'" class="space-y-6">
        <!-- Options Configurator Card -->
        @php
            $existingOptions = $product->options->map(function($o) {
                return [
                    'name' => (string) $o->name,
                    'values' => (string) $o->values->pluck('value')->implode(', ')
                ];
            })->values()->all();
        @endphp
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-4" x-data="{
            options: {{ json_encode($existingOptions) }},
            addOption(name = '', values = '') {
                if (this.options.length >= 3) {
                    alert('Maximum 3 option types allowed per product (e.g. Size, Color, Style).');
                    return;
                }
                this.options.push({ name: name, values: values });
            },
            removeOption(index) {
                this.options.splice(index, 1);
            }
        }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200/80 pb-3 gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Product Option Dimensions</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Define option types (e.g. Size, Color, Storage, Model) and values to create multi-variant matrices.</p>
                </div>
                <button type="button" @click="addOption('', '')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs transition-all shadow-2xs self-start sm:self-auto">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add Option Type
                </button>
            </div>

            <!-- Quick option suggestions -->
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Quick Suggestions:</span>
                <button type="button" @click="addOption('Size', 'S, M, L, XL, XXL')" class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 font-medium border border-slate-200">+ Size</button>
                <button type="button" @click="addOption('Color', 'Black, White, Blue, Red')" class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 font-medium border border-slate-200">+ Color</button>
                <button type="button" @click="addOption('Material', 'Leather, Fabric, Silicone')" class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 font-medium border border-slate-200">+ Material</button>
                <button type="button" @click="addOption('Model', 'iPhone 15, iPhone 16')" class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 font-medium border border-slate-200">+ Model</button>
                <button type="button" @click="addOption('Capacity', '64GB, 128GB, 256GB')" class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 font-medium border border-slate-200">+ Capacity</button>
            </div>

            <form method="POST" action="{{ route('admin.products.sync-options', $product) }}" class="space-y-4">
                @csrf
                <div class="space-y-3" id="options-container">
                    <template x-for="(opt, index) in options" :key="index">
                        <div class="flex items-center gap-3 p-3 bg-slate-50 rounded-lg border border-slate-200">
                            <span class="text-xs font-mono font-bold text-slate-400 w-5 text-center" x-text="index + 1"></span>
                            <div class="w-1/3 min-w-[140px]">
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Option Name</label>
                                <input type="text" :name="'options[' + index + '][name]'" x-model="opt.name" placeholder="e.g. Size or Color" required
                                       class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded text-xs font-semibold text-slate-900 shadow-2xs">
                            </div>
                            <div class="flex-1">
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Values (comma-separated)</label>
                                <input type="text" :name="'options[' + index + '][values]'" x-model="opt.values" placeholder="e.g. S, M, L, XL or Black, Blue, Gold" required
                                       class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                            </div>
                            <button type="button" @click="removeOption(index)"
                                    class="p-1.5 mt-4 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded transition-colors" title="Remove this option type">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                            </button>
                        </div>
                    </template>

                    <div x-show="options.length === 0" class="p-6 text-center border-2 border-dashed border-slate-200 rounded-xl bg-slate-50/50">
                        <p class="text-sm font-medium text-slate-600">No option types configured</p>
                        <p class="text-xs text-slate-400 mt-1">Click "Add Option Type" to add dimensions like Color, Style, or Size.</p>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold transition-colors shadow-2xs">
                        Save Options
                    </button>
                    <span class="text-xs text-slate-500" x-text="options.length + ' option type(s)'"></span>
                </div>
            </form>

            @if($product->options->isNotEmpty())
                @php
                    $resolvedBaseSku = $suggestedBaseSku ?? ($product->default_sku ?: '');
                @endphp
                <div class="border-t border-slate-200/80 pt-4">
                    <form method="POST" action="{{ route('admin.products.generate-variants', $product) }}" class="flex items-end gap-3 flex-wrap">
                        @csrf
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Base SKU Prefix</label>
                            <input type="text" name="base_sku" value="{{ old('base_sku', $resolvedBaseSku) }}" placeholder="e.g. DSGES-S2-11102602-RED" class="w-48 px-3 py-1.5 bg-white border border-slate-300 rounded text-xs font-mono uppercase text-slate-900 shadow-2xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Default Cost (₹)</label>
                            <input type="number" step="0.01" min="0" name="cost_rupees" value="{{ old('cost_rupees', $defaultMatrixCost) }}" placeholder="Optional" class="w-28 px-3 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Default Price (₹)</label>
                            <input type="number" step="0.01" name="price_rupees" value="{{ old('price_rupees', $defaultMatrixPrice) }}" required class="w-28 px-3 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Default MRP (₹)</label>
                            <input type="number" step="0.01" name="mrp_rupees" value="{{ old('mrp_rupees', $defaultMatrixMrp) }}" class="w-28 px-3 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Default Stock Qty</label>
                            <input type="number" min="0" name="default_stock" value="{{ old('default_stock', $defaultMatrixStock) }}" class="w-24 px-3 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs font-bold text-emerald-700">
                        </div>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold shadow-xs transition-colors">
                            Generate Missing Variant Matrix
                        </button>
                    </form>
                    <p class="text-[11px] text-slate-500 mt-2">
                        SKUs will be generated as <span class="font-mono text-slate-700 font-semibold">[Base SKU]-[Color]-[Size]</span>. Existing variants matching combinations will be linked with their stock preserved.
                    </p>
                </div>
            @endif
        </div>

        <!-- Variants Table Card -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Live Variants ({{ $product->variants->count() }})</h3>
                    <span class="text-xs text-slate-500">Each variant tracks separate stock on-hand, cost price, selling price, MRP and SKU</span>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    @if($product->variants->isNotEmpty())
                        <!-- Bulk Cost Tool -->
                        <form method="POST" action="{{ route('admin.products.variants.bulk-cost', $product) }}" class="inline-flex items-center gap-1.5 bg-white border border-amber-300 px-2.5 py-1 rounded-lg shadow-2xs">
                            @csrf
                            <span class="text-[11px] font-semibold text-amber-800">Set all cost (₹):</span>
                            <input type="number" step="0.01" min="0" name="bulk_cost_rupees" value="{{ $minCostSummary }}" placeholder="e.g. 750" class="w-20 px-1.5 py-0.5 text-xs bg-amber-50/50 border border-amber-200 rounded font-bold text-slate-900 text-center">
                            <button type="submit" class="px-2.5 py-0.5 text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white rounded transition shadow-2xs" onclick="return confirm('Update cost price to ₹' + (this.form.bulk_cost_rupees.value || '0 (clear)') + ' for all {{ $product->variants->count() }} variants?')">
                                Apply
                            </button>
                        </form>

                        <!-- Bulk Stock Tool -->
                        <form method="POST" action="{{ route('admin.products.variants.bulk-stock', $product) }}" class="inline-flex items-center gap-1.5 bg-white border border-emerald-300 px-2.5 py-1 rounded-lg shadow-2xs">
                            @csrf
                            <span class="text-[11px] font-semibold text-emerald-800">Set all stock:</span>
                            <input type="number" min="0" name="bulk_stock_quantity" value="10" class="w-16 px-1.5 py-0.5 text-xs bg-emerald-50/50 border border-emerald-200 rounded font-bold text-emerald-800 text-center">
                            <button type="submit" class="px-2.5 py-0.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded transition shadow-2xs" onclick="return confirm('Update stock on-hand to ' + this.form.bulk_stock_quantity.value + ' for all {{ $product->variants->count() }} variants?')">
                                Apply
                            </button>
                        </form>

                        <!-- Delete All Variants Button -->
                        <form method="POST" action="{{ route('admin.products.variants.delete-all', $product) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-rose-700 hover:text-rose-900 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition inline-flex items-center gap-1 shadow-2xs" onclick="return confirm('WARNING: Are you sure you want to permanently delete ALL {{ $product->variants->count() }} variants of this product?\n\nThis will remove old or incorrect variants so you can cleanly regenerate the variant matrix. Variants with active customer orders will not be deleted.')">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                <span>Delete All Variants</span>
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="divide-y divide-slate-200">
                @foreach($product->variants as $variant)
                    @php
                        $varCalc = $store->calculateDiscountedPrice((float) $variant->price_rupees, $variant->mrp_rupees ? (float) $variant->mrp_rupees : null);
                        $varActual = (float) ($varCalc['discounted_price'] ?? $variant->price_rupees);
                        $varCost = $variant->cost_rupees;
                        $varMargin = ($varCost !== null) ? ($varActual - (float) $varCost) : null;
                    @endphp
                    <!-- Hidden delete form for HTML5 external button linkage -->
                    <form id="delete-variant-{{ $variant->id }}" method="POST" action="{{ route('admin.variants.destroy', $variant) }}" class="hidden">
                        @csrf
                        @method('DELETE')
                    </form>

                    <div class="p-4 sm:p-5 hover:bg-slate-50/60 transition-colors">
                        <form method="POST" action="{{ route('admin.variants.update', $variant) }}" class="grid grid-cols-2 sm:grid-cols-6 lg:grid-cols-12 gap-3 items-center">
                            @csrf
                            @method('PUT')

                            <!-- Variant Option Combo Title & Badges -->
                            <div class="col-span-2 lg:col-span-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-xs font-bold text-slate-900">
                                        @php
                                            $combo = $variant->optionValues->pluck('value')->implode(' / ');
                                        @endphp
                                        {{ $combo ?: 'Default' }}
                                    </span>
                                    @if($variant->archived_at)
                                        <span class="text-[10px] text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded font-medium">Archived</span>
                                    @endif
                                    @if($variant->stock_on_hand > 0)
                                        <span class="text-[10px] text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded font-semibold">{{ $variant->stock_on_hand }} in stock</span>
                                    @else
                                        <span class="text-[10px] text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded font-semibold">Out of stock (0)</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 font-mono mt-0.5 truncate" title="{{ $variant->sku }}">{{ $variant->sku }}</div>
                                <div class="text-[10px] mt-0.5 flex flex-wrap items-center gap-1.5">
                                    <span class="text-emerald-700 font-semibold">Actual: ₹{{ number_format($varActual, 0) }}</span>
                                    @if($varMargin !== null)
                                        <span class="{{ $varMargin >= 0 ? 'text-slate-600' : 'text-rose-600 font-semibold' }}">
                                            ({{ $varMargin >= 0 ? '+' : '-' }}₹{{ number_format(abs($varMargin), 0) }})
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <!-- SKU Input -->
                            <div class="col-span-2 sm:col-span-2 lg:col-span-2">
                                <label class="block text-[10px] font-semibold text-slate-500 uppercase">SKU</label>
                                <input type="text" name="sku" value="{{ $variant->sku }}" required
                                       class="w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs text-slate-900 font-mono uppercase shadow-2xs">
                            </div>

                            <!-- Cost Input -->
                            <div class="col-span-1 lg:col-span-1">
                                <label class="block text-[10px] font-semibold text-amber-700 uppercase">Cost (₹)</label>
                                <input type="number" step="0.01" min="0" name="cost_rupees" value="{{ $variant->cost_rupees }}" placeholder="—"
                                       class="w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs focus:border-amber-500 focus:ring-1 focus:ring-amber-500">
                            </div>

                            <!-- Price Input -->
                            <div class="col-span-1 lg:col-span-1">
                                <label class="block text-[10px] font-semibold text-slate-500 uppercase">Price (₹)</label>
                                <input type="number" step="0.01" name="price_rupees" value="{{ $variant->price_rupees }}" required
                                       class="w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                            </div>

                            <!-- MRP Input -->
                            <div class="col-span-1 lg:col-span-1">
                                <label class="block text-[10px] font-semibold text-slate-500 uppercase">MRP (₹)</label>
                                <input type="number" step="0.01" name="mrp_rupees" value="{{ $variant->mrp_rupees }}"
                                       class="w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                            </div>

                            <!-- Stock Input with Quick +5 / +10 helpers -->
                            <div class="col-span-2 sm:col-span-1 lg:col-span-2" x-data="{ currentStock: {{ $variant->stock_on_hand }} }">
                                <div class="flex items-center justify-between mb-0.5">
                                    <label class="block text-[10px] font-semibold text-slate-600 uppercase">Stock Qty</label>
                                    <div class="inline-flex gap-1">
                                        <button type="button" @click="currentStock = parseInt(currentStock || 0) + 5" class="text-[9px] px-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded font-semibold transition" title="Add 5 to stock">+5</button>
                                        <button type="button" @click="currentStock = parseInt(currentStock || 0) + 10" class="text-[9px] px-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded font-semibold transition" title="Add 10 to stock">+10</button>
                                    </div>
                                </div>
                                <input type="number" min="0" name="stock_quantity" x-model="currentStock"
                                       class="w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs font-bold text-emerald-700 shadow-2xs focus:ring-emerald-500 focus:border-emerald-500">
                            </div>

                            <!-- Weight Input -->
                            <div class="col-span-1 lg:col-span-1">
                                <label class="block text-[10px] font-semibold text-slate-500 uppercase">Weight (g)</label>
                                <input type="number" min="0" name="weight_grams" value="{{ $variant->weight_grams ?? 250 }}"
                                       class="w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs text-slate-900 shadow-2xs">
                            </div>

                            <!-- Actions -->
                            <div class="col-span-2 sm:col-span-6 lg:col-span-2 flex items-center justify-end gap-1.5 pt-2 lg:pt-0">
                                <button type="submit" class="px-3 py-1 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded transition-colors shadow-2xs inline-flex items-center gap-1" title="Save changes (SKU, Cost, Price, MRP, Stock)">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Save</span>
                                </button>
                                <button type="submit" form="delete-variant-{{ $variant->id }}"
                                        onclick="return confirm('Are you sure you want to permanently delete variant {{ $variant->sku }}? This cannot be undone.')"
                                        class="px-2.5 py-1 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded transition-colors shadow-2xs inline-flex items-center gap-1"
                                        title="Delete this variant">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    <span>Delete</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- TAB 3: MEDIA & IMAGES -->
    <div x-show="activeTab === 'media'" class="space-y-6">
        @php
            $colorOptions = $product->options->filter(fn($o) => in_array(strtolower(trim($o->name)), ['color', 'colour', 'design', 'print', 'pattern', 'style'], true));
            $otherOptions = $product->options->reject(fn($o) => in_array(strtolower(trim($o->name)), ['color', 'colour', 'design', 'print', 'pattern', 'style'], true));
            $optionNameByValueId = [];
            foreach ($product->options as $optItem) {
                foreach ($optItem->values as $valItem) {
                    $optionNameByValueId[$valItem->id] = $optItem->name;
                }
            }
        @endphp

        <!-- Upload Box -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-4">
            <div class="border-b border-slate-200/80 pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Upload Product Images</h2>
                    <p class="text-xs text-slate-500">Select one or multiple image files (e.g. 5–6 images from different angles) to upload together in a single batch.</p>
                </div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-xs font-medium">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Already uploaded images are pinned using the buttons in the gallery below</span>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.products.upload-image', ['product' => $product, 'tab' => 'media']) }}" enctype="multipart/form-data" class="space-y-4" x-data="{ fileCount: 0 }">
                @csrf
                <input type="hidden" name="tab" value="media">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Select Images (Multiple selection enabled &bull; Max 10MB each)
                        </label>
                        <input type="file" name="images[]" multiple required accept="image/jpeg,image/png,image/webp"
                               @change="fileCount = $event.target.files.length"
                               class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-800 hover:file:bg-amber-100 border border-slate-300 rounded-lg cursor-pointer">
                        <div class="flex items-center justify-between mt-1.5">
                            <p class="text-[11px] text-slate-400">
                                Tip: Hold <strong>Ctrl</strong> (or <strong>Cmd</strong> on Mac) to select multiple files at once.
                            </p>
                            <span x-show="fileCount > 0" class="text-xs font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200" x-text="fileCount + ' file(s) selected'"></span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alt Text (Accessibility & Google Image Search)</label>
                        <input type="text" name="alt_text" value="{{ $product->name }}" maxlength="160"
                               class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 shadow-2xs">
                        <div class="mt-2.5">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                <input type="checkbox" name="is_actual_product_image" value="1"
                                       class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                <span class="flex items-center gap-1.5">
                                    <span>Mark as Actual Product Image</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold border"
                                          style="background-color: #FBFAF8; color: #580000; border-color: #B08858;">
                                        Trust Badge
                                    </span>
                                </span>
                            </label>
                            <p class="text-[11px] text-slate-400 mt-0.5">Displays an authentic "Actual Product Image" trust badge on these photos in the storefront gallery.</p>
                        </div>
                        <div class="mt-2 pt-2 border-t border-slate-100">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                <input type="checkbox" name="is_amazon_main_image" value="1"
                                       class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                <span class="flex items-center gap-1.5">
                                    <span>Save as Amazon Pure White-BG Main Image</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-900 text-amber-300">AMAZON ONLY</span>
                                </span>
                            </label>
                            <p class="text-[11px] text-slate-400 mt-0.5">Auto-padded to a #FFFFFF white JPEG canvas for Amazon's MAIN image slot. Never shown on dhansree.com.</p>
                        </div>
                    </div>
                </div>

                <!-- Pin by Color / Design (Optional on Upload) -->
                @if($colorOptions->isNotEmpty())
                    <div class="space-y-2 pt-2 border-t border-slate-100">
                        <label class="block text-xs font-semibold text-slate-700">
                            Tag new upload to {{ $colorOptions->count() === 1 ? $colorOptions->first()->name : 'Color / Design' }} (Optional):
                            <span class="text-slate-400 font-normal">Check the variation this new photo represents</span>
                        </label>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            @foreach($colorOptions as $opt)
                                @foreach($opt->values as $oval)
                                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-800 bg-amber-50/50 hover:bg-amber-100/70 px-3 py-1.5 rounded-lg border border-amber-200 cursor-pointer transition-colors font-medium">
                                        <input type="checkbox" name="option_value_ids[]" value="{{ $oval->id }}" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                        <span>{{ $opt->name }}: <strong class="text-amber-900">{{ $oval->value }}</strong></span>
                                    </label>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($otherOptions->isNotEmpty() || $product->variants->count() > 1)
                    <details class="text-xs text-slate-600 border-t border-slate-100 pt-2 group">
                        <summary class="cursor-pointer font-medium text-slate-500 hover:text-slate-800 flex items-center gap-1 select-none">
                            <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            <span>Advanced: Tag new upload to specific sizes or variant SKUs (Optional)</span>
                        </summary>
                        <div class="space-y-3 mt-3 pl-4">
                            @if($otherOptions->isNotEmpty())
                                <div class="space-y-1.5">
                                    <span class="block text-[11px] font-semibold text-slate-600">Other Options:</span>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @foreach($otherOptions as $opt)
                                            @foreach($opt->values as $oval)
                                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 bg-slate-50 px-2.5 py-1 rounded border border-slate-200 cursor-pointer">
                                                    <input type="checkbox" name="option_value_ids[]" value="{{ $oval->id }}" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                    <span>{{ $opt->name }}: {{ $oval->value }}</span>
                                                </label>
                                            @endforeach
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if($product->variants->count() > 1)
                                <div class="space-y-1.5">
                                    <span class="block text-[11px] font-semibold text-slate-600">Specific Variant SKUs:</span>
                                    <div class="flex items-center gap-2 flex-wrap max-h-32 overflow-y-auto p-2 bg-slate-50 rounded-lg border border-slate-200">
                                        @foreach($product->variants as $var)
                                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 bg-white px-2 py-1 rounded border border-slate-200 hover:border-amber-400 cursor-pointer">
                                                <input type="checkbox" name="variant_ids[]" value="{{ $var->id }}" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                <span class="font-mono text-[11px]">{{ $var->sku }}</span>
                                                <span class="text-slate-400 text-[10px]">({{ $var->display_option_label }})</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </details>
                @endif

                <button type="submit" class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shadow-xs transition-all flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span x-text="fileCount > 1 ? 'Upload & Process ' + fileCount + ' Images (WebP)' : 'Upload & Process Image (WebP)'">Upload & Process Image (WebP)</span>
                </button>
            </form>
        </div>

        <!-- Video Upload Box -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-4 relative"
             x-data="{
                 isUploading: false,
                 uploadProgress: 0,
                 uploadSuccess: false,
                 statusText: '',
                 subText: '',
                 fileName: '',
                 fileSize: '',
                 errorMessage: '',

                 handleFileSelect(e) {
                     const file = e.target.files[0];
                     if (!file) {
                         this.fileName = '';
                         this.fileSize = '';
                         return;
                     }
                     this.fileName = file.name;
                     this.fileSize = (file.size / (1024 * 1024)).toFixed(1) + ' MB';
                     this.errorMessage = '';

                     if (file.size > 60 * 1024 * 1024) {
                         this.errorMessage = '⚠️ Selected video is ' + this.fileSize + ', which exceeds the 60MB limit. Please compress or select a smaller file.';
                         e.target.value = '';
                         this.fileName = '';
                         this.fileSize = '';
                     }
                 },

                 submitVideo(formEl) {
                     const fileInput = formEl.querySelector('input[type=file]');
                     if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                         this.errorMessage = 'Please select a video file (MP4, WebM, MOV) first.';
                         return;
                     }

                     const file = fileInput.files[0];
                     if (file.size > 60 * 1024 * 1024) {
                         this.errorMessage = 'Video file size cannot exceed 60MB.';
                         return;
                     }

                     this.isUploading = true;
                     this.uploadSuccess = false;
                     this.uploadProgress = 0;
                     this.statusText = 'Uploading video file to server...';
                     this.subText = 'Please keep this window open.';
                     this.errorMessage = '';

                     const formData = new FormData(formEl);
                     const xhr = new XMLHttpRequest();

                     xhr.upload.addEventListener('progress', (e) => {
                         if (e.lengthComputable) {
                             const pct = Math.min(99, Math.round((e.loaded / e.total) * 100));
                             this.uploadProgress = pct;
                             const loadedMb = (e.loaded / (1024 * 1024)).toFixed(1);
                             const totalMb = (e.total / (1024 * 1024)).toFixed(1);
                             if (pct < 100) {
                                 this.statusText = 'Uploading: ' + loadedMb + ' MB / ' + totalMb + ' MB (' + pct + '%)';
                                 this.subText = 'Transferring video data to Dhansree server...';
                             }
                         }
                     });

                     xhr.upload.addEventListener('load', () => {
                         this.uploadProgress = 100;
                         this.statusText = 'Processing video & generating WebM...';
                         this.subText = 'FFmpeg is generating high-efficiency WebM streaming and poster thumbnail. This takes 5-15 seconds...';
                     });

                     xhr.addEventListener('load', () => {
                         if (xhr.status >= 200 && xhr.status < 300) {
                             let res = {};
                             try { res = JSON.parse(xhr.responseText); } catch (e) {}
                             this.uploadSuccess = true;
                             this.statusText = '✓ Video uploaded successfully!';
                             this.subText = 'Refreshing catalog page...';
                             setTimeout(() => {
                                 window.location.href = res.redirect || '{{ route('admin.products.edit', ['product' => $product, 'tab' => 'media']) }}';
                             }, 700);
                         } else {
                             let msg = 'Video upload failed. Please try again.';
                             try {
                                 const res = JSON.parse(xhr.responseText);
                                 msg = res.message || (res.errors ? Object.values(res.errors).flat().join(' ') : msg);
                             } catch (e) {}
                             this.isUploading = false;
                             this.uploadProgress = 0;
                             this.errorMessage = msg;
                         }
                     });

                     xhr.addEventListener('error', () => {
                         this.isUploading = false;
                         this.uploadProgress = 0;
                         this.errorMessage = 'Network connection interrupted during video upload. Please check connection and try again.';
                     });

                     xhr.open('POST', formEl.action);
                     xhr.setRequestHeader('Accept', 'application/json');
                     xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                     xhr.send(formData);
                 }
             }">

            <!-- Fullscreen Video Uploading & Processing Modal Loader Overlay -->
            <div x-show="isUploading"
                 x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md">
                <div class="relative max-w-md w-full bg-white rounded-3xl shadow-2xl border border-slate-200 p-6 sm:p-8 text-center space-y-5">
                    <!-- Animated Icon -->
                    <div class="flex items-center justify-center">
                        <template x-if="!uploadSuccess">
                            <div class="relative size-20 flex items-center justify-center">
                                <div class="absolute inset-0 rounded-full border-4 border-amber-200 border-t-amber-600 animate-spin"></div>
                                <div class="size-14 rounded-full bg-amber-50 flex items-center justify-center">
                                    <svg class="size-7 text-amber-700 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z"/>
                                    </svg>
                                </div>
                            </div>
                        </template>
                        <template x-if="uploadSuccess">
                            <div class="size-20 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center shadow-inner">
                                <svg class="size-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                        </template>
                    </div>

                    <!-- Titles -->
                    <div class="space-y-1">
                        <h3 class="text-lg font-black text-slate-900" x-text="uploadSuccess ? 'Upload Completed Successfully!' : 'Uploading Product Video...'"></h3>
                        <p class="text-xs text-slate-500 font-mono" x-show="fileName" x-text="fileName + (fileSize ? ' (' + fileSize + ')' : '')"></p>
                    </div>

                    <!-- Progress Bar -->
                    <div class="space-y-2 bg-slate-50 p-4 rounded-2xl border border-slate-100">
                        <div class="w-full bg-slate-200 rounded-full h-3 overflow-hidden shadow-inner">
                            <div class="h-full rounded-full transition-all duration-300"
                                 :class="uploadSuccess ? 'bg-emerald-500' : 'bg-gradient-to-r from-amber-500 via-amber-600 to-amber-700'"
                                 :style="'width: ' + uploadProgress + '%'"></div>
                        </div>
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span class="text-slate-700 truncate max-w-[240px]" x-text="statusText"></span>
                            <span :class="uploadSuccess ? 'text-emerald-600 font-black' : 'text-amber-800 font-black'" x-text="uploadProgress + '%'"></span>
                        </div>
                        <p class="text-[11px] text-slate-400 text-left" x-text="subText"></p>
                    </div>

                    <!-- Informational Note -->
                    <div class="pt-1 text-[11px] text-slate-400 flex items-center justify-center gap-1.5" x-show="!uploadSuccess">
                        <svg class="size-3.5 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <span>Please do not refresh or close this tab while the video is uploading.</span>
                    </div>
                </div>
            </div>

            <!-- Error Banner -->
            <div x-show="errorMessage" x-cloak class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 flex items-start justify-between gap-3">
                <div class="flex items-center gap-2">
                    <svg class="size-4 shrink-0 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span x-text="errorMessage"></span>
                </div>
                <button type="button" @click="errorMessage = ''" class="text-rose-500 hover:text-rose-800 font-bold text-sm">&times;</button>
            </div>

            <div class="border-b border-slate-200/80 pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-base font-bold text-slate-900">Upload Product Video</h2>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                            Plays on Hover &amp; Storefront Gallery
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">Upload a model reel or showcase video (MP4 or WebM &bull; Max 60MB). Pinned videos automatically play on hover across listings and on product pages.</p>
                </div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-xs font-medium">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Tag to a specific color so shoppers see the matching dress in motion</span>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.products.upload-video', $product) }}" enctype="multipart/form-data" class="space-y-4" @submit.prevent="submitVideo($el)">
                @csrf
                <input type="hidden" name="tab" value="media">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Select Video File (MP4, WebM, MOV &bull; Max 60MB) <span class="text-rose-500">*</span>
                        </label>
                        <input type="file" name="video" required accept="video/mp4,video/webm,video/quicktime,video/mov"
                               @change="handleFileSelect($event)"
                               class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-800 hover:file:bg-amber-100 border border-slate-300 rounded-lg cursor-pointer">
                        <div class="flex items-center justify-between mt-1.5 flex-wrap gap-1">
                            <p class="text-[11px] text-slate-400">
                                High-efficiency WebM streaming and poster thumbnails are automatically generated.
                            </p>
                            <span x-show="fileName" class="text-xs font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200" x-text="fileName + (fileSize ? ' (' + fileSize + ')' : '')"></span>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Video Title / Description</label>
                            <input type="text" name="title" value="{{ $product->name }} Showcase Video" maxlength="150"
                                   class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 shadow-2xs">
                        </div>
                        <div class="space-y-2 pt-1">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                <input type="checkbox" name="is_primary" value="1" {{ $product->videos->isEmpty() ? 'checked' : '' }}
                                       class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                <span>Set as Primary Storefront Video</span>
                            </label>
                            <div>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                    <input type="checkbox" name="is_ai_generated" value="1" checked
                                           class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                    <span class="flex items-center gap-1.5">
                                        <span>Mark as AI-Generated Video</span>
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                            Shows ⓘ Disclaimer
                                        </span>
                                    </span>
                                </label>
                                <p class="text-[11px] text-slate-400 mt-0.5">
                                    Displays customer trust disclaimer: "AI-generated video for illustration purposes only. Actual product details may vary..."
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pin Video by Color / Design (Optional on Upload) -->
                @if($colorOptions->isNotEmpty())
                    <div class="space-y-2 pt-2 border-t border-slate-100">
                        <label class="block text-xs font-semibold text-slate-700">
                            Tag new video to {{ $colorOptions->count() === 1 ? $colorOptions->first()->name : 'Color / Design' }} (Optional):
                            <span class="text-slate-400 font-normal">Check which variation is showcased in this video</span>
                        </label>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            @foreach($colorOptions as $opt)
                                @foreach($opt->values as $oval)
                                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-800 bg-amber-50/50 hover:bg-amber-100/70 px-3 py-1.5 rounded-lg border border-amber-200 cursor-pointer transition-colors font-medium">
                                        <input type="checkbox" name="option_value_ids[]" value="{{ $oval->id }}" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                        <span>{{ $opt->name }}: <strong class="text-amber-900">{{ $oval->value }}</strong></span>
                                    </label>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($otherOptions->isNotEmpty() || $product->variants->count() > 1)
                    <details class="text-xs text-slate-600 border-t border-slate-100 pt-2 group">
                        <summary class="cursor-pointer font-medium text-slate-500 hover:text-slate-800 flex items-center gap-1 select-none">
                            <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            <span>Advanced: Tag video to specific sizes or variant SKUs (Optional)</span>
                        </summary>
                        <div class="space-y-3 mt-3 pl-4">
                            @if($product->variants->count() > 1)
                                <div class="space-y-1.5">
                                    <span class="block text-[11px] font-semibold text-slate-600">Specific Variant SKUs:</span>
                                    <div class="flex items-center gap-2 flex-wrap max-h-32 overflow-y-auto p-2 bg-slate-50 rounded-lg border border-slate-200">
                                        @foreach($product->variants as $var)
                                             <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 bg-white px-2 py-1 rounded border border-slate-200 hover:border-amber-400 cursor-pointer">
                                                <input type="checkbox" name="variant_ids[]" value="{{ $var->id }}" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                <span class="font-mono text-[11px]">{{ $var->sku }}</span>
                                                <span class="text-slate-400 text-[10px]">({{ $var->display_option_label }})</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </details>
                @endif

                <button type="submit"
                        :disabled="isUploading"
                        class="px-5 py-2.5 rounded-lg bg-slate-900 hover:bg-slate-800 disabled:bg-slate-700 disabled:cursor-not-allowed text-white font-semibold text-xs shadow-xs transition-all flex items-center gap-2 cursor-pointer">
                    <template x-if="!isUploading">
                        <span class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
                            <span>Upload &amp; Pin Product Video</span>
                        </span>
                    </template>
                    <template x-if="isUploading">
                        <span class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-amber-400 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span x-text="uploadProgress < 100 ? 'Uploading (' + uploadProgress + '%)...' : 'Processing Video...'"></span>
                        </span>
                    </template>
                </button>
            </form>
        </div>

        <!-- Product Videos Grid -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-4"
             x-data="productVideosManager()">
            <div class="border-b border-slate-200/80 pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-base font-bold text-slate-900">Product Videos ({{ $product->videos->count() }})</h2>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                            Plays on Hover &amp; Storefront Gallery
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">Pin a video to a color so shoppers see the matching dress in motion &bull; Click "Pin to Color / Edit" on any video to change assignments.</p>
                </div>
                <a href="{{ route('admin.video-studio.create') }}?product_id={{ $product->id }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition-colors">
                    <svg class="size-3.5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z" />
                    </svg>
                    <span>Open Video Studio</span>
                </a>
            </div>

            @if($product->videos->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    @foreach($product->videos as $vid)
                        @php
                            $pinnedOptionValueIds = $vid->pinned_option_value_ids ?? [];
                            $pinnedVariantIds = $vid->pinned_variant_ids ?? [];
                            $pinnedVals = $product->options->flatMap->values->whereIn('id', $pinnedOptionValueIds);
                            $pinnedVars = $product->variants->whereIn('id', $pinnedVariantIds);
                        @endphp
                        <div class="rounded-xl border border-slate-200 bg-white p-3 space-y-2.5 relative flex flex-col justify-between shadow-2xs hover:shadow-xs transition-shadow"
                             x-data="{ editVideoModal: false, isPlaying: false }">
                            <div class="space-y-2">
                                <!-- Video Preview Player -->
                                <div class="aspect-square rounded-lg overflow-hidden bg-black relative border border-slate-200 group">
                                    <video x-ref="player"
                                           src="{{ $vid->video_url }}"
                                           poster="{{ $vid->thumbnail_url }}"
                                           playsinline loop muted
                                           class="w-full h-full object-cover cursor-pointer"
                                           @play="isPlaying = true"
                                           @pause="isPlaying = false"
                                           @click="isPlaying ? $refs.player.pause() : $refs.player.play()">
                                    </video>

                                    <!-- Overlay badges -->
                                    <div class="absolute top-2 left-2 flex flex-col gap-1 z-10 pointer-events-none">
                                        @if($vid->is_primary)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-500 text-slate-950 shadow-xs">
                                                PRIMARY VIDEO
                                            </span>
                                        @endif
                                        @if($vid->webm_url)
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-500/90 text-white shadow-xs">
                                                WebM Fast Stream
                                            </span>
                                        @endif
                                    </div>

                                    <!-- Play / Pause Icon Button -->
                                    <button type="button"
                                            @click="isPlaying ? $refs.player.pause() : $refs.player.play()"
                                            class="absolute inset-0 flex items-center justify-center bg-black/30 group-hover:bg-black/40 transition-colors cursor-pointer"
                                            :class="isPlaying ? 'opacity-0 hover:opacity-100' : 'opacity-100'">
                                        <span class="w-10 h-10 rounded-full bg-black/70 backdrop-blur-md text-white flex items-center justify-center shadow-lg transform group-hover:scale-110 transition-transform">
                                            <svg x-show="!isPlaying" class="size-5 fill-white translate-x-0.5" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                            <svg x-show="isPlaying" class="size-5 fill-white" viewBox="0 0 24 24"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                                        </span>
                                    </button>

                                    <span class="absolute bottom-2 right-2 px-1.5 py-0.5 rounded text-[9px] font-mono bg-black/70 text-white z-10 pointer-events-none">
                                        {{ $vid->formatted_duration }} &bull; {{ $vid->formatted_file_size }}
                                    </span>
                                </div>

                                <div class="text-xs font-semibold text-slate-800 truncate" title="{{ $vid->title }}">
                                    {{ $vid->title }}
                                </div>

                                <!-- Current Pin Assignments -->
                                <div class="space-y-1">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Current Assignment:</div>
                                    <div class="flex items-center gap-1 flex-wrap min-h-6">
                                        @if($pinnedVals->isNotEmpty() || $pinnedVars->isNotEmpty())
                                            @foreach($pinnedVals as $pv)
                                                @php
                                                    $pvOptName = $optionNameByValueId[$pv->id] ?? 'Option';
                                                    $isSizeOpt = str_contains(strtolower($pvOptName), 'size');
                                                @endphp
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $isSizeOpt ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-purple-50 text-purple-700 border-purple-200' }}">
                                                    {{ $pvOptName }}: {{ $pv->value }}
                                                </span>
                                            @endforeach
                                            @foreach($pinnedVars as $pVar)
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200 font-mono" title="{{ $pVar->sku }}">
                                                    {{ $pVar->display_option_label }}
                                                </span>
                                            @endforeach
                                        @else
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] text-slate-500 bg-slate-100">
                                                All Colors (General Video)
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-2 pt-2 border-t border-slate-100">
                                <!-- Download Reel (Watch in Motion MP4 for Instagram/Facebook) with Interactive Loader -->
                                <button type="button"
                                        @click="downloadVideoReel({{ $vid->id }}, '{{ route('admin.videos.download-reel', $vid) }}', 'Dhansree-{{ Str::slug($product->name) }}-Watch-in-Motion-Reel.mp4')"
                                        :disabled="isDownloadingReel"
                                        class="w-full py-2 px-3 rounded-lg text-xs font-bold bg-amber-500 hover:bg-amber-600 disabled:opacity-60 disabled:cursor-not-allowed text-slate-900 transition-colors flex items-center justify-center gap-1.5 shadow-2xs text-center cursor-pointer"
                                        title="Download vertical 9:16 video with floating Watch in Motion product details card for Instagram & Facebook Reels">
                                    <template x-if="downloadingVideoId !== {{ $vid->id }}">
                                        <span class="flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-slate-900" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            <span>Download Reel (Watch in Motion)</span>
                                        </span>
                                    </template>
                                    <template x-if="downloadingVideoId === {{ $vid->id }}">
                                        <span class="flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-slate-900 animate-spin" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                            <span>Generating Reel...</span>
                                        </span>
                                    </template>
                                </button>

                                <!-- Pin to Color / Edit Button -->
                                <button type="button" @click="editVideoModal = true"
                                        class="w-full py-1.5 px-3 rounded-lg text-xs font-semibold bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors flex items-center justify-center gap-1.5 shadow-2xs">
                                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                                    <span>Pin to Color / Edit Video</span>
                                </button>

                                <div class="flex items-center justify-between gap-1 text-[11px] pt-0.5">
                                    @if(!$vid->is_primary)
                                        <form method="POST" action="{{ route('admin.videos.set-primary', $vid) }}">
                                            @csrf
                                            <button type="submit" class="font-semibold text-amber-700 hover:underline">
                                                Make Primary
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-amber-800 font-bold flex items-center gap-0.5">
                                            <span>★</span> Main
                                        </span>
                                    @endif

                                    @if($vid->video_url)
                                        <a href="{{ $vid->video_url }}" target="_blank" download class="font-semibold text-slate-500 hover:text-slate-800 hover:underline" title="Download raw uploaded MP4">
                                            Raw MP4
                                        </a>
                                    @endif

                                    @if($vid->webm_video_url)
                                        <a href="{{ $vid->webm_video_url }}" target="_blank" download class="font-semibold text-emerald-700 hover:underline" title="Download optimized WebM">
                                            WebM
                                        </a>
                                    @endif

                                    <form method="POST" action="{{ route('admin.videos.delete', $vid) }}" onsubmit="return confirm('Delete this video? Source product images will not be affected.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-semibold text-rose-600 hover:underline">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <!-- Pin Video to Color Modal -->
                            <div x-show="editVideoModal" x-cloak
                                 class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-xs flex items-center justify-center p-4"
                                 @keydown.escape.window="editVideoModal = false">
                                <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl border border-slate-200 text-left"
                                     @click.outside="editVideoModal = false">
                                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-900">Pin Video to Color &amp; Variations</h3>
                                            <p class="text-[11px] text-slate-500">Choose which color is shown in this video, then click Save Changes.</p>
                                        </div>
                                        <button type="button" @click="editVideoModal = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
                                    </div>

                                    <form method="POST" action="{{ route('admin.videos.update', $vid) }}" class="space-y-4">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="tab" value="media">

                                        <div>
                                            <label class="block text-xs font-semibold text-slate-700 mb-1">Video Title</label>
                                            <input type="text" name="title" value="{{ $vid->title }}" maxlength="150"
                                                   class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-amber-500">
                                        </div>

                                        @if($colorOptions->isNotEmpty())
                                            <div class="space-y-2">
                                                <label class="block text-xs font-bold text-slate-800">Pin to {{ $colorOptions->count() === 1 ? $colorOptions->first()->name : 'Color / Design' }}:</label>
                                                <p class="text-[11px] text-slate-500">When shoppers select this variation on your storefront or hover over this card, this video will play automatically.</p>
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    @foreach($colorOptions as $opt)
                                                        @foreach($opt->values as $oval)
                                                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-800 bg-amber-50 hover:bg-amber-100 px-3 py-1.5 rounded-lg border border-amber-300 cursor-pointer font-medium">
                                                                <input type="checkbox" name="option_value_ids[]" value="{{ $oval->id }}"
                                                                       {{ in_array($oval->id, $pinnedOptionValueIds, true) ? 'checked' : '' }}
                                                                       class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                                                <span>{{ $opt->name }}: <strong class="text-amber-900">{{ $oval->value }}</strong></span>
                                                            </label>
                                                        @endforeach
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif

                                        @if($otherOptions->isNotEmpty() || $product->variants->count() > 1)
                                            <details class="text-xs text-slate-600 border-t border-slate-100 pt-2 group">
                                                <summary class="cursor-pointer font-medium text-slate-500 hover:text-slate-800 flex items-center gap-1 select-none">
                                                    <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                                    <span>Specific Sizes or Variant SKUs (Optional)</span>
                                                </summary>
                                                <div class="space-y-2 mt-2 max-h-32 overflow-y-auto p-2 bg-slate-50 rounded-lg border border-slate-200">
                                                    @foreach($product->variants as $var)
                                                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 bg-white px-2 py-1 rounded border border-slate-200 hover:border-amber-400 cursor-pointer">
                                                            <input type="checkbox" name="variant_ids[]" value="{{ $var->id }}"
                                                                   {{ in_array($var->id, $pinnedVariantIds, true) ? 'checked' : '' }}
                                                                   class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                            <span class="font-mono text-[11px]">{{ $var->sku }}</span>
                                                            <span class="text-slate-400 text-[10px]">({{ $var->display_option_label }})</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endif

                                        <div class="pt-2 border-t border-slate-100 space-y-2">
                                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                                <input type="checkbox" name="is_primary" value="1" {{ $vid->is_primary ? 'checked' : '' }}
                                                       class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                                <span>Primary Video for Storefront</span>
                                            </label>
                                            <div>
                                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                                    <input type="checkbox" name="is_ai_generated" value="1" {{ $vid->isAiGenerated() ? 'checked' : '' }}
                                                           class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                                    <span class="flex items-center gap-1.5">
                                                        <span>Mark as AI-Generated Video</span>
                                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                            Shows ⓘ Disclaimer
                                                        </span>
                                                    </span>
                                                </label>
                                                <p class="text-[11px] text-slate-400 mt-0.5">
                                                    Displays customer trust disclaimer: "AI-generated video for illustration purposes only. Actual product details may vary..."
                                                </p>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
                                            <button type="button" @click="editVideoModal = false"
                                                    class="px-4 py-2 text-xs font-semibold rounded-lg border border-slate-300 hover:bg-slate-50 text-slate-700">
                                                Cancel
                                            </button>
                                            <button type="submit"
                                                    class="px-5 py-2 text-xs font-bold rounded-lg bg-amber-600 hover:bg-amber-700 text-white shadow-xs">
                                                Save Changes
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-8 text-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/50 space-y-2">
                    <div class="w-10 h-10 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center mx-auto">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z" />
                        </svg>
                    </div>
                    <p class="text-sm font-semibold text-slate-700">No product videos uploaded yet</p>
                    <p class="text-xs text-slate-500 max-w-md mx-auto">
                        Upload a model video clip above to enable motion hover on listings and in the product gallery, or use Video Studio to generate branded slideshows and AI fashion reels.
                    </p>
                </div>
            @endif

            <!-- Fullscreen Watch in Motion Reel Download Modal Loader -->
            <div x-show="isDownloadingReel"
                 x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md">
                <div class="relative max-w-md w-full bg-white rounded-3xl shadow-2xl border border-slate-200 p-6 sm:p-8 text-center space-y-5">
                    <!-- Close Button (only when error) -->
                    <button x-show="downloadError"
                            @click="isDownloadingReel = false; downloadingVideoId = null;"
                            class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 text-lg leading-none p-1 cursor-pointer">
                        &times;
                    </button>

                    <!-- Animated Icon -->
                    <div class="flex items-center justify-center">
                        <template x-if="!downloadSuccess && !downloadError">
                            <div class="relative size-20 flex items-center justify-center">
                                <div class="absolute inset-0 rounded-full border-4 border-amber-200 border-t-amber-600 animate-spin"></div>
                                <div class="size-14 rounded-full bg-amber-50 flex items-center justify-center">
                                    <svg class="size-7 text-amber-700 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                    </svg>
                                </div>
                            </div>
                        </template>
                        <template x-if="downloadSuccess">
                            <div class="size-20 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center shadow-inner">
                                <svg class="size-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                        </template>
                        <template x-if="downloadError">
                            <div class="size-20 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shadow-inner">
                                <svg class="size-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </div>
                        </template>
                    </div>

                    <!-- Titles -->
                    <div class="space-y-1">
                        <h3 class="text-lg font-black text-slate-900"
                            x-text="downloadError ? 'Download Failed' : (downloadSuccess ? 'Reel Download Started!' : 'Generating Watch in Motion Reel...')"></h3>
                        <p class="text-xs text-slate-600 leading-relaxed" x-text="downloadSubtext"></p>
                    </div>

                    <!-- Progress Steps Card (while generating) -->
                    <div x-show="!downloadSuccess && !downloadError" class="bg-amber-50/70 border border-amber-200/80 rounded-2xl p-4 space-y-3 text-left">
                        <div class="flex items-center gap-2.5 text-xs" :class="currentStep >= 1 ? 'font-bold text-amber-900' : 'text-slate-400'">
                            <div class="size-5 rounded-full flex items-center justify-center text-[10px] font-bold"
                                 :class="currentStep > 1 ? 'bg-emerald-600 text-white' : (currentStep === 1 ? 'bg-amber-500 text-white animate-pulse' : 'bg-slate-200 text-slate-500')">
                                <span x-show="currentStep > 1">✓</span>
                                <span x-show="currentStep <= 1">1</span>
                            </div>
                            <span>Load source video footage</span>
                        </div>

                        <div class="flex items-center gap-2.5 text-xs" :class="currentStep >= 2 ? 'font-bold text-amber-900' : 'text-slate-400'">
                            <div class="size-5 rounded-full flex items-center justify-center text-[10px] font-bold"
                                 :class="currentStep > 2 ? 'bg-emerald-600 text-white' : (currentStep === 2 ? 'bg-amber-500 text-white animate-pulse' : 'bg-slate-200 text-slate-500')">
                                <span x-show="currentStep > 2">✓</span>
                                <span x-show="currentStep <= 2">2</span>
                            </div>
                            <span>Compose floating Watch in Motion card (Title, Price, Buy Now)</span>
                        </div>

                        <div class="flex items-center gap-2.5 text-xs" :class="currentStep >= 3 ? 'font-bold text-amber-900' : 'text-slate-400'">
                            <div class="size-5 rounded-full flex items-center justify-center text-[10px] font-bold"
                                 :class="currentStep > 3 ? 'bg-emerald-600 text-white' : (currentStep === 3 ? 'bg-amber-500 text-white animate-pulse' : 'bg-slate-200 text-slate-500')">
                                <span x-show="currentStep > 3">✓</span>
                                <span x-show="currentStep <= 3">3</span>
                            </div>
                            <span>Encode vertical 9:16 MP4 for Instagram/Facebook</span>
                        </div>
                    </div>

                    <!-- Success Message -->
                    <div x-show="downloadSuccess" class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 text-xs text-emerald-900 font-medium">
                        Your Watch in Motion Reel has been saved to your downloads. You can now post it directly to Instagram and Facebook Reels!
                    </div>

                    <!-- Error Message & Close -->
                    <div x-show="downloadError" class="space-y-3">
                        <button type="button"
                                @click="isDownloadingReel = false; downloadingVideoId = null;"
                                class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-colors cursor-pointer">
                            Dismiss
                        </button>
                    </div>

                    <div class="text-[11px] text-slate-500 flex items-center justify-center gap-1.5" x-show="!downloadSuccess && !downloadError">
                        <svg class="size-3.5 text-amber-600 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>Please keep this window open while FFmpeg generates the reel...</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Amazon Compliant Pure White-BG Main Images (Hidden on Storefront) -->
        <div class="rounded-xl border border-amber-300/80 bg-gradient-to-br from-amber-50/60 via-white to-white shadow-xs p-6 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 border-b border-amber-200/70 pb-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900 flex flex-wrap items-center gap-2">
                        <span>Amazon MAIN Images — Pure White Background (#FFFFFF)</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-900 text-amber-300">
                            {{ $product->amazonImages->count() }} Ready
                        </span>
                    </h2>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Used <strong>only</strong> as Amazon's <code>main_product_image_locator</code> during Excel export (your website keeps your original styled photos). Fits full outfit/product uncropped on a 1200&times;1600 / 1600&times;1600 pure white JPEG canvas.
                    </p>
                </div>

                @if($product->images->isNotEmpty())
                    <form method="POST" action="{{ route('admin.products.amazon-white-bg', $product) }}"
                          x-data="{ generating: false }"
                          @submit="generating = true; saveScrollPosition()"
                          class="flex flex-wrap items-center gap-2 shrink-0">
                        @csrf
                        <select name="provider" class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs text-slate-800 font-medium">
                            <option value="openai">OpenAI ChatGPT (gpt-image-2)</option>
                            <option value="auto">AI: Auto (OpenAI &rarr; Gemini)</option>
                            <option value="gemini">Google Gemini (Nano Banana 2)</option>
                        </select>
                        <select name="quality" class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs text-slate-800 font-medium">
                            <option value="medium">Medium (~&#8377;4.50/img)</option>
                            <option value="high">High (~&#8377;15.50/img)</option>
                        </select>
                        <select name="mode" class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs text-slate-800 font-medium">
                            <option value="model_studio">New Studio Model (Full Body + White BG)</option>
                            <option value="white_bg_clean">Keep Same Pose (Pure White BG + Uncrop)</option>
                        </select>
                        <button type="submit" :disabled="generating"
                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-amber-300 text-xs font-bold shadow-xs cursor-pointer transition-colors">
                            <span x-show="!generating">✨ Generate Missing Colors with AI</span>
                            <span x-show="generating" x-cloak>⏳ Generating with AI (15–40s)...</span>
                        </button>
                    </form>
                @endif
            </div>

            @if($product->amazonImages->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    @foreach($product->amazonImages as $aImg)
                        @php
                            $aPinnedVals = $product->options->flatMap->values->whereIn('id', $aImg->productImageOptionValues->pluck('option_value_id')->all());
                            $aPinnedVars = $product->variants->whereIn('id', $aImg->productImageVariants->pluck('variant_id')->all());
                        @endphp
                        <div class="rounded-xl border border-amber-200 bg-white p-3 space-y-2.5 shadow-2xs flex flex-col justify-between">
                            <div class="space-y-2">
                                <div class="aspect-square rounded-lg overflow-hidden bg-white relative border border-slate-200">
                                    <img src="{{ $aImg->url }}" alt="{{ $aImg->alt_text }}" class="w-full h-full object-contain">
                                    <span class="absolute top-2 left-2 px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-slate-900 text-amber-300 shadow-xs">
                                        AMAZON MAIN
                                    </span>
                                    <span class="absolute bottom-2 right-2 px-1.5 py-0.5 rounded text-[9px] font-mono bg-black/70 text-white">
                                        #{{ $aImg->position }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 font-mono">
                                    {{ $aImg->width }} &times; {{ $aImg->height }} px ({{ round($aImg->byte_size / 1024) }} KB)
                                </div>
                                <div class="flex items-center gap-1 flex-wrap">
                                    @if($aPinnedVals->isNotEmpty() || $aPinnedVars->isNotEmpty())
                                        @foreach($aPinnedVals as $pv)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                                                {{ $optionNameByValueId[$pv->id] ?? 'Option' }}: {{ $pv->value }}
                                            </span>
                                        @endforeach
                                        @foreach($aPinnedVars as $pVar)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200 font-mono">
                                                {{ $pVar->display_option_label }}
                                            </span>
                                        @endforeach
                                    @else
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] text-amber-800 bg-amber-50 border border-amber-200">
                                            Default Product White-BG Main
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px]">
                                <a href="{{ $aImg->url }}" download="amazon-main-{{ $product->id }}-{{ $aImg->id }}.jpg"
                                   class="font-semibold text-emerald-700 hover:underline">
                                    Download JPG
                                </a>
                                <form method="POST" action="{{ route('admin.images.delete', $aImg) }}" @submit="saveScrollPosition()">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="font-semibold text-rose-600 hover:underline cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-lg border border-dashed border-amber-300 bg-white/70 p-4 text-xs text-slate-600">
                    No Amazon Pure White-BG main images generated yet. Click <strong>"✨ Generate Missing Colors with AI"</strong> above, or click <strong>"✨ Make Amazon White-BG"</strong> on any individual photo below.
                </div>
            @endif
        </div>

        <!-- Images Grid -->
        <div id="product-gallery"
             class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-4"
             x-data="productGalleryManager({
                 initialIds: @js($product->images->pluck('id')->values()->all()),
                 bulkDeleteUrl: @js(route('admin.products.bulk-delete-images', $product)),
                 csrfToken: @js(csrf_token())
             })">
            <div class="border-b border-slate-200/80 pb-3 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        Product Gallery (<span x-text="remainingCount">{{ $product->images->count() }}</span>)
                    </h2>
                    <p class="text-xs text-slate-500">
                        Position #0 is the primary storefront photo &bull; Click photos or checkboxes to multi-select &amp; bulk delete without losing your scroll position.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0" x-show="remainingCount > 0">
                    <button type="button"
                            @click="toggleSelectAll()"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer">
                        <span x-text="allSelected ? 'Clear Selection' : 'Select All (' + remainingCount + ')'">Select All</span>
                    </button>

                    <span x-show="selectedIds.length > 0"
                          x-cloak
                          class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold tabular-nums"
                          x-text="selectedIds.length + ' selected'"></span>

                    <button type="button"
                            @click="deleteSelected()"
                            :disabled="selectedIds.length === 0 || isDeleting"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 disabled:opacity-45 disabled:cursor-not-allowed text-white text-xs font-bold shadow-2xs transition-colors cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span x-text="isDeleting ? 'Deleting...' : ('Delete Selected' + (selectedIds.length > 0 ? ' (' + selectedIds.length + ')' : ''))">Delete Selected</span>
                    </button>
                </div>
            </div>

            <!-- Inline Status Alert (No Page Reload Required) -->
            <div x-show="statusMessage"
                 x-cloak
                 class="p-3 rounded-lg border text-xs font-medium flex items-center justify-between gap-2"
                 :class="statusType === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800'">
                <span x-text="statusMessage"></span>
                <button type="button" @click="statusMessage = ''" class="text-current opacity-60 hover:opacity-100 text-sm leading-none">&times;</button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                @forelse($product->images as $img)
                    @php
                        $pinnedVariantIds = $img->productImageVariants->pluck('variant_id')->all();
                        $pinnedOptionValueIds = $img->productImageOptionValues->pluck('option_value_id')->all();
                        $pinnedVars = $product->variants->whereIn('id', $pinnedVariantIds);
                        $pinnedVals = $product->options->flatMap->values->whereIn('id', $pinnedOptionValueIds);
                    @endphp
                    <div data-gallery-card="{{ $img->id }}"
                         x-show="!isDeleted({{ $img->id }})"
                         class="rounded-xl border p-3 space-y-2.5 relative flex flex-col justify-between shadow-2xs hover:shadow-xs transition-all"
                         :class="isSelected({{ $img->id }}) ? 'border-rose-500 ring-2 ring-rose-500/25 bg-rose-50/20' : 'border-slate-200 bg-white'"
                         x-data="{ editModal: false, amzModal: false, amzBusy: false }">
                        <div class="space-y-2">
                            <div @click="toggleSelect({{ $img->id }})"
                                 class="aspect-square rounded-lg overflow-hidden bg-slate-100 relative border border-slate-200 cursor-pointer group">
                                <img src="{{ $img->url }}" alt="{{ $img->alt_text }}" class="w-full h-full object-contain">

                                <!-- Multi-select Checkbox -->
                                <label @click.stop
                                       class="absolute top-2 left-2 z-20 inline-flex items-center justify-center p-1 rounded-md bg-white/95 backdrop-blur-xs border shadow-xs cursor-pointer transition-colors"
                                       :class="isSelected({{ $img->id }}) ? 'border-rose-500 ring-2 ring-rose-500/30' : 'border-slate-300 group-hover:border-slate-400'"
                                       title="Select image for bulk delete">
                                    <input type="checkbox"
                                           value="{{ $img->id }}"
                                           :checked="isSelected({{ $img->id }})"
                                           @change="toggleSelect({{ $img->id }})"
                                           class="size-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer">
                                </label>

                                <span data-primary-badge
                                      class="absolute top-2 left-10 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-500 text-slate-950 shadow-xs {{ $img->is_primary ? '' : 'hidden' }}">
                                    PRIMARY
                                </span>

                                @if($img->is_actual_product_image)
                                    <span class="absolute top-2 right-2 px-1.5 py-0.5 rounded text-[9px] font-bold shadow-xs border flex items-center gap-1"
                                          style="background-color: #FBFAF8; color: #580000; border-color: #B08858;">
                                        <svg class="size-2.5 shrink-0" style="color: #B08858;" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        ACTUAL PHOTO
                                    </span>
                                @endif

                                <!-- Quick Reorder Pill on Thumbnail -->
                                <div @click.stop class="absolute bottom-2 left-2 flex items-center bg-black/75 backdrop-blur-xs rounded-md shadow-xs overflow-hidden border border-white/20 text-white z-10">
                                    @if(!$loop->first)
                                        <form method="POST" action="{{ route('admin.images.move', ['image' => $img, 'direction' => 'up']) }}" class="inline" @submit="saveScrollPosition()">
                                            @csrf
                                            <button type="submit" title="Move Up / Earlier (▲)" class="px-2 py-1 hover:bg-white/30 text-white transition-colors flex items-center justify-center font-bold text-xs leading-none cursor-pointer">
                                                ▲
                                            </button>
                                        </form>
                                    @else
                                        <span class="px-2 py-1 text-white/30 cursor-not-allowed flex items-center justify-center text-xs leading-none" title="Already first">
                                            ▲
                                        </span>
                                    @endif
                                    <div class="w-px h-3.5 bg-white/20"></div>
                                    @if(!$loop->last)
                                        <form method="POST" action="{{ route('admin.images.move', ['image' => $img, 'direction' => 'down']) }}" class="inline" @submit="saveScrollPosition()">
                                            @csrf
                                            <button type="submit" title="Move Down / Later (▼)" class="px-2 py-1 hover:bg-white/30 text-white transition-colors flex items-center justify-center font-bold text-xs leading-none cursor-pointer">
                                                ▼
                                            </button>
                                        </form>
                                    @else
                                        <span class="px-2 py-1 text-white/30 cursor-not-allowed flex items-center justify-center text-xs leading-none" title="Already last">
                                            ▼
                                        </span>
                                    @endif
                                </div>

                                <span data-pos-badge class="absolute bottom-2 right-2 px-1.5 py-0.5 rounded text-[9px] font-mono bg-black/60 text-white">
                                    #{{ $img->position }}
                                </span>
                            </div>

                            <div class="text-[11px] text-slate-500 truncate font-mono">
                                {{ $img->width }} &times; {{ $img->height }} px ({{ round($img->byte_size / 1024) }} KB)
                            </div>

                            <!-- Pinned Variation Badges -->
                            <div class="space-y-1">
                                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Current Assignment:</div>
                                <div class="flex items-center gap-1 flex-wrap min-h-6">
                                    @if($img->is_actual_product_image)
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold border"
                                              style="background-color: #FBFAF8; color: #580000; border-color: #B08858;">
                                            <span class="size-1.5 rounded-full" style="background-color: #580000;"></span>
                                            Actual Product Image
                                        </span>
                                    @endif
                                    @if($pinnedVals->isNotEmpty() || $pinnedVars->isNotEmpty())
                                        @foreach($pinnedVals as $pv)
                                            @php
                                                $pvOptName = $optionNameByValueId[$pv->id] ?? 'Option';
                                                $isSizeOpt = str_contains(strtolower($pvOptName), 'size');
                                            @endphp
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $isSizeOpt ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-purple-50 text-purple-700 border-purple-200' }}">
                                                {{ $pvOptName }}: {{ $pv->value }}
                                            </span>
                                        @endforeach
                                        @foreach($pinnedVars as $pVar)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200 font-mono" title="{{ $pVar->sku }}">
                                                {{ $pVar->display_option_label }}
                                            </span>
                                        @endforeach
                                    @else
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] text-slate-500 bg-slate-100">
                                            All Colors (General Photo)
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <!-- Button to Open Assign & Edit Modal -->
                            <button type="button" @click="editModal = true"
                                    class="w-full py-2 px-3 rounded-lg text-xs font-bold bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 transition-colors flex items-center justify-center gap-1.5 shadow-2xs">
                                <svg class="w-3.5 h-3.5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                                <span>Pin to Color / Edit Alt</span>
                            </button>

                            <button type="button" @click="amzModal = true"
                                    class="w-full py-1.5 px-3 rounded-lg text-[11px] font-bold bg-slate-900 hover:bg-slate-800 text-amber-300 border border-slate-800 transition-colors flex items-center justify-center gap-1.5 shadow-2xs cursor-pointer">
                                <span>✨ Make Amazon White-BG</span>
                            </button>

                            <div class="flex items-center justify-between gap-1 text-[11px]">
                                <div class="flex items-center gap-1.5">
                                    <!-- Sequence Up/Down Arrows -->
                                    <div class="inline-flex items-center rounded border border-slate-200 bg-slate-50 overflow-hidden shadow-2xs">
                                        @if(!$loop->first)
                                            <form method="POST" action="{{ route('admin.images.move', ['image' => $img, 'direction' => 'up']) }}" class="inline" @submit="saveScrollPosition()">
                                                @csrf
                                                <button type="submit" title="Move Image Up (#{{ $img->position }} &rarr; #{{ $img->position - 1 }})" class="px-1.5 py-0.5 text-slate-700 hover:bg-slate-200 hover:text-slate-900 transition-colors font-bold text-xs leading-none cursor-pointer">
                                                    ▲
                                                </button>
                                            </form>
                                        @else
                                            <span class="px-1.5 py-0.5 text-slate-300 cursor-not-allowed font-bold text-xs leading-none">
                                                ▲
                                            </span>
                                        @endif
                                        <div class="w-px h-3 bg-slate-200"></div>
                                        @if(!$loop->last)
                                            <form method="POST" action="{{ route('admin.images.move', ['image' => $img, 'direction' => 'down']) }}" class="inline" @submit="saveScrollPosition()">
                                                @csrf
                                                <button type="submit" title="Move Image Down (#{{ $img->position }} &rarr; #{{ $img->position + 1 }})" class="px-1.5 py-0.5 text-slate-700 hover:bg-slate-200 hover:text-slate-900 transition-colors font-bold text-xs leading-none cursor-pointer">
                                                    ▼
                                                </button>
                                            </form>
                                        @else
                                            <span class="px-1.5 py-0.5 text-slate-300 cursor-not-allowed font-bold text-xs leading-none">
                                                ▼
                                            </span>
                                        @endif
                                    </div>

                                    @if(!$img->is_primary)
                                        <form method="POST" action="{{ route('admin.images.set-primary', $img) }}" @submit="saveScrollPosition()">
                                            @csrf
                                            <button type="submit" class="font-semibold text-amber-700 hover:underline">
                                                Make Primary
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-slate-400">Main photo</span>
                                    @endif
                                </div>

                                <form method="POST"
                                      action="{{ route('admin.images.delete', $img) }}"
                                      @submit.prevent="deleteSingle({{ $img->id }}, '{{ route('admin.images.delete', $img) }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            :disabled="isDeleting"
                                            class="font-semibold text-rose-600 hover:underline disabled:opacity-45 cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Assign Variations Modal -->
                        <div x-show="editModal" x-cloak
                             class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-xs flex items-center justify-center p-4"
                             @keydown.escape.window="editModal = false">
                            <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl border border-slate-200 text-left"
                                 @click.outside="editModal = false">
                                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                                    <div>
                                        <h3 class="text-sm font-bold text-slate-900">Pin Image #{{ $img->position }} to Color & Variations</h3>
                                        <p class="text-[11px] text-slate-500">Choose which color is shown in this photo, then click Save Changes.</p>
                                    </div>
                                    <button type="button" @click="editModal = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
                                </div>

                                <form method="POST" action="{{ route('admin.images.update', $img) }}" class="space-y-4" @submit="saveScrollPosition()">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="tab" value="media">

                                    <div class="flex items-center gap-3">
                                        <img src="{{ $img->url }}" class="w-16 h-16 rounded-lg object-contain border border-slate-200 bg-slate-50 shrink-0">
                                        <div class="flex-1 min-w-0">
                                            <label class="block text-xs font-semibold text-slate-700 mb-1">Alt Text</label>
                                            <input type="text" name="alt_text" value="{{ $img->alt_text }}" maxlength="160"
                                                   class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-amber-500">
                                        </div>
                                    </div>

                                    @if($colorOptions->isNotEmpty())
                                        <div class="space-y-2">
                                            <label class="block text-xs font-bold text-slate-800">Pin to {{ $colorOptions->count() === 1 ? $colorOptions->first()->name : 'Color / Design' }}:</label>
                                            <p class="text-[11px] text-slate-500">When shoppers select this variation on your storefront, the gallery will jump to this photo automatically.</p>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                @foreach($colorOptions as $opt)
                                                    @foreach($opt->values as $oval)
                                                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-800 bg-amber-50 hover:bg-amber-100 px-3 py-1.5 rounded-lg border border-amber-300 cursor-pointer font-medium">
                                                            <input type="checkbox" name="option_value_ids[]" value="{{ $oval->id }}"
                                                                   {{ in_array($oval->id, $pinnedOptionValueIds, true) ? 'checked' : '' }}
                                                                   class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                                            <span>{{ $opt->name }}: <strong class="text-amber-900">{{ $oval->value }}</strong></span>
                                                        </label>
                                                    @endforeach
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    @if($otherOptions->isNotEmpty() || $product->variants->count() > 1)
                                        <details class="text-xs text-slate-600 border-t border-slate-100 pt-2 group">
                                            <summary class="cursor-pointer font-medium text-slate-500 hover:text-slate-800 flex items-center gap-1 select-none">
                                                <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                                <span>Advanced: Pin to specific sizes or variant SKUs (Optional)</span>
                                            </summary>
                                            <div class="space-y-3 mt-3 pl-2">
                                                @if($otherOptions->isNotEmpty())
                                                    <div class="space-y-1.5">
                                                        <span class="block text-[11px] font-semibold text-slate-600">Other Options:</span>
                                                        <div class="flex items-center gap-2 flex-wrap">
                                                            @foreach($otherOptions as $opt)
                                                                @foreach($opt->values as $oval)
                                                                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 bg-slate-50 px-2.5 py-1 rounded border border-slate-200 cursor-pointer">
                                                                        <input type="checkbox" name="option_value_ids[]" value="{{ $oval->id }}"
                                                                               {{ in_array($oval->id, $pinnedOptionValueIds, true) ? 'checked' : '' }}
                                                                               class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                                        <span>{{ $opt->name }}: {{ $oval->value }}</span>
                                                                    </label>
                                                                @endforeach
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endif

                                                @if($product->variants->count() > 1)
                                                    <div class="space-y-1.5">
                                                        <span class="block text-[11px] font-semibold text-slate-600">Specific Variant SKUs:</span>
                                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-2.5 bg-slate-50 rounded-lg border border-slate-200">
                                                            @foreach($product->variants as $var)
                                                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 bg-white p-1.5 rounded border border-slate-200 hover:border-amber-400 cursor-pointer">
                                                                    <input type="checkbox" name="variant_ids[]" value="{{ $var->id }}"
                                                                           {{ in_array($var->id, $pinnedVariantIds, true) ? 'checked' : '' }}
                                                                           class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                                    <div class="truncate">
                                                                        <div class="font-mono text-[11px] truncate">{{ $var->sku }}</div>
                                                                        <div class="text-slate-400 text-[10px]">{{ $var->display_option_label }}</div>
                                                                    </div>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </details>
                                    @endif

                                    <div class="pt-2 border-t border-slate-100">
                                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                                            <input type="checkbox" name="is_actual_product_image" value="1" {{ $img->is_actual_product_image ? 'checked' : '' }}
                                                   class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                            <span class="flex items-center gap-1.5">
                                                <span>Mark as Actual Product Image</span>
                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold border"
                                                      style="background-color: #FBFAF8; color: #580000; border-color: #B08858;">
                                                    Trust Badge
                                                </span>
                                            </span>
                                        </label>
                                        <p class="text-[11px] text-slate-400 mt-0.5">
                                            Displays an authentic "Actual Product Image" trust badge on this photo in the storefront gallery.
                                        </p>
                                    </div>

                                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
                                        <button type="button" @click="editModal = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:text-slate-800">
                                            Cancel
                                        </button>
                                        <button type="submit" class="px-5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs shadow-xs transition-all flex items-center gap-1.5">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            <span>Save Changes</span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Amazon White-BG AI Generator Modal -->
                        <div x-show="amzModal" x-cloak
                             class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-xs flex items-center justify-center p-4"
                             @keydown.escape.window="amzModal = false">
                            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl border border-slate-200 text-left"
                                 @click.outside="amzModal = false">
                                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                                    <div>
                                        <h3 class="text-sm font-bold text-slate-900">Generate Amazon Pure White-BG Main Image</h3>
                                        <p class="text-[11px] text-slate-500">Preserves your exact outfit, color &amp; embroidery on a pure #FFFFFF background.</p>
                                    </div>
                                    <button type="button" @click="amzModal = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
                                </div>

                                <form method="POST" action="{{ route('admin.images.amazon-white-bg', $img) }}"
                                      @submit="amzBusy = true; saveScrollPosition()"
                                      class="space-y-3.5">
                                    @csrf
                                    <div class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                        <img src="{{ $img->url }}" class="w-16 h-16 rounded-lg object-contain border border-slate-200 bg-white shrink-0">
                                        <div class="text-[11px] text-slate-600 leading-relaxed">
                                            Saves a <strong>1200&times;1600 / 1600&times;1600 px</strong> uncropped pure-white JPG under <strong>Amazon MAIN Images</strong> (keeping website photos untouched) with the same pinned color tags.
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-700 mb-1">AI Image Engine</label>
                                            <select name="provider" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
                                                <option value="openai">OpenAI ChatGPT (gpt-image-2)</option>
                                                <option value="auto">Auto (OpenAI &rarr; Gemini)</option>
                                                <option value="gemini">Google Gemini (Nano Banana 2)</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-700 mb-1">Image Quality</label>
                                            <select name="quality" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
                                                <option value="medium">Medium (~&#8377;4.50/img)</option>
                                                <option value="high">High (~&#8377;15.50/img)</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Framing &amp; Model Mode</label>
                                        <select name="mode" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs text-slate-900 bg-white">
                                            <option value="model_studio">New Full-Length Studio Model (White BG, No Cropping, Exact Outfit)</option>
                                            <option value="white_bg_clean">Keep Same Model / Product Pose (Pure White BG + Uncrop Padding)</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Optional Notes for AI</label>
                                        <input type="text" name="custom_prompt" maxlength="500"
                                               placeholder="e.g. Drape dupatta over shoulder, show full ankle-length salwar clearly"
                                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs text-slate-900">
                                    </div>

                                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
                                        <button type="button" @click="amzModal = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:text-slate-800">
                                            Cancel
                                        </button>
                                        <button type="submit" :disabled="amzBusy"
                                                class="px-5 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-amber-300 font-bold text-xs shadow-xs transition-all cursor-pointer">
                                            <span x-show="!amzBusy">✨ Generate White-BG Image</span>
                                            <span x-show="amzBusy" x-cloak>⏳ Generating with AI...</span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-span-full py-12 text-center text-slate-400">
                        No images uploaded yet. Products require at least 1 image to be published.
                    </div>
                @endforelse

                @if($product->images->isNotEmpty())
                    <div x-show="remainingCount === 0" x-cloak class="col-span-full py-12 text-center text-slate-400">
                        No images uploaded yet. Products require at least 1 image to be published.
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- TAB 4: SPECIFICATIONS -->
    @php
        $existingSpecs = $product->productAttributes->map(function($a) {
            return ['label' => (string) $a->label, 'value' => (string) $a->value];
        })->values()->all();
        if (empty($existingSpecs)) {
            $existingSpecs = [
                ['label' => 'Fabric', 'value' => 'Pure Cotton'],
                ['label' => 'Country of Origin', 'value' => 'India'],
                ['label' => 'Pattern', 'value' => 'Solid / Printed'],
                ['label' => 'Wash Care', 'value' => 'Hand Wash Separately'],
            ];
        }
    @endphp
    <div x-show="activeTab === 'attributes'" class="space-y-6" x-data="{
        specs: {{ json_encode($existingSpecs) }},
        addSpec(label = '', value = '') {
            this.specs.push({ label: label, value: value });
        },
        removeSpec(index) {
            this.specs.splice(index, 1);
        }
    }">
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200/80 pb-4 gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Product Specifications</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Attributes shown on the product page (e.g. Fabric, Country of Origin, Material, Care). Add or remove rows dynamically.</p>
                </div>
                <button type="button" @click="addSpec('', '')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs tracking-wide uppercase transition-all shadow-2xs shrink-0 self-start sm:self-auto">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add Specification
                </button>
            </div>

            <!-- Quick Add Chips -->
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-2">Quick Add Common Fields:</p>
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="chip in ['Fabric', 'Country of Origin', 'Pattern', 'Fit', 'Sleeve Length', 'Neckline', 'Occasion', 'Wash Care', 'Material', 'Warranty', 'Compatible Devices', 'Package Contents', 'Battery Capacity', 'Dimensions']" :key="chip">
                        <button type="button" @click="addSpec(chip, '')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 text-[11px] font-medium transition-colors border border-slate-200/60">
                            <span class="text-amber-600 font-bold">+</span> <span x-text="chip"></span>
                        </button>
                    </template>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.products.update-attributes', $product) }}" class="space-y-4">
                @csrf
                <div class="space-y-2.5" id="specs-container">
                    <template x-for="(spec, index) in specs" :key="index">
                        <div class="flex items-center gap-3 p-2.5 bg-slate-50/80 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">
                            <span class="text-xs font-mono font-semibold text-slate-400 w-6 text-center select-none" x-text="index + 1"></span>
                            <div class="w-1/3 min-w-[140px]">
                                <input type="text" :name="'attributes[' + index + '][label]'" x-model="spec.label" placeholder="Attribute Title (e.g. Fabric)" required
                                       class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-md text-xs font-semibold text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                            </div>
                            <div class="flex-1">
                                <input type="text" :name="'attributes[' + index + '][value]'" x-model="spec.value" placeholder="Attribute Value (e.g. 100% Pure Cotton)" required
                                       class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-md text-xs text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                            </div>
                            <button type="button" @click="removeSpec(index)"
                                    class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-md transition-colors" title="Delete this row">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                            </button>
                        </div>
                    </template>

                    <div x-show="specs.length === 0" class="p-8 text-center border-2 border-dashed border-slate-200 rounded-xl bg-slate-50/50">
                        <p class="text-sm font-medium text-slate-600">No specifications added yet</p>
                        <p class="text-xs text-slate-400 mt-1">Click the button above or any quick-add chip to add your first specification.</p>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <button type="submit" class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shadow-xs transition-colors">
                        Save Specifications
                    </button>
                    <span class="text-xs text-slate-500" x-text="specs.length + ' specifications configured'"></span>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB: FAQs -->
    @php
        $existingFaqs = ($customFaqs ?? collect())->map(function($f) {
            return [
                'question' => (string) $f->question,
                'answer' => (string) $f->answer,
                'position' => (int) $f->position,
            ];
        })->values()->all();
        $faqMode = old('faq_mode', $productContent?->faq_mode ?? 'INHERIT');
    @endphp
    <div x-show="activeTab === 'faqs'" class="space-y-6" x-data="{
        mode: '{{ $faqMode }}',
        faqs: {{ json_encode($existingFaqs) }},
        addFaq() {
            this.faqs.push({ question: '', answer: '', position: this.faqs.length });
        },
        removeFaq(idx) {
            this.faqs.splice(idx, 1);
        }
    }">
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
            <div class="border-b border-slate-200/80 pb-4">
                <h2 class="text-base font-bold text-slate-900">Product FAQs</h2>
                <p class="text-xs text-slate-500 mt-0.5">Control whether this product inherits default store FAQs, displays custom FAQs, or hides FAQs completely.</p>
            </div>

            <form method="POST" action="{{ route('admin.products.update-faqs', $product) }}" class="space-y-6">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">FAQ Display Mode</label>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <label class="flex items-start gap-3 p-3.5 rounded-lg border cursor-pointer transition-all"
                               :class="mode === 'INHERIT' ? 'border-amber-500 bg-amber-50/50 text-slate-900' : 'border-slate-200 hover:border-slate-300 text-slate-700'">
                            <input type="radio" name="faq_mode" value="INHERIT" x-model="mode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="text-xs font-bold block">Inherit Default FAQs</span>
                                <span class="text-[11px] text-slate-500">Displays general store FAQs configured in Store &rsaquo; FAQs.</span>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 p-3.5 rounded-lg border cursor-pointer transition-all"
                               :class="mode === 'CUSTOM' ? 'border-amber-500 bg-amber-50/50 text-slate-900' : 'border-slate-200 hover:border-slate-300 text-slate-700'">
                            <input type="radio" name="faq_mode" value="CUSTOM" x-model="mode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="text-xs font-bold block">Custom Product FAQs</span>
                                <span class="text-[11px] text-slate-500">Provide specific questions and answers for this exact product.</span>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 p-3.5 rounded-lg border cursor-pointer transition-all"
                               :class="mode === 'NONE' ? 'border-amber-500 bg-amber-50/50 text-slate-900' : 'border-slate-200 hover:border-slate-300 text-slate-700'">
                            <input type="radio" name="faq_mode" value="NONE" x-model="mode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="text-xs font-bold block">Disable FAQs (Hide)</span>
                                <span class="text-[11px] text-slate-500">Do not display any FAQ section on this product's page.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div x-show="mode === 'CUSTOM'" class="space-y-4 pt-4 border-t border-slate-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Custom Questions & Answers</h3>
                            <p class="text-xs text-slate-500">Add question and answer pairs specific to this item.</p>
                        </div>
                        <button type="button" @click="addFaq()"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs transition-all shadow-2xs">
                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            Add FAQ
                        </button>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(faq, idx) in faqs" :key="idx">
                            <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3 relative group">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-slate-500 uppercase font-mono" x-text="'Q' + (idx + 1)"></span>
                                    <button type="button" @click="removeFaq(idx)" class="text-xs text-rose-500 hover:text-rose-700 font-medium">
                                        Delete
                                    </button>
                                </div>
                                <div>
                                    <input type="text" :name="'faqs[' + idx + '][question]'" x-model="faq.question" placeholder="Question (e.g. Is this fabric see-through?)" required
                                           class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs font-semibold text-slate-900 focus:outline-none focus:border-amber-500 shadow-2xs">
                                </div>
                                <div>
                                    <textarea :name="'faqs[' + idx + '][answer]'" x-model="faq.answer" rows="2" placeholder="Answer..." required
                                              class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:outline-none focus:border-amber-500 shadow-2xs"></textarea>
                                </div>
                                <input type="hidden" :name="'faqs[' + idx + '][position]'" :value="idx">
                            </div>
                        </template>

                        <div x-show="faqs.length === 0" class="p-6 text-center border-2 border-dashed border-slate-200 rounded-xl bg-slate-50/50">
                            <p class="text-xs font-semibold text-slate-600">No custom FAQs added yet.</p>
                            <p class="text-xs text-slate-400 mt-1">Click "Add FAQ" above to add your first question & answer.</p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end pt-3 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shadow-xs transition-colors">
                        Save FAQ Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB: QUICK LINKS -->
    @php
        $qlMode = old('quick_links_mode', $productContent?->quick_links_mode ?? 'INHERIT');
        $selectedGroup = old('quick_link_group_id', $productContent?->quick_link_group_id);
    @endphp
    <div x-show="activeTab === 'quick-links'" class="space-y-6" x-data="{ qlMode: '{{ $qlMode }}' }">
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200/80 pb-4 gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Product Quick Links</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Display horizontal pill navigation buttons on this product's detail page.</p>
                </div>
                <a href="{{ route('admin.quick-links.index') }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs font-semibold text-amber-600 hover:text-amber-700 hover:underline">
                    Manage Quick Link Groups &rarr;
                </a>
            </div>

            <form method="POST" action="{{ route('admin.products.update-quick-links', $product) }}" class="space-y-6">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Quick Links Mode</label>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <label class="flex items-start gap-3 p-3.5 rounded-lg border cursor-pointer transition-all"
                               :class="qlMode === 'INHERIT' ? 'border-amber-500 bg-amber-50/50 text-slate-900' : 'border-slate-200 hover:border-slate-300 text-slate-700'">
                            <input type="radio" name="quick_links_mode" value="INHERIT" x-model="qlMode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="text-xs font-bold block">Inherit Category / Store Links</span>
                                <span class="text-[11px] text-slate-500">Uses category quick links, or default product group if enabled.</span>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 p-3.5 rounded-lg border cursor-pointer transition-all"
                               :class="qlMode === 'CUSTOM' ? 'border-amber-500 bg-amber-50/50 text-slate-900' : 'border-slate-200 hover:border-slate-300 text-slate-700'">
                            <input type="radio" name="quick_links_mode" value="CUSTOM" x-model="qlMode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="text-xs font-bold block">Assign Specific Group</span>
                                <span class="text-[11px] text-slate-500">Pick a specific Quick Link group defined in Growth &rsaquo; Quick Links.</span>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 p-3.5 rounded-lg border cursor-pointer transition-all"
                               :class="qlMode === 'NONE' ? 'border-amber-500 bg-amber-50/50 text-slate-900' : 'border-slate-200 hover:border-slate-300 text-slate-700'">
                            <input type="radio" name="quick_links_mode" value="NONE" x-model="qlMode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="text-xs font-bold block">Disable Quick Links (Hide)</span>
                                <span class="text-[11px] text-slate-500">Do not display any quick link pill bar on this product's page.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div x-show="qlMode === 'CUSTOM'" class="space-y-3 pt-4 border-t border-slate-200">
                    <label class="block text-xs font-semibold text-slate-700">Select Quick Link Group</label>
                    <select name="quick_link_group_id" class="w-full sm:w-80 px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:outline-none focus:border-amber-500 shadow-2xs">
                        <option value="">-- Choose Quick Link Group --</option>
                        @foreach($quickLinkGroups ?? [] as $grp)
                            <option value="{{ $grp->id }}" {{ ($selectedGroup == $grp->id) ? 'selected' : '' }}>
                                {{ $grp->title }} ({{ $grp->quickLinks->count() }} links)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center justify-end pt-3 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shadow-xs transition-colors">
                        Save Quick Links Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB 5: DANGER ZONE -->
    <div x-show="activeTab === 'danger'" class="space-y-6">
        <div class="rounded-xl border border-rose-200 bg-white shadow-xs p-6 space-y-4">
            <h2 class="text-base font-bold text-rose-700 border-b border-rose-100 pb-3">Danger Zone</h2>

            @if($product->status->value === 'ARCHIVED')
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Restore Product</h3>
                        <p class="text-xs text-slate-500">Restores this archived product to Draft status.</p>
                    </div>
                    <form method="POST" action="{{ route('admin.products.restore', $product) }}">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-300 text-xs font-semibold transition-colors">
                            Restore to Draft
                        </button>
                    </form>
                </div>
            @else
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Archive Product</h3>
                        <p class="text-xs text-slate-500">
                            Retires the product from catalog. Its URL and SKUs stay reserved and historic order records remain intact.
                        </p>
                    </div>
                    <form method="POST" action="{{ route('admin.products.archive', $product) }}" onsubmit="return confirm('Archive this product?');">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-300 text-xs font-semibold transition-colors">
                            Archive Product
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>

<script>
function productVideosManager() {
    return {
        isDownloadingReel: false,
        downloadingVideoId: null,
        downloadSuccess: false,
        downloadError: '',
        downloadStatus: 'Initializing video generator...',
        downloadSubtext: 'Composing vertical 9:16 video with floating product details card...',
        currentStep: 1,

        async downloadVideoReel(videoId, url, fallbackFilename) {
            if (this.isDownloadingReel) return;
            this.isDownloadingReel = true;
            this.downloadingVideoId = videoId;
            this.downloadSuccess = false;
            this.downloadError = '';
            this.currentStep = 1;
            this.downloadStatus = 'Processing source video & overlay graphic...';
            this.downloadSubtext = 'Using FFmpeg to compose Watch in Motion floating card, pricing, and Buy Now CTA...';

            const stepTimer = setInterval(() => {
                if (this.currentStep === 1) {
                    this.currentStep = 2;
                    this.downloadStatus = 'Rendering 9:16 vertical video...';
                    this.downloadSubtext = 'Composing translucent card, price tags, and high-definition h.264 stream...';
                } else if (this.currentStep === 2) {
                    this.currentStep = 3;
                    this.downloadStatus = 'Finalizing video stream & preparing download...';
                    this.downloadSubtext = 'Almost ready! Saving MP4 for instant browser download...';
                }
            }, 3500);

            try {
                const res = await fetch(url, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'video/mp4, application/json'
                    }
                });

                clearInterval(stepTimer);

                if (!res.ok) {
                    let errText = 'Server returned error ' + res.status;
                    try {
                        const errJson = await res.json();
                        errText = errJson.message || errText;
                    } catch(e) {}
                    throw new Error(errText);
                }

                this.currentStep = 4;
                this.downloadSuccess = true;
                this.downloadStatus = 'Reel Ready! Downloading now...';
                this.downloadSubtext = 'Your browser download will begin in a moment.';

                const blob = await res.blob();
                let filename = fallbackFilename || 'Dhansree-Watch-in-Motion-Reel.mp4';
                const disposition = res.headers.get('Content-Disposition');
                if (disposition && disposition.indexOf('filename=') !== -1) {
                    const matches = /filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/.exec(disposition);
                    if (matches != null && matches[1]) {
                        filename = matches[1].replace(/['"]/g, '');
                    }
                }

                const blobUrl = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.style.display = 'none';
                a.href = blobUrl;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                setTimeout(() => {
                    document.body.removeChild(a);
                    window.URL.revokeObjectURL(blobUrl);
                }, 2000);

                setTimeout(() => {
                    this.isDownloadingReel = false;
                    this.downloadingVideoId = null;
                    this.downloadSuccess = false;
                }, 2500);
            } catch (err) {
                clearInterval(stepTimer);
                this.downloadError = err.message || 'Failed to download Watch in Motion Reel. Please try again.';
                this.downloadStatus = 'Download Failed';
                this.downloadSubtext = this.downloadError;
            }
        }
    };
}

function copyProductLink(url, btn) {
    const textSpan = btn.querySelector('.btn-text');
    const origText = textSpan ? textSpan.innerText : 'Copy Link';

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(() => {
            if (textSpan) textSpan.innerText = 'Copied!';
            btn.classList.add('text-emerald-700', 'border-emerald-400', 'bg-emerald-50');
            setTimeout(() => {
                if (textSpan) textSpan.innerText = origText;
                btn.classList.remove('text-emerald-700', 'border-emerald-400', 'bg-emerald-50');
            }, 2000);
        });
    } else {
        const textarea = document.createElement('textarea');
        textarea.value = url;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        try {
            document.execCommand('copy');
            if (textSpan) textSpan.innerText = 'Copied!';
            setTimeout(() => { if (textSpan) textSpan.innerText = origText; }, 2000);
        } catch (e) {
            prompt('Copy product link:', url);
        }
        document.body.removeChild(textarea);
    }
}

function productGalleryManager(config) {
    return {
        allIds: (config.initialIds || []).map(Number),
        selectedIds: [],
        deletedIds: [],
        remainingCount: (config.initialIds || []).length,
        isDeleting: false,
        statusMessage: '',
        statusType: 'success',
        bulkDeleteUrl: config.bulkDeleteUrl,
        csrfToken: config.csrfToken,

        init() {
            const savedScroll = sessionStorage.getItem('dhansree_gallery_scroll');
            if (savedScroll !== null) {
                sessionStorage.removeItem('dhansree_gallery_scroll');
                const y = parseInt(savedScroll, 10);
                if (!Number.isNaN(y) && y > 0) {
                    requestAnimationFrame(() => window.scrollTo({ top: y, behavior: 'instant' }));
                }
            }
        },

        saveScrollPosition() {
            sessionStorage.setItem('dhansree_gallery_scroll', String(window.scrollY || window.pageYOffset || 0));
        },

        get activeIds() {
            return this.allIds.filter(id => !this.deletedIds.includes(id));
        },

        get allSelected() {
            const active = this.activeIds;
            return active.length > 0 && active.every(id => this.selectedIds.includes(id));
        },

        isDeleted(id) {
            return this.deletedIds.includes(Number(id));
        },

        isSelected(id) {
            id = Number(id);
            return !this.isDeleted(id) && this.selectedIds.includes(id);
        },

        toggleSelect(id) {
            id = Number(id);
            if (this.isDeleted(id)) return;
            if (this.selectedIds.includes(id)) {
                this.selectedIds = this.selectedIds.filter(item => item !== id);
            } else {
                this.selectedIds = [...this.selectedIds, id];
            }
        },

        toggleSelectAll() {
            if (this.allSelected) {
                this.selectedIds = [];
            } else {
                this.selectedIds = [...this.activeIds];
            }
        },

        recomputeBadges() {
            this.$nextTick(() => {
                const cards = this.$el.querySelectorAll('[data-gallery-card]');
                let pos = 0;
                cards.forEach((card) => {
                    const cardId = Number(card.getAttribute('data-gallery-card'));
                    if (this.deletedIds.includes(cardId)) return;

                    const posBadge = card.querySelector('[data-pos-badge]');
                    if (posBadge) posBadge.textContent = '#' + pos;

                    const primaryBadge = card.querySelector('[data-primary-badge]');
                    if (primaryBadge) {
                        primaryBadge.classList.toggle('hidden', pos !== 0);
                    }
                    pos++;
                });
            });
        },

        applyDeletion(removedIds, message, serverRemainingCount) {
            const removedSet = new Set((removedIds || []).map(Number));
            this.deletedIds = [...new Set([...this.deletedIds, ...removedSet])];
            this.selectedIds = this.selectedIds.filter(id => !removedSet.has(id));
            this.remainingCount = (typeof serverRemainingCount === 'number')
                ? serverRemainingCount
                : this.activeIds.length;
            this.statusType = 'success';
            this.statusMessage = message || 'Deleted successfully.';
            this.recomputeBadges();
        },

        async deleteSingle(id, url) {
            if (this.isDeleting) return;
            if (!confirm('Delete this image?')) return;

            this.isDeleting = true;
            this.statusMessage = '';
            try {
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json',
                    },
                });
                const payload = await res.json().catch(() => ({}));
                if (!res.ok || payload.success === false) {
                    throw new Error(payload.message || 'Failed to delete image.');
                }
                this.applyDeletion(payload.deleted_ids || [id], payload.message, payload.remaining_count);
            } catch (err) {
                this.statusType = 'error';
                this.statusMessage = err.message || 'Failed to delete image.';
            } finally {
                this.isDeleting = false;
            }
        },

        async deleteSelected() {
            if (this.isDeleting || this.selectedIds.length === 0) return;
            const count = this.selectedIds.length;
            if (!confirm('Delete ' + count + ' selected image' + (count === 1 ? '' : 's') + '? This cannot be undone.')) {
                return;
            }

            this.isDeleting = true;
            this.statusMessage = '';
            try {
                const res = await fetch(this.bulkDeleteUrl, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ image_ids: this.selectedIds }),
                });
                const payload = await res.json().catch(() => ({}));
                if (!res.ok || payload.success === false) {
                    throw new Error(payload.message || 'Failed to delete selected images.');
                }
                this.applyDeletion(payload.deleted_ids || this.selectedIds, payload.message, payload.remaining_count);
            } catch (err) {
                this.statusType = 'error';
                this.statusMessage = err.message || 'Failed to delete selected images.';
            } finally {
                this.isDeleting = false;
            }
        },
    };
}

document.addEventListener('DOMContentLoaded', function () {
    const editSlugInput = document.getElementById('edit-product-slug');
    const editSlugWrapper = document.getElementById('edit-slug-wrapper');
    const editSlugStatus = document.getElementById('edit-slug-availability-status');
    if (!editSlugInput || !editSlugStatus) return;

    const checkUrl = editSlugInput.getAttribute('data-check-url');
    const ignoreId = editSlugInput.getAttribute('data-ignore-id');
    const originalSlug = editSlugInput.getAttribute('data-original-slug');
    let timer = null;

    async function checkEditSlug() {
        const val = editSlugInput.value.trim();
        if (!val || val === originalSlug) {
            editSlugStatus.textContent = '';
            editSlugWrapper?.classList.remove('border-emerald-400', 'border-rose-500', 'ring-1', 'ring-rose-500');
            return;
        }
        try {
            const params = new URLSearchParams({ slug: val, ignore_id: ignoreId || '' });
            const res = await fetch(checkUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            editSlugWrapper?.classList.remove('border-slate-300', 'border-emerald-400', 'border-rose-500', 'ring-1', 'ring-rose-500');
            if (data.available) {
                editSlugWrapper?.classList.add('border-emerald-400');
                editSlugStatus.className = 'text-[11px] mt-1 font-medium text-emerald-700';
                editSlugStatus.textContent = '✓ ' + (data.message || 'Available');
            } else {
                editSlugWrapper?.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                editSlugStatus.className = 'text-[11px] mt-1 font-medium text-rose-600';
                editSlugStatus.textContent = '✕ ' + (data.message || 'Duplicate URL');
            }
        } catch (e) {}
    }

    editSlugInput.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(checkEditSlug, 280);
    });
    editSlugInput.addEventListener('blur', checkEditSlug);
});
</script>
@endsection
