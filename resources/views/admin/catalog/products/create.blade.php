@extends('layouts.admin')

@section('title', 'Add Product')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <!-- Breadcrumb -->
    <div class="flex items-center gap-2 text-sm text-slate-500">
        <a href="{{ route('admin.products.index') }}" class="hover:text-amber-600 transition-colors">Products</a>
        <span>&rsaquo;</span>
        <span class="text-slate-800 font-medium">Add Product</span>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-200 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Add Product</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">Quickly create a product with its default variant and inventory. You can add multi-variants and images on the next screen.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('admin.products.ai-template', ['type' => 'women']) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs shadow-2xs transition-colors">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                Women CSV Template
            </a>
            <a href="{{ route('admin.products.ai-template', ['type' => 'bedsheet']) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs shadow-2xs transition-colors">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                Bedsheet CSV Template
            </a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.products.store') }}" class="space-y-6">
        @csrf

        <!-- Product Details Card -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-200/80 pb-3">Basic Information</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Product Title <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" id="product-name" value="{{ old('name') }}" required maxlength="150"
                           placeholder="e.g. Women Hand Embroidered Cotton Kurti"
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    @error('name')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="sm:col-span-2">
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label for="product-slug" class="block text-xs font-semibold text-slate-700">
                            Product URL Slug <span class="text-slate-400 font-normal">(Auto-includes SKU for unique product URL)</span>
                        </label>
                        <button type="button" id="slug-reset-auto-btn"
                                class="hidden text-[11px] font-semibold text-amber-700 hover:underline cursor-pointer">
                            Reset to Title + SKU
                        </button>
                    </div>
                    <div id="product-slug-wrapper" class="flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden focus-within:border-amber-500 focus-within:ring-1 focus-within:ring-amber-500 shadow-2xs transition-colors">
                        <span class="px-3 text-xs text-slate-500 font-mono select-none bg-slate-50 border-r border-slate-200 py-2.5 shrink-0">/product/</span>
                        <input type="text" name="slug" id="product-slug" value="{{ old('slug') }}" maxlength="100"
                               placeholder="Auto-generated with Title + SKU (e.g. women-kurti-dswks-101)"
                               class="w-full py-2.5 px-3 bg-transparent text-sm text-slate-900 font-mono placeholder-slate-400 focus:outline-none">
                    </div>
                    @error('slug')<p class="text-xs text-rose-600 mt-1 font-medium">{{ $message }}</p>@enderror
                    <p id="slug-availability-status" class="text-[11px] text-slate-500 mt-1">
                        Leave blank or enter SKU below &mdash; SKU is appended automatically so products with the same name never share a duplicate URL.
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Category <span class="text-rose-500">*</span></label>
                    <select name="category_id" required class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        <option value="">Select Category...</option>
                        @foreach($categoryOptions as $opt)
                            <option value="{{ $opt['id'] }}" {{ old('category_id') == $opt['id'] ? 'selected' : '' }}>
                                {{ str_repeat('— ', $opt['depth'] - 1) }}{{ $opt['name'] }} ({{ $opt['label'] }})
                            </option>
                        @endforeach
                    </select>
                    @error('category_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Brand (Optional)</label>
                    <input type="text" name="brand" value="{{ old('brand', 'Dhansree') }}" maxlength="80"
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Display Ranking / Priority</label>
                    <input type="number" name="ranking" value="{{ old('ranking') }}" min="1" max="999999" placeholder="e.g. 1 (highest), 2, 3..."
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    <p class="text-[11px] text-slate-500 mt-1">Products with ranking 1, 2, 3... appear first on the New Arrivals section and listing pages.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Card Image Aspect Ratio</label>
                    <select name="card_shape" class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        <option value="PORTRAIT" {{ old('card_shape', 'PORTRAIT') === 'PORTRAIT' ? 'selected' : '' }}>Portrait (4:5 — 800×1000 / 1600×2000 Fashion & Tall Linen)</option>
                        <option value="SQUARE" {{ old('card_shape') === 'SQUARE' ? 'selected' : '' }}>Square (1:1 — 1000×1000 Square Bedsheets & Flatlays)</option>
                    </select>
                    <p class="text-[11px] text-slate-500 mt-1">Select Square (1000×1000) or Portrait (800×1000) based on your uploaded bedsheet or apparel image size.</p>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Short Summary / Highlights</label>
                    <input type="text" name="short_description" value="{{ old('short_description') }}" maxlength="300"
                           placeholder="Key selling points, fabric, fit..."
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Full Description</label>
                    <textarea name="description" rows="4" placeholder="Detailed product description, fabric care instructions, sizing details..."
                              class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">{{ old('description') }}</textarea>
                </div>
            </div>
        </div>

        <!-- Pricing & Inventory Card -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 pb-3">
                <h2 class="text-base font-bold text-slate-900">Pricing & Inventory</h2>
                <div class="flex items-center gap-2">
                    @if(!empty($defaultCouponConfig))
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span>Default Coupon:</span>
                            <span class="font-mono font-bold">{{ $defaultCouponConfig['code'] }}</span>
                            <span>({{ $defaultCouponConfig['label'] }})</span>
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                            No Default Coupon Active
                        </span>
                    @endif
                    <button type="button" id="pricing-reset-auto-btn"
                            class="hidden px-2.5 py-1 rounded-lg text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition-colors">
                        Reset Auto-Calc
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Cost Price (₹)</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">₹</span>
                        <input type="number" step="0.01" min="0" name="cost_rupees" id="cost-price-input" value="{{ old('cost_rupees') }}" placeholder="1000.00"
                               class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">Auto-calculates MRP &amp; Selling Price.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Markup Multiplier</label>
                    <div class="relative">
                        <input type="number" step="0.05" min="0.1" max="50" name="markup_multiplier" id="markup-input" value="{{ old('markup_multiplier', $defaultMarkup ?? 1.7) }}" placeholder="1.7"
                               class="w-full pl-3.5 pr-8 py-2.5 bg-white border border-slate-300 rounded-lg text-sm font-semibold text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs font-semibold">&times;</span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">Default 1.7&times; for Women's Suits (editable).</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">MRP / Strikethrough (₹)</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">₹</span>
                        <input type="number" step="0.01" min="0" name="mrp_rupees" id="mrp-price-input" value="{{ old('mrp_rupees') }}" placeholder="2200.00"
                               class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    </div>
                    <p id="mrp-helper-text" class="text-[11px] text-slate-500 mt-1">Auto: Cost + ₹{{ number_format($defaultMrpAddon ?? 1200, 0) }} (must be &ge; Selling Price).</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Selling Price (₹) <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">₹</span>
                        <input type="number" step="0.01" min="0" name="price_rupees" id="selling-price-input" value="{{ old('price_rupees') }}" required placeholder="1889.00"
                               class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-lg text-sm font-semibold text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    </div>
                    @error('price_rupees')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    <p class="text-[11px] text-slate-500 mt-1">Catalog price (before coupon discount).</p>
                </div>
            </div>

            <!-- Live Actual Selling Price & Margin Preview -->
            <div id="actual-selling-price-preview" class="rounded-xl border border-emerald-200/80 bg-gradient-to-r from-emerald-50/70 via-white to-amber-50/60 p-4">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 items-center">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Target Net (Cost &times; Markup)</p>
                        <p id="preview-target-net" class="text-sm font-bold text-slate-800 mt-0.5">—</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            Default Coupon {{ !empty($defaultCouponConfig) ? '(' . $defaultCouponConfig['code'] . ')' : '' }}
                        </p>
                        <p id="preview-coupon-discount" class="text-sm font-bold text-amber-700 mt-0.5">—</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">Actual Selling Price</p>
                        <p id="preview-actual-price" class="text-lg font-extrabold text-emerald-700 mt-0.5">—</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Est. Profit vs Cost</p>
                        <p id="preview-profit-margin" class="text-sm font-bold text-slate-800 mt-0.5">—</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 pt-1">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">SKU (Stock Keeping Unit)</label>
                    <input type="text" name="sku" id="product-sku" value="{{ old('sku') }}" maxlength="64" placeholder="Auto-generated if blank"
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm font-mono text-slate-900 placeholder-slate-400 uppercase focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    @error('sku')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Initial Stock Quantity</label>
                    <input type="number" min="0" name="initial_stock" value="{{ old('initial_stock', '10') }}"
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    <p class="text-[11px] text-slate-500 mt-1">Allocated to default location (Main).</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Weight (Grams)</label>
                    <input type="number" min="0" name="weight_grams" value="{{ old('weight_grams', '250') }}"
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    <p class="text-[11px] text-slate-500 mt-1">Required for Shiprocket courier rates.</p>
                </div>
            </div>
        </div>

        <!-- Tax & Logistics Card -->
        <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs p-6 space-y-5">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-200/80 pb-3">GST Tax & Invoicing</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">HSN Code <span class="text-amber-700 font-normal">(Required on GST invoices)</span></label>
                    <input type="text" name="hsn_code" value="{{ old('hsn_code') }}" maxlength="8" placeholder="e.g. 6204, 8517"
                           class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm font-mono text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                    <p class="text-[11px] text-slate-500 mt-1">4, 6, or 8 digits. Apparel: 6204/6206, Electronics: 8517.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">GST Rate</label>
                    <select name="gst_rate_bps" class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs">
                        <option value="">Inherit Store Default ({{ ($defaultGstRateBps ?? 1800) / 100 }}%)</option>
                        <option value="500" {{ old('gst_rate_bps') == 500 ? 'selected' : '' }}>5% (500 bps - Apparel &le; ₹1000)</option>
                        <option value="1200" {{ old('gst_rate_bps') == 1200 ? 'selected' : '' }}>12% (1200 bps - Apparel &gt; ₹1000)</option>
                        <option value="1800" {{ old('gst_rate_bps') == 1800 ? 'selected' : '' }}>18% (1800 bps - Standard / Gadgets)</option>
                        <option value="2800" {{ old('gst_rate_bps') == 2800 ? 'selected' : '' }}>28% (2800 bps - Luxury items)</option>
                        <option value="0" {{ old('gst_rate_bps') === '0' ? 'selected' : '' }}>0% (Exempt)</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Submit Actions -->
        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('admin.products.index') }}" class="px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 hover:text-slate-900 text-sm font-semibold transition-colors shadow-2xs">
                Cancel
            </a>
            <button type="submit" class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-sm shadow-xs transition-all">
                Create Product & Continue &rarr;
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const couponConfig = @json($defaultCouponConfig ?? null);
    const defaultMrpAddon = {{ (int) ($defaultMrpAddon ?? 1200) }};
    const defaultMarkup = {{ (float) ($defaultMarkup ?? 1.7) }};

    const costInput = document.getElementById('cost-price-input');
    const markupInput = document.getElementById('markup-input');
    const mrpInput = document.getElementById('mrp-price-input');
    const priceInput = document.getElementById('selling-price-input');
    const resetBtn = document.getElementById('pricing-reset-auto-btn');
    const mrpHelper = document.getElementById('mrp-helper-text');

    const previewTargetNet = document.getElementById('preview-target-net');
    const previewCouponDiscount = document.getElementById('preview-coupon-discount');
    const previewActualPrice = document.getElementById('preview-actual-price');
    const previewProfitMargin = document.getElementById('preview-profit-margin');

    if (!costInput || !markupInput || !mrpInput || !priceInput) return;

    let priceManuallyEdited = priceInput.value.trim() !== '';
    let mrpManuallyEdited = mrpInput.value.trim() !== '';

    function formatInr(num) {
        if (num === null || num === undefined || isNaN(num)) return '—';
        return '₹' + Math.round(num).toLocaleString('en-IN');
    }

    function computeCouponDiscountForCatalogPrice(catalogPrice) {
        if (!couponConfig || catalogPrice <= 0) return 0;
        if (couponConfig.type === 'PERCENTAGE') {
            return catalogPrice * (parseFloat(couponConfig.rate) || 0);
        }
        if (couponConfig.type === 'FIXED_AMOUNT') {
            return parseFloat(couponConfig.fixed_rupees) || 0;
        }
        return 0;
    }

    function computeCatalogPriceFromTarget(targetNetPrice) {
        if (targetNetPrice <= 0) return 0;
        if (!couponConfig) return Math.round(targetNetPrice);

        if (couponConfig.type === 'PERCENTAGE') {
            const rate = parseFloat(couponConfig.rate) || 0;
            if (rate > 0 && rate < 1) {
                return Math.round(targetNetPrice / (1 - rate));
            }
        } else if (couponConfig.type === 'FIXED_AMOUNT') {
            const fixed = parseFloat(couponConfig.fixed_rupees) || 0;
            return Math.round(targetNetPrice + fixed);
        }
        return Math.round(targetNetPrice);
    }

    function toggleResetButton() {
        if (!resetBtn) return;
        if (priceManuallyEdited || mrpManuallyEdited) {
            resetBtn.classList.remove('hidden');
        } else {
            resetBtn.classList.add('hidden');
        }
    }

    function recalculateFromCostAndMarkup(forceAll = false) {
        const cost = parseFloat(costInput.value);
        const markup = parseFloat(markupInput.value) || defaultMarkup;

        if (!isNaN(cost) && cost > 0) {
            const targetNet = cost * markup;
            const autoSellingPrice = computeCatalogPriceFromTarget(targetNet);

            if (forceAll || !priceManuallyEdited) {
                priceInput.value = autoSellingPrice > 0 ? autoSellingPrice : '';
            }

            const currentSelling = parseFloat(priceInput.value) || autoSellingPrice;
            const rawSuggestedMrp = Math.round(cost + defaultMrpAddon);
            const effectiveAutoMrp = Math.max(rawSuggestedMrp, Math.round(currentSelling));

            if (forceAll || !mrpManuallyEdited) {
                mrpInput.value = effectiveAutoMrp;
                if (mrpHelper) {
                    if (effectiveAutoMrp > rawSuggestedMrp) {
                        mrpHelper.textContent = `Auto: Cost + ₹${defaultMrpAddon.toLocaleString('en-IN')} was ₹${rawSuggestedMrp.toLocaleString('en-IN')}; matched to Selling Price (₹${effectiveAutoMrp.toLocaleString('en-IN')}).`;
                    } else {
                        mrpHelper.textContent = `Auto: Cost + ₹${defaultMrpAddon.toLocaleString('en-IN')} (editable).`;
                    }
                }
            }
        } else if (forceAll) {
            priceInput.value = '';
            mrpInput.value = '';
        }

        updatePreview();
        toggleResetButton();
    }

    function updatePreview() {
        const cost = parseFloat(costInput.value);
        const markup = parseFloat(markupInput.value) || defaultMarkup;
        const catalogPrice = parseFloat(priceInput.value);

        if (!isNaN(cost) && cost > 0) {
            previewTargetNet.textContent = formatInr(cost * markup);
        } else {
            previewTargetNet.textContent = '—';
        }

        if (isNaN(catalogPrice) || catalogPrice <= 0) {
            previewCouponDiscount.textContent = couponConfig ? `-${couponConfig.label}` : '₹0';
            previewActualPrice.textContent = '—';
            previewProfitMargin.textContent = '—';
            previewProfitMargin.className = 'text-sm font-bold text-slate-800 mt-0.5';
            return;
        }

        const discountAmt = computeCouponDiscountForCatalogPrice(catalogPrice);
        const actualCustomerPrice = Math.max(1, Math.round(catalogPrice - discountAmt));

        if (couponConfig && discountAmt > 0) {
            previewCouponDiscount.textContent = `-${formatInr(discountAmt)} (${couponConfig.label})`;
        } else {
            previewCouponDiscount.textContent = '₹0 (No coupon)';
        }

        previewActualPrice.textContent = formatInr(actualCustomerPrice);

        if (!isNaN(cost) && cost > 0) {
            const profit = actualCustomerPrice - cost;
            const marginPct = ((profit / actualCustomerPrice) * 100).toFixed(1);
            const sign = profit >= 0 ? '+' : '-';
            previewProfitMargin.textContent = `${sign}${formatInr(Math.abs(profit))} (${marginPct}%)`;
            previewProfitMargin.className = profit >= 0
                ? 'text-sm font-bold text-emerald-700 mt-0.5'
                : 'text-sm font-bold text-rose-600 mt-0.5';
        } else {
            previewProfitMargin.textContent = 'Enter cost to view';
            previewProfitMargin.className = 'text-sm font-bold text-slate-500 mt-0.5';
        }
    }

    costInput.addEventListener('input', function () {
        // Changing cost refreshes auto-calculated fields unless reset logic wants lock;
        // unlock so updating cost immediately updates Selling Price & MRP for quick entry.
        priceManuallyEdited = false;
        mrpManuallyEdited = false;
        recalculateFromCostAndMarkup();
    });

    markupInput.addEventListener('input', function () {
        priceManuallyEdited = false;
        recalculateFromCostAndMarkup();
    });

    mrpInput.addEventListener('input', function () {
        mrpManuallyEdited = mrpInput.value.trim() !== '';
        toggleResetButton();
    });

    priceInput.addEventListener('input', function () {
        priceManuallyEdited = priceInput.value.trim() !== '';
        updatePreview();
        toggleResetButton();
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            priceManuallyEdited = false;
            mrpManuallyEdited = false;
            recalculateFromCostAndMarkup(true);
        });
    }

    updatePreview();
    toggleResetButton();

    // --- Product URL Slug Auto-Sync (Title + SKU) & Live Duplicate Check ---
    const nameInput = document.getElementById('product-name');
    const skuInput = document.getElementById('product-sku');
    const slugInput = document.getElementById('product-slug');
    const slugWrapper = document.getElementById('product-slug-wrapper');
    const slugStatusEl = document.getElementById('slug-availability-status');
    const slugResetBtn = document.getElementById('slug-reset-auto-btn');
    const createForm = slugInput ? slugInput.closest('form') : null;
    const checkSlugEndpoint = @json(route('admin.products.check-slug'));

    if (nameInput && skuInput && slugInput) {
        let slugManuallyEdited = slugInput.value.trim() !== '';
        let slugHasDuplicate = false;
        let slugTimer = null;

        function jsSlugify(text) {
            return String(text || '')
                .replace(/&/g, ' and ')
                .replace(/['’]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
        }

        function buildSlugWithSku(name, sku) {
            const nameSlug = jsSlugify(name).slice(0, 100).replace(/-+$/, '') || '';
            const skuSlug = jsSlugify(sku).slice(0, 88).replace(/-+$/, '') || '';
            if (!nameSlug) return skuSlug;
            if (!skuSlug) return nameSlug;
            if (nameSlug === skuSlug || nameSlug.endsWith('-' + skuSlug)) {
                return nameSlug.slice(0, 100).replace(/-+$/, '');
            }
            const maxNameLen = Math.max(8, 100 - skuSlug.length - 1);
            const trimmedName = nameSlug.slice(0, maxNameLen).replace(/-+$/, '');
            return (trimmedName ? trimmedName + '-' : '') + skuSlug;
        }

        function renderSlugStatus(available, message, isNeutral = false) {
            slugHasDuplicate = !isNeutral && !available;
            if (slugWrapper) {
                slugWrapper.classList.remove('border-slate-300', 'border-emerald-400', 'border-rose-500', 'ring-1', 'ring-rose-500');
                if (isNeutral) {
                    slugWrapper.classList.add('border-slate-300');
                } else if (available) {
                    slugWrapper.classList.add('border-emerald-400');
                } else {
                    slugWrapper.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                }
            }
            if (slugStatusEl) {
                slugStatusEl.textContent = message;
                slugStatusEl.className = 'text-[11px] mt-1 font-medium ' + (
                    isNeutral ? 'text-slate-500' : (available ? 'text-emerald-700' : 'text-rose-600')
                );
            }
        }

        async function verifySlugAvailability() {
            const explicitSlug = slugInput.value.trim();
            const titleVal = nameInput.value.trim();
            const skuVal = skuInput.value.trim();

            if (!explicitSlug && !titleVal) {
                renderSlugStatus(true, 'Leave blank or enter SKU below — SKU is appended automatically so products with the same name never share a duplicate URL.', true);
                return;
            }

            const params = new URLSearchParams();
            if (explicitSlug) {
                params.set('slug', explicitSlug);
            } else {
                params.set('name', titleVal);
                params.set('sku', skuVal);
            }

            try {
                const res = await fetch(checkSlugEndpoint + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!data.slug) return;
                if (!explicitSlug && !skuVal) {
                    renderSlugStatus(true, 'Preview (SKU will append automatically): /product/' + data.slug + '-<sku>', true);
                    return;
                }
                renderSlugStatus(Boolean(data.available), (data.available ? '✓ ' : '✕ ') + (data.message || ''));
            } catch (e) {
                // Non-blocking fallback: server validates on submit
            }
        }

        function scheduleSlugCheck() {
            clearTimeout(slugTimer);
            slugTimer = setTimeout(verifySlugAvailability, 280);
        }

        function syncAutoSlug() {
            if (slugResetBtn) {
                slugResetBtn.classList.toggle('hidden', !slugManuallyEdited);
            }
            if (slugManuallyEdited) {
                scheduleSlugCheck();
                return;
            }

            const titleVal = nameInput.value.trim();
            const skuVal = skuInput.value.trim();

            if (titleVal && skuVal) {
                slugInput.value = buildSlugWithSku(titleVal, skuVal);
            } else {
                // Keep empty when SKU is blank so server generates SKU first and embeds it in the final slug
                slugInput.value = '';
                const previewName = jsSlugify(titleVal);
                slugInput.placeholder = previewName
                    ? `Auto: ${previewName}-<sku>`
                    : 'Auto-generated with Title + SKU (e.g. women-kurti-dswks-101)';
            }

            scheduleSlugCheck();
        }

        nameInput.addEventListener('input', syncAutoSlug);
        skuInput.addEventListener('input', syncAutoSlug);
        slugInput.addEventListener('input', function () {
            slugManuallyEdited = slugInput.value.trim() !== '';
            if (slugResetBtn) {
                slugResetBtn.classList.toggle('hidden', !slugManuallyEdited);
            }
            scheduleSlugCheck();
        });
        slugInput.addEventListener('blur', verifySlugAvailability);

        if (slugResetBtn) {
            slugResetBtn.addEventListener('click', function () {
                slugManuallyEdited = false;
                syncAutoSlug();
            });
        }

        if (createForm) {
            createForm.addEventListener('submit', function (e) {
                if (slugHasDuplicate) {
                    e.preventDefault();
                    slugInput.focus();
                    slugInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        }

        if (slugInput.value.trim() !== '' || nameInput.value.trim() !== '') {
            verifySlugAvailability();
        }
    }
});
</script>
@endsection
