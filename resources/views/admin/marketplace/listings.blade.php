@extends('layouts.admin')

@section('title', 'Marketplace Listings & Export')

@section('content')
@php
    $isMeeshoBedsheetDefault = str_contains(strtolower($selectedTemplate?->name ?? ''), 'bedsheet');
    $isFlipkartSelected = str_contains(strtolower($selectedTemplate?->platform ?? ''), 'flipkart') || str_contains(strtolower($selectedTemplate?->name ?? ''), 'flipkart');
    $isAmazonSelected = str_contains(strtolower($selectedTemplate?->platform ?? ''), 'amazon') || str_contains(strtolower($selectedTemplate?->name ?? ''), 'amazon');
    $defaultFlipkartKind = $products->contains(fn ($p) => !str_contains(strtolower(($p->category?->slug ?? '') . ' ' . ($p->category?->name ?? '') . ' ' . $p->name), 'bedsheet'))
        ? 'kurti'
        : 'bedsheet';
    $defaultAmazonKind = $defaultFlipkartKind === 'bedsheet' ? 'bedsheet' : 'salwar_suit';
@endphp
<div class="max-w-7xl mx-auto space-y-6" x-data="{
    copied: false,
    selectedProductIds: [],
    productSearch: '',
    fileName: '',
    meeshoFileName: '',
    amazonFileName: '',
    flipkartKind: {{ \Illuminate\Support\Js::from($defaultFlipkartKind) }},
    flipkartCategoryId: '',
    flipkartSyncFilter: 'all',
    showFlipkartSync: false,
    meeshoKind: {{ \Illuminate\Support\Js::from($isMeeshoBedsheetDefault ? 'bedsheet' : 'kurti') }},
    meeshoCategoryId: '',
    meeshoReturnDiscount: {{ $isMeeshoBedsheetDefault ? 16 : 36 }},
    amazonKind: {{ \Illuminate\Support\Js::from($defaultAmazonKind) }},
    amazonCategoryId: '',
    amazonBrandMode: 'generic',
    amazonShippingTemplate: 'Migrated Template',
    amazonAiProvider: 'openai',
    amazonAiQuality: 'medium',
    amazonAiMode: 'model_studio',
    amazonAiCustomPrompt: '',
    amazonAiForce: false,
    amazonAiRunning: false,
    amazonAiProgressText: '',
    amazonAiSummary: '',
    amazonAiError: '',
    isSubmitting: false,
    downloadDone: false,
    products: {{ \Illuminate\Support\Js::from($products->map(function ($p) {
        $catText = strtolower(($p->category?->slug ?? '') . ' ' . ($p->category?->name ?? '') . ' ' . $p->name);
        $isBedsheet = str_contains($catText, 'bedsheet');
        $fkSync = $p->marketplaceSyncs->firstWhere('platform', 'FLIPKART');
        return [
            'id' => (string)$p->id,
            'name' => $p->name,
            'category_id' => $p->category_id ? (string)$p->category_id : '',
            'category_name' => $p->category?->name ?? 'Uncategorized',
            'is_bedsheet' => $isBedsheet,
            'flipkart_uploaded' => $fkSync !== null,
            'flipkart_fsn' => $fkSync?->external_id ?? '',
            'flipkart_skus_count' => (int) ($fkSync?->matched_skus_count ?? 0),
            'amazon_images_count' => $p->amazonImages->count(),
            'amazon_ready' => $p->amazonImages->isNotEmpty(),
            'image' => $p->primary_image_url ?: '/assets/images/placeholder.png',
            'variants_count' => $p->variants->count(),
            'sizes' => $p->variants->map(fn($v) => $v->size_option ?: $v->display_option_label)->filter()->values()->all(),
            'price' => $p->variants->first()?->price_rupees ? '₹' . number_format($p->variants->first()->price_rupees) : '₹1,499',
            'sku' => $p->variants->first()?->sku ?? ('DSICF-' . $p->id),
        ];
    })) }},
    init() {
        const list = {{ $isFlipkartSelected ? 'this.filteredFlipkartProducts' : ($isAmazonSelected ? 'this.filteredAmazonProducts' : 'this.filteredMeeshoProducts') }};
        const fallback = list.length > 0 ? list : this.products;
        if (fallback.length > 0) {
            this.selectedProductIds = [String(fallback[0].id)];
        }
    },
    isSelected(id) {
        return this.selectedProductIds.map(String).includes(String(id));
    },
    toggleProduct(id) {
        const sId = String(id);
        if (this.isSelected(sId)) {
            this.selectedProductIds = this.selectedProductIds.filter(x => String(x) !== sId);
        } else {
            this.selectedProductIds.push(sId);
        }
    },
    setFlipkartKind(kind) {
        this.flipkartKind = kind;
        this.flipkartCategoryId = '';
        const wantBedsheet = kind === 'bedsheet';
        const allowed = new Set(this.products.filter(p => Boolean(p.is_bedsheet) === wantBedsheet).map(p => String(p.id)));
        this.selectedProductIds = this.selectedProductIds.filter(id => allowed.has(String(id)));
    },
    setMeeshoKind(kind) {
        this.meeshoKind = kind;
        this.meeshoReturnDiscount = kind === 'bedsheet' ? 16 : 36;
        this.meeshoCategoryId = '';
        const wantBedsheet = kind === 'bedsheet';
        const allowed = new Set(this.products.filter(p => Boolean(p.is_bedsheet) === wantBedsheet).map(p => String(p.id)));
        this.selectedProductIds = this.selectedProductIds.filter(id => allowed.has(String(id)));
    },
    setAmazonKind(kind) {
        this.amazonKind = kind;
        this.amazonCategoryId = '';
        const wantBedsheet = kind === 'bedsheet';
        const allowed = new Set(this.products.filter(p => Boolean(p.is_bedsheet) === wantBedsheet).map(p => String(p.id)));
        this.selectedProductIds = this.selectedProductIds.filter(id => allowed.has(String(id)));
    },
    selectByType(kind) {
        const wantBedsheet = kind === 'bedsheet';
        this.meeshoKind = wantBedsheet ? 'bedsheet' : 'kurti';
        this.meeshoReturnDiscount = wantBedsheet ? 16 : 36;
        this.meeshoCategoryId = '';
        this.selectedProductIds = this.products
            .filter(p => Boolean(p.is_bedsheet) === wantBedsheet)
            .map(p => String(p.id));
    },
    selectAll() {
        this.selectedProductIds = this.products.map(p => String(p.id));
    },
    deselectAll() {
        this.selectedProductIds = [];
    },
    selectAllFiltered(scope = 'all') {
        const list = scope === 'flipkart'
            ? this.filteredFlipkartProducts
            : (scope === 'meesho' ? this.filteredMeeshoProducts : (scope === 'amazon' ? this.filteredAmazonProducts : this.filteredProducts));
        const ids = list.map(p => String(p.id));
        this.selectedProductIds = Array.from(new Set([...this.selectedProductIds.map(String), ...ids]));
    },
    deselectAllFiltered(scope = 'all') {
        const list = scope === 'flipkart'
            ? this.filteredFlipkartProducts
            : (scope === 'meesho' ? this.filteredMeeshoProducts : (scope === 'amazon' ? this.filteredAmazonProducts : this.filteredProducts));
        const filterIds = new Set(list.map(p => String(p.id)));
        this.selectedProductIds = this.selectedProductIds.filter(id => !filterIds.has(String(id)));
    },
    get isAllFilteredSelected() {
        return this.filteredProducts.length > 0 && this.filteredProducts.every(p => this.isSelected(p.id));
    },
    subcategoriesForKind(kind) {
        const wantBedsheet = kind === 'bedsheet';
        const map = new Map();
        this.products.forEach(p => {
            if (Boolean(p.is_bedsheet) === wantBedsheet && p.category_id) {
                map.set(String(p.category_id), p.category_name || 'Category');
            }
        });
        return Array.from(map.entries()).map(([id, name]) => ({ id, name })).sort((a, b) => a.name.localeCompare(b.name));
    },
    get flipkartSubcategories() {
        return this.subcategoriesForKind(this.flipkartKind);
    },
    get meeshoSubcategories() {
        return this.subcategoriesForKind(this.meeshoKind);
    },
    get amazonSubcategories() {
        return this.subcategoriesForKind(this.amazonKind);
    },
    matchesSearch(p) {
        if (!this.productSearch.trim()) return true;
        const q = this.productSearch.toLowerCase();
        return p.name.toLowerCase().includes(q) ||
            String(p.id).includes(q) ||
            (p.sku && p.sku.toLowerCase().includes(q)) ||
            (p.category_name && p.category_name.toLowerCase().includes(q));
    },
    get filteredProducts() {
        return this.products.filter(p => this.matchesSearch(p));
    },
    get filteredFlipkartProducts() {
        const wantBedsheet = this.flipkartKind === 'bedsheet';
        return this.products.filter(p => {
            if (Boolean(p.is_bedsheet) !== wantBedsheet) return false;
            if (this.flipkartCategoryId && String(p.category_id) !== String(this.flipkartCategoryId)) return false;
            if (this.flipkartSyncFilter === 'uploaded' && !p.flipkart_uploaded) return false;
            if (this.flipkartSyncFilter === 'not_uploaded' && p.flipkart_uploaded) return false;
            return this.matchesSearch(p);
        });
    },
    get flipkartUploadedCount() {
        const wantBedsheet = this.flipkartKind === 'bedsheet';
        return this.products.filter(p => Boolean(p.is_bedsheet) === wantBedsheet && p.flipkart_uploaded).length;
    },
    get flipkartNotUploadedCount() {
        const wantBedsheet = this.flipkartKind === 'bedsheet';
        return this.products.filter(p => Boolean(p.is_bedsheet) === wantBedsheet && !p.flipkart_uploaded).length;
    },
    get filteredMeeshoProducts() {
        const wantBedsheet = this.meeshoKind === 'bedsheet';
        return this.products.filter(p => {
            if (Boolean(p.is_bedsheet) !== wantBedsheet) return false;
            if (this.meeshoCategoryId && String(p.category_id) !== String(this.meeshoCategoryId)) return false;
            return this.matchesSearch(p);
        });
    },
    get filteredAmazonProducts() {
        const wantBedsheet = this.amazonKind === 'bedsheet';
        return this.products.filter(p => {
            if (Boolean(p.is_bedsheet) !== wantBedsheet) return false;
            if (this.amazonCategoryId && String(p.category_id) !== String(this.amazonCategoryId)) return false;
            return this.matchesSearch(p);
        });
    },
    get selectedProductsList() {
        return this.products.filter(p => this.isSelected(p.id));
    },
    get totalSelectedVariants() {
        return this.selectedProductsList.reduce((sum, p) => sum + (p.variants_count || 0), 0);
    },
    get currentProduct() {
        return this.selectedProductsList[0] || this.products[0] || null;
    },
    onFileChange(e) {
        const f = e.target.files[0];
        this.fileName = f ? f.name : '';
        this.downloadDone = false;
    },
    onMeeshoFileChange(e) {
        const f = e.target.files[0];
        this.meeshoFileName = f ? f.name : '';
        this.downloadDone = false;
    },
    onAmazonFileChange(e) {
        const f = e.target.files[0];
        this.amazonFileName = f ? f.name : '';
        this.downloadDone = false;
    },
    scrollToTemplate() {
        const el = document.getElementById('flipkart-template-card')
            || document.getElementById('meesho-template-card')
            || document.getElementById('amazon-template-card');
        if (el) {
            el.scrollIntoView({ behavior: 'smooth' });
        }
    },
    async generateSelectedAmazonWhiteBg() {
        if (this.amazonAiRunning || this.selectedProductIds.length === 0) return;
        this.amazonAiRunning = true;
        this.amazonAiSummary = '';
        this.amazonAiError = '';
        const ids = [...this.selectedProductIds];
        let totalGenerated = 0;
        let totalSkipped = 0;
        const errList = [];
        const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || @js(csrf_token());

        for (let i = 0; i < ids.length; i++) {
            const pid = String(ids[i]);
            const prod = this.products.find(p => String(p.id) === pid);
            this.amazonAiProgressText = `Processing ${i + 1} / ${ids.length}: ${prod ? prod.name.slice(0, 32) : ('#' + pid)}...`;
            try {
                const res = await fetch(`{{ url('/admin/marketplace/amazon-white-bg') }}/${pid}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        provider: this.amazonAiProvider,
                        quality: this.amazonAiQuality,
                        mode: this.amazonAiMode,
                        custom_prompt: this.amazonAiCustomPrompt,
                        force: Boolean(this.amazonAiForce),
                    }),
                });
                const data = await res.json();
                totalGenerated += Number(data.generated_count || 0);
                totalSkipped += Number(data.skipped || 0);
                if (prod && typeof data.amazon_images_count !== 'undefined') {
                    prod.amazon_images_count = Number(data.amazon_images_count);
                    prod.amazon_ready = prod.amazon_images_count > 0;
                }
                if (Array.isArray(data.errors) && data.errors.length > 0) {
                    errList.push(...data.errors);
                }
            } catch (e) {
                errList.push(`#${pid}: ${e.message}`);
            }
        }

        this.amazonAiRunning = false;
        this.amazonAiProgressText = '';
        this.amazonAiSummary = `Done: ${totalGenerated} White-BG image(s) generated` + (totalSkipped > 0 ? `, ${totalSkipped} color(s) already ready` : '') + '.';
        if (errList.length > 0) {
            this.amazonAiError = errList.slice(0, 3).join(' | ');
        }
    },
    async copyTable() {
        try {
            const url = '{{ route('admin.marketplace.copy') }}?template={{ $selectedTemplate?->id }}&category_id={{ $filters['category_id'] ?? '' }}&q={{ urlencode($filters['search'] ?? '') }}';
            const res = await fetch(url);
            const text = await res.text();
            await navigator.clipboard.writeText(text);
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 3000);
        } catch (e) {
            alert('Failed to copy to clipboard: ' + e.message);
        }
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <div class="flex items-center gap-2 text-sm text-slate-500 mb-1">
                <span>Multi-Channel Catalog</span>
                <span>&rsaquo;</span>
                <span class="text-slate-800 font-medium">Marketplace Feeds</span>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Marketplace Listings & Export</h1>
            <p class="text-xs text-slate-500 mt-1">
                View and export your catalogue directly in Meesho, Flipkart, Amazon, Myntra, and Ajio listing formats.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Copy TSV Button -->
            <button type="button" @click="copyTable()"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-all">
                <template x-if="!copied">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                        <span>Copy for Excel / Sheets</span>
                    </span>
                </template>
                <template x-if="copied">
                    <span class="inline-flex items-center gap-1.5 text-emerald-600 font-bold">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>Copied to Clipboard!</span>
                    </span>
                </template>
            </button>

            @if($selectedTemplate?->platform === 'FLIPKART')
                <!-- Flipkart Official Excel Template (.xls) Download -->
                <a href="{{ route('admin.marketplace.flipkart-template', ['q' => $filters['search'] ?? null, 'category_id' => $filters['category_id'] ?? null]) }}"
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Download Flipkart Excel (.xls)</span>
                </a>
            @elseif($selectedTemplate?->platform === 'MEESHO')
                <a href="{{ route('admin.marketplace.meesho-template', ['type' => 'kurti']) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-pink-600 hover:bg-pink-700 text-white text-xs font-semibold shadow-xs transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Blank Kurti Template (.xlsx)</span>
                </a>
                <a href="{{ route('admin.marketplace.meesho-template', ['type' => 'bedsheet']) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-fuchsia-700 hover:bg-fuchsia-800 text-white text-xs font-semibold shadow-xs transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Blank Bedsheet Template (.xlsx)</span>
                </a>
            @elseif($selectedTemplate?->platform === 'AMAZON')
                <a href="{{ route('admin.marketplace.amazon-template', ['type' => 'salwar_suit']) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold shadow-xs transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Blank Salwar Suit Template (.xlsm)</span>
                </a>
                <a href="{{ route('admin.marketplace.amazon-template', ['type' => 'bedsheet']) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold shadow-xs transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Blank Bedsheet Template (.xlsm)</span>
                </a>
            @endif

            <!-- Export CSV Button -->
            <a href="{{ route('admin.marketplace.export', ['template' => $selectedTemplate?->id, 'category_id' => $filters['category_id'] ?? null, 'q' => $filters['search'] ?? null]) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold shadow-xs transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Download {{ $selectedTemplate?->platform }} CSV</span>
            </a>
        </div>
    </div>

    <!-- Platform Selection Tabs -->
    <div class="flex items-center gap-2 border-b border-slate-200 overflow-x-auto text-xs font-semibold">
        @foreach($templates as $tpl)
            @php
                $isActive = $selectedTemplate && $selectedTemplate->id === $tpl->id;
                $badgeColors = [
                    'MEESHO' => 'bg-pink-100 text-pink-800',
                    'FLIPKART' => 'bg-blue-100 text-blue-800',
                    'AMAZON' => 'bg-amber-100 text-amber-900',
                    'MYNTRA' => 'bg-rose-100 text-rose-800',
                    'AJIO' => 'bg-teal-100 text-teal-800',
                ];
            @endphp
            <a href="{{ route('admin.marketplace.listings', ['template' => $tpl->id, 'category_id' => $filters['category_id'] ?? null, 'q' => $filters['search'] ?? null]) }}"
               class="px-4 py-3 border-b-2 transition-all flex items-center gap-2 rounded-t-md whitespace-nowrap {{ $isActive ? 'border-amber-600 text-amber-800 bg-amber-50/60 font-bold' : 'border-transparent text-slate-600 hover:text-slate-900' }}">
                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $badgeColors[$tpl->platform] ?? 'bg-slate-100 text-slate-700' }}">
                    {{ $tpl->platform }}
                </span>
                <span>{{ $tpl->name }}</span>
            </a>
        @endforeach
    </div>

    @if($selectedTemplate?->platform === 'FLIPKART')
        <div id="flipkart-template-card" class="rounded-2xl border-2 border-blue-200 bg-gradient-to-br from-blue-50/60 via-white to-sky-50/40 p-5 shadow-xs space-y-5">

            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-blue-100 pb-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center font-black text-lg shadow-sm shrink-0">
                        FK
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <span>Flipkart Bulk Catalog Auto-Populate</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                100% QC Ready
                            </span>
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Upload a fresh blank template from Flipkart Seller Hub and select single or multiple catalog products. We inject compliant attributes, direct JPEG URLs, and size variants grouped by product while preserving Flipkart's unique Request ID.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-100/80 text-emerald-800 text-[11px] font-bold">
                        <span x-text="flipkartUploadedCount"></span> On Flipkart
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-100/80 text-amber-800 text-[11px] font-bold">
                        <span x-text="flipkartNotUploadedCount"></span> Pending Upload
                    </span>
                    <button type="button" @click="showFlipkartSync = !showFlipkartSync"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-blue-300 hover:bg-blue-50 text-blue-800 text-[11px] font-bold shadow-2xs transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Sync Flipkart Active Listings</span>
                    </button>
                </div>
            </div>

            <!-- Collapsible Flipkart Active Listings Cross-Validation Upload -->
            <div x-show="showFlipkartSync" x-cloak class="rounded-xl border border-indigo-200 bg-white p-4 shadow-xs space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-bold text-slate-900">Cross-Validate with Flipkart Active Inventory Export (.xls / .xlsx)</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Upload your downloaded Flipkart Listings file (<code>S_listing--ui--group_*.xls</code>). We match Seller SKU vs our database, mark uploaded products, and optionally save missing Flipkart items as Draft listings.
                        </p>
                    </div>
                    <button type="button" @click="showFlipkartSync = false" class="text-slate-400 hover:text-slate-700 font-bold text-sm">&times;</button>
                </div>
                <form method="POST" action="{{ route('admin.marketplace.flipkart-sync') }}" enctype="multipart/form-data" class="flex flex-col sm:flex-row sm:items-center gap-3">
                    @csrf
                    <input type="file" name="listings_file" accept=".xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required
                           class="flex-1 text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 border border-slate-300 rounded-lg p-1 bg-slate-50">
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer shrink-0">
                        <input type="checkbox" name="create_drafts" value="1" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Create Drafts for Missing SKUs</span>
                    </label>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shrink-0 shadow-2xs">
                        Validate &amp; Sync Now
                    </button>
                </form>
            </div>

            @if(session('flipkart_sync_report'))
                @php $fkRep = session('flipkart_sync_report'); @endphp
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/90 p-3.5 text-xs text-emerald-950 space-y-2">
                    <div class="font-bold">
                        Flipkart Inventory Cross-Validation Summary:
                        {{ count($fkRep['matched_products'] ?? []) }} products marked on Flipkart &bull;
                        {{ count($fkRep['typo_matches'] ?? []) }} Flipkart SKU typo matches &bull;
                        {{ count($fkRep['unmatched_groups'] ?? []) }} missing product group(s)
                    </div>
                    @if(!empty($fkRep['typo_matches']))
                        <div class="text-[11px] text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-2">
                            <strong>Matched via Existing Product (Flipkart SKU Typo):</strong>
                            {{ collect($fkRep['typo_matches'])->map(fn($t) => $t['flipkart_sku'] . ' → #' . $t['matched_product_id'])->implode(', ') }}
                        </div>
                    @endif
                </div>
            @endif

            @if(isset($flipkartDraftProducts) && $flipkartDraftProducts->isNotEmpty())
                <div x-data="{ showDrafts: true }" class="rounded-xl border border-amber-300 bg-amber-50/80 p-3.5 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-xs text-amber-950">
                            <span class="font-bold">{{ $flipkartDraftProducts->count() }} Flipkart-Live Product(s) Missing on Storefront (Saved as Draft)</span>
                            <span class="text-amber-800 ml-1">&mdash; Upload images, verify descriptions, and click Publish in each product editor.</span>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a href="{{ route('admin.products.index', ['status' => 'DRAFT']) }}"
                               class="px-2.5 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-bold">
                                Open Drafts in Products &rarr;
                            </a>
                            <button type="button" @click="showDrafts = !showDrafts" class="px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 text-[11px] font-bold hover:bg-amber-100">
                                <span x-text="showDrafts ? 'Collapse List' : 'View Missing Products (' + {{ $flipkartDraftProducts->count() }} + ')'"></span>
                            </button>
                        </div>
                    </div>
                    <div x-show="showDrafts" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-2 border-t border-amber-200/70 max-h-72 overflow-y-auto">
                        @foreach($flipkartDraftProducts as $dp)
                            @php $dpSync = $dp->marketplaceSyncs->firstWhere('platform', 'FLIPKART'); @endphp
                            <div class="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-white border border-amber-200 text-[11px]">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 truncate">#{{ $dp->id }} {{ $dp->name }}</div>
                                    <div class="text-[10px] text-slate-600 mt-0.5 flex flex-wrap items-center gap-x-2">
                                        <span>{{ $dp->category?->name ?? 'Women Fashion' }}</span>
                                        <span>&bull;</span>
                                        <span class="font-bold text-emerald-700">₹{{ number_format(($dp->default_price_paise ?? 0) / 100) }}</span>
                                        <span class="text-slate-400 line-through">₹{{ number_format(($dp->default_mrp_paise ?? 0) / 100) }}</span>
                                        <span>&bull;</span>
                                        <span>{{ $dp->variants->count() }} var (Stock: {{ $dp->default_stock ?? 0 }})</span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 font-mono truncate mt-0.5">
                                        SKU: {{ $dp->variants->pluck('sku')->implode(', ') }}
                                        @if($dpSync?->external_id) &bull; FSN: {{ $dpSync->external_id }} @endif
                                    </div>
                                </div>
                                <a href="{{ route('admin.products.edit', $dp->id) }}" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[10px] font-bold shrink-0">
                                    Add Images &rarr;
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Download Confirmation Alert -->
            <div x-show="downloadDone" x-cloak
                 class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-xs text-emerald-900 flex items-start justify-between gap-3 shadow-xs">
                <div class="flex items-start gap-2.5">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                    <div>
                        <div class="font-bold text-emerald-950">Template Populated & Downloaded!</div>
                        <p class="text-emerald-800 mt-0.5 leading-relaxed">
                            Check your browser's Downloads folder for your populated file. If your browser saved it as <strong><code>(1).xls</code></strong>, make sure to rename it to remove the <strong><code> (1)</code></strong> before uploading to Flipkart!
                        </p>
                    </div>
                </div>
                <button type="button" @click="downloadDone = false" class="text-emerald-600 hover:text-emerald-900 font-bold text-base">&times;</button>
            </div>

            <!-- Form -->
            <form method="POST" action="{{ route('admin.marketplace.flipkart-populate') }}" enctype="multipart/form-data"
                  @submit="isSubmitting = true; setTimeout(() => { isSubmitting = false; downloadDone = true; }, 4000)">
                @csrf
                <template x-for="pid in selectedProductIds" :key="pid">
                    <input type="hidden" name="product_ids[]" :value="pid">
                </template>
                <input type="hidden" name="product_id" :value="selectedProductIds[0] || ''">
                <input type="hidden" name="template_kind" :value="flipkartKind">

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    
                    <!-- Left: Inputs (7 cols) -->
                    <div class="lg:col-span-7 space-y-4">
                        <!-- Step 1: Select Flipkart Category -->
                        <div>
                            <label class="block text-xs font-bold text-slate-800 mb-1.5">
                                Step 1: Select Flipkart Category <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <button type="button"
                                        @click="setFlipkartKind('kurti')"
                                        :class="flipkartKind === 'kurti' ? 'border-blue-600 bg-blue-50 text-blue-900 ring-2 ring-blue-200' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-300'"
                                        class="text-left p-3 rounded-xl border transition-all">
                                    <div class="text-xs font-bold">Women Clothing &amp; Kurtis</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">Salwar, Kurta &amp; Dupatta Sets &bull; HSN 6204</div>
                                </button>
                                <button type="button"
                                        @click="setFlipkartKind('bedsheet')"
                                        :class="flipkartKind === 'bedsheet' ? 'border-blue-600 bg-blue-50 text-blue-900 ring-2 ring-blue-200' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-300'"
                                        class="text-left p-3 rounded-xl border transition-all">
                                    <div class="text-xs font-bold">Bedsheets</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">Home Linen &amp; Cotton Bedsheets &bull; HSN 630221</div>
                                </button>
                            </div>
                        </div>

                        <!-- Step 2: Select Products (Multi-Select with Search & Checkboxes) -->
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-slate-800">
                                    Step 2: Select Active Product(s) <span class="text-rose-500">*</span>
                                    <span class="ml-1 text-[11px] font-semibold text-blue-700 bg-blue-100/70 px-2 py-0.5 rounded-full"
                                          x-text="selectedProductIds.length + ' selected &bull; ' + filteredFlipkartProducts.length + ' shown'"></span>
                                </label>
                                <div class="flex items-center gap-2 text-xs">
                                    <button type="button" @click="selectAllFiltered('flipkart')" class="text-blue-600 hover:text-blue-800 font-semibold hover:underline text-[11px]">
                                        Select All
                                    </button>
                                    <span class="text-slate-300">&bull;</span>
                                    <button type="button" @click="deselectAllFiltered('flipkart')" class="text-slate-500 hover:text-slate-800 font-semibold hover:underline text-[11px]">
                                        Clear
                                    </button>
                                </div>
                            </div>

                            <!-- Search + Subcategory + Flipkart Upload Status filter inside Step 2 -->
                            <div class="flex flex-col sm:flex-row gap-2">
                                <div class="relative flex-1">
                                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                    <input type="text" x-model="productSearch" placeholder="Filter by product name, SKU or #ID..."
                                           class="w-full pl-9 pr-8 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-2xs">
                                    <button type="button" x-show="productSearch" @click="productSearch = ''" class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-600 text-xs font-bold">&times;</button>
                                </div>
                                <select x-show="flipkartSubcategories.length > 0" x-model="flipkartCategoryId"
                                        class="sm:w-44 px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-2xs">
                                    <option value="">All Subcategories</option>
                                    <template x-for="cat in flipkartSubcategories" :key="cat.id">
                                        <option :value="cat.id" x-text="cat.name"></option>
                                    </template>
                                </select>
                                <select x-model="flipkartSyncFilter"
                                        class="sm:w-44 px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-2xs">
                                    <option value="all">All Flipkart Status</option>
                                    <option value="not_uploaded">Not on Flipkart Yet</option>
                                    <option value="uploaded">Already on Flipkart</option>
                                </select>
                            </div>

                            <!-- Scrollable Product Checklist -->
                            <div class="max-h-56 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100 bg-white shadow-2xs">
                                <template x-for="prod in filteredFlipkartProducts" :key="prod.id">
                                    <label class="flex items-center gap-3 p-2.5 hover:bg-blue-50/50 cursor-pointer transition-colors"
                                           :class="isSelected(prod.id) ? 'bg-blue-50/70 border-l-4 border-l-blue-600 pl-2' : ''">
                                        <input type="checkbox"
                                               :value="prod.id"
                                               :checked="isSelected(prod.id)"
                                               @change="toggleProduct(prod.id)"
                                               class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 w-4 h-4 cursor-pointer">
                                        <img :src="prod.image" :alt="prod.name"
                                             class="w-9 h-9 object-cover rounded-md border border-slate-200 shrink-0 bg-slate-50">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-[10px] font-mono font-bold text-slate-400" x-text="'#' + prod.id"></span>
                                                <span class="text-xs font-bold text-slate-800 truncate" x-text="prod.name"></span>
                                            </div>
                                            <div class="flex items-center gap-2 text-[10px] text-slate-500 mt-0.5">
                                                <span class="font-mono" x-text="prod.sku"></span>
                                                <span>&bull;</span>
                                                <span class="font-bold text-emerald-700" x-text="prod.price"></span>
                                                <span class="text-slate-300">&bull;</span>
                                                <span class="truncate text-slate-500" x-text="prod.category_name"></span>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <span x-show="prod.flipkart_uploaded"
                                                  :title="prod.flipkart_fsn ? 'Flipkart FSN: ' + prod.flipkart_fsn : 'Already uploaded on Flipkart'"
                                                  class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
                                                  x-text="'✓ On Flipkart (' + prod.flipkart_skus_count + ')'"></span>
                                            <span x-show="!prod.flipkart_uploaded"
                                                  class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                                Not on FK
                                            </span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800"
                                                  x-text="prod.variants_count + ' var'"></span>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredFlipkartProducts.length === 0" class="p-6 text-center text-xs text-slate-400">
                                    No active <span x-text="flipkartKind === 'bedsheet' ? 'Bedsheets' : 'Women Clothing / Kurtis'"></span> products found<span x-show="productSearch"> matching "<span x-text="productSearch"></span>"</span>.
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Upload Blank Flipkart Template -->
                        <div>
                            <label class="block text-xs font-bold text-slate-800 mb-1.5">
                                Step 3: Attach Fresh Blank Flipkart Template (.xls) <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative border-2 border-dashed border-blue-300 hover:border-blue-500 rounded-xl bg-white p-4 text-center transition-all cursor-pointer group">
                                <input type="file" name="template_file" accept=".xls,application/vnd.ms-excel" required
                                       @change="onFileChange($event)"
                                       class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                                <div class="flex flex-col items-center justify-center gap-1.5 pointer-events-none">
                                    <svg class="w-7 h-7 text-blue-500 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                                    <div class="text-xs font-semibold text-slate-700">
                                        <span x-show="!fileName" class="text-blue-600 font-bold">Choose blank .xls template</span>
                                        <span x-show="!fileName"> or drag & drop here</span>
                                        <span x-show="fileName" class="text-emerald-700 font-bold" x-text="'Selected: ' + fileName"></span>
                                    </div>
                                    <p class="text-[10px] text-slate-400">
                                        Must be the unmodified .xls file downloaded from Flipkart Seller Hub (REQ...)
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Warning Callout for Filename -->
                        <div class="p-3 bg-amber-50/90 border border-amber-200 rounded-xl text-[11px] text-amber-900 flex items-start gap-2">
                            <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                            <div class="leading-relaxed">
                                <strong>Flipkart Exact Name Requirement:</strong> Flipkart strictly verifies the Request ID from the filename. If your browser downloads the file as <span class="font-mono font-bold bg-amber-100 text-amber-950 px-1 py-0.5 rounded">... (1).xls</span>, rename it to remove the <code class="font-bold">" (1)"</code> before uploading, otherwise Flipkart rejects it with <em>"Incorrect template"</em>.
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="pt-1">
                            <button type="submit" :disabled="isSubmitting || selectedProductIds.length === 0"
                                    class="w-full inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-md hover:shadow-lg transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                                <template x-if="!isSubmitting">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span x-show="selectedProductIds.length > 0">
                                            Auto-Fill & Download Flipkart Excel (<span x-text="selectedProductIds.length"></span> Products &bull; <span x-text="totalSelectedVariants"></span> Variants)
                                        </span>
                                        <span x-show="selectedProductIds.length === 0">
                                            Select Products Above to Download (.xls)
                                        </span>
                                    </span>
                                </template>
                                <template x-if="isSubmitting">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        <span>Populating Flipkart Template...</span>
                                    </span>
                                </template>
                            </button>
                        </div>
                    </div>

                    <!-- Right: Product Preview Card (5 cols) -->
                    <div class="lg:col-span-5 bg-white rounded-xl border border-blue-100 p-4 shadow-2xs space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                Selection Preview
                            </div>
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700"
                                  x-text="selectedProductIds.length + ' Product(s) &bull; ' + totalSelectedVariants + ' Variants'"></span>
                        </div>

                        <!-- Empty State -->
                        <div x-show="selectedProductIds.length === 0" class="py-10 text-center space-y-2">
                            <svg class="w-10 h-10 text-slate-300 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                            <div class="text-xs font-bold text-slate-600">No Products Selected</div>
                            <p class="text-[11px] text-slate-400 max-w-xs mx-auto">Please check at least one product from Step 1 or from the listing table below.</p>
                        </div>

                        <!-- Single Product Preview (selectedProductIds.length === 1) -->
                        <div x-show="selectedProductIds.length === 1 && currentProduct" class="space-y-3">
                            <div class="flex items-center gap-3">
                                <img :src="currentProduct?.image" :alt="currentProduct?.name"
                                     class="w-14 h-14 object-cover rounded-lg border border-slate-200 shrink-0 shadow-2xs">
                                <div class="min-w-0 flex-1">
                                    <h4 class="text-xs font-bold text-slate-900 truncate" x-text="currentProduct?.name"></h4>
                                    <div class="flex items-center gap-2 mt-1">
                                        <span class="text-xs font-extrabold text-blue-700" x-text="currentProduct?.price"></span>
                                        <span class="text-[10px] text-slate-400 font-mono truncate" x-text="currentProduct?.sku"></span>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <div class="text-[10px] font-semibold text-slate-600 mb-1">
                                    Variants to inject (<span x-text="currentProduct?.variants_count"></span> sizes):
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="sz in currentProduct?.sizes || []" :key="sz">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-blue-50 text-blue-800 border border-blue-200 text-[10px] font-bold" x-text="sz"></span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Multiple Products Preview (selectedProductIds.length > 1) -->
                        <div x-show="selectedProductIds.length > 1" class="space-y-2.5">
                            <div class="text-[10px] font-semibold text-slate-600">
                                Products in this Bulk Batch:
                            </div>
                            <div class="max-h-44 overflow-y-auto space-y-1.5 pr-1">
                                <template x-for="prod in selectedProductsList" :key="prod.id">
                                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 border border-slate-200/70 text-xs">
                                        <div class="flex items-center gap-2 min-w-0 flex-1">
                                            <img :src="prod.image" class="w-7 h-7 object-cover rounded shrink-0 border border-slate-200">
                                            <span class="truncate font-semibold text-slate-800" x-text="'#' + prod.id + ' ' + prod.name"></span>
                                        </div>
                                        <div class="flex items-center gap-2 ml-2 shrink-0">
                                            <span class="text-[10px] font-bold text-blue-700" x-text="prod.variants_count + ' var'"></span>
                                            <button type="button" @click="toggleProduct(prod.id)" class="text-slate-400 hover:text-rose-600 text-xs font-bold leading-none">&times;</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                            <div class="p-2 rounded-lg bg-blue-50/70 border border-blue-200/80 text-[11px] text-blue-900 leading-snug">
                                <strong>Bulk Grouping Guarantee:</strong> Each product gets its own Flipkart Group ID (e.g. <code>GRP_DS_50</code>, <code>GRP_DS_54</code>) so variants remain grouped by size without SKU conflicts.
                            </div>
                        </div>

                        <!-- QC Guaranteed Values Box -->
                        <div x-show="selectedProductIds.length > 0" class="rounded-lg bg-slate-50 p-2.5 text-[10px] text-slate-600 space-y-1 border border-slate-200/60">
                            <div class="font-bold text-slate-700">QC Guaranteed Values:</div>
                            <div class="grid grid-cols-2 gap-x-2 gap-y-0.5">
                                <div>• Fabric: <span class="font-bold text-slate-800">Pure Cotton</span></div>
                                <div>• SLA: <span class="font-bold text-slate-800">2 Days (In-stock)</span></div>
                                <div>• Fulfillment: <span class="font-bold text-slate-800">Seller</span></div>
                                <div>• Shipping: <span class="font-bold text-slate-800">Flipkart</span></div>
                                <div>• Dimensions: <span class="font-bold text-slate-800" x-text="flipkartKind === 'bedsheet' ? '32x26x6 cm' : '30x25x4 cm'"></span></div>
                                <div>• Weight / HSN: <span class="font-bold text-slate-800" x-text="flipkartKind === 'bedsheet' ? '0.85 kg • 630221' : '0.25 kg • 6204'"></span></div>
                            </div>
                        </div>
                    </div>

                </div>
            </form>

            <!-- 3-Step Workflow Guidance -->
            <div class="border-t border-blue-100 pt-3 grid grid-cols-1 md:grid-cols-3 gap-3 text-xs text-slate-600">
                <div class="flex items-start gap-2">
                    <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-800 font-bold flex items-center justify-center text-[10px] shrink-0 mt-0.5">1</span>
                    <div>
                        <strong class="text-slate-800">Download Template:</strong>
                        <p class="text-[11px] text-slate-500 mt-0.5">On Flipkart Seller Hub, go to <em>Listings &rsaquo; Add New Listings in Bulk &rsaquo; Request Template</em> (Category: <span class="font-semibold text-slate-700" x-text="flipkartKind === 'bedsheet' ? 'Bedsheets' : 'Salwar, Kurta & Dupatta'"></span>).</p>
                    </div>
                </div>
                <div class="flex items-start gap-2">
                    <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-800 font-bold flex items-center justify-center text-[10px] shrink-0 mt-0.5">2</span>
                    <div>
                        <strong class="text-slate-800">Auto-Populate:</strong>
                        <p class="text-[11px] text-slate-500 mt-0.5">Select the product and attach your downloaded file above. Click <em>Auto-Fill & Download</em>.</p>
                    </div>
                </div>
                <div class="flex items-start gap-2">
                    <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-800 font-bold flex items-center justify-center text-[10px] shrink-0 mt-0.5">3</span>
                    <div>
                        <strong class="text-slate-800">Upload to Flipkart:</strong>
                        <p class="text-[11px] text-slate-500 mt-0.5">Upload the generated file straight back to Flipkart. The filename and Request ID match 100%, passing QC without errors.</p>
                    </div>
                </div>
            </div>

        </div>
    @elseif($selectedTemplate?->platform === 'MEESHO')
        <div id="meesho-template-card" class="rounded-2xl border-2 border-pink-200 bg-gradient-to-br from-pink-50/60 via-white to-fuchsia-50/40 p-5 shadow-xs space-y-5">

            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-pink-100 pb-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-pink-600 text-white flex items-center justify-center font-black text-base shadow-sm shrink-0">
                        MS
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 flex flex-wrap items-center gap-2">
                            <span>Meesho Bulk Catalog Auto-Populate</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                Official .xlsx (11217 &amp; 12776)
                            </span>
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Generate QC-compliant Meesho bulk upload Excel files (.xlsx) for <strong>Kurtis With Dupatta &amp; Bottomwear (11217)</strong> and <strong>Bedsheets (12776)</strong> using your saved AI &amp; catalog attributes, JPEG image URLs, and Validation Sheet values.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 text-[11px] font-semibold text-pink-800 bg-pink-100/70 px-3 py-1.5 rounded-lg shrink-0">
                    <span>Strict Meesho Validation Matched</span>
                </div>
            </div>

            <!-- Form -->
            <form method="POST" action="{{ route('admin.marketplace.meesho-populate') }}" enctype="multipart/form-data"
                  @submit="isSubmitting = true; setTimeout(() => { isSubmitting = false; downloadDone = true; }, 4500)">
                @csrf
                <input type="hidden" name="template_kind" :value="meeshoKind">
                <template x-for="pid in selectedProductIds" :key="pid">
                    <input type="hidden" name="product_ids[]" :value="pid">
                </template>
                <input type="hidden" name="product_id" :value="selectedProductIds[0] || ''">

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

                    <!-- Left: Inputs (7 cols) -->
                    <div class="lg:col-span-7 space-y-4">
                        <!-- Step 1: Select Meesho Category Template -->
                        <div>
                            <label class="block text-xs font-bold text-slate-800 mb-1.5">
                                Step 1: Select Meesho Template Category <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <button type="button"
                                        @click="setMeeshoKind('kurti')"
                                        :class="meeshoKind === 'kurti' ? 'border-pink-600 bg-pink-50 text-pink-900 ring-2 ring-pink-200' : 'border-slate-200 bg-white text-slate-700 hover:border-pink-300'"
                                        class="text-left p-3 rounded-xl border transition-all">
                                     <div class="text-xs font-bold">Kurti With Dupatta &amp; Bottomwear</div>
                                     <div class="text-[10px] text-slate-500 mt-0.5">Meesho Template ID: 11217 &bull; Size Chart + Bottom + Dupatta</div>
                                 </button>
                                 <button type="button"
                                         @click="setMeeshoKind('bedsheet')"
                                         :class="meeshoKind === 'bedsheet' ? 'border-pink-600 bg-pink-50 text-pink-900 ring-2 ring-pink-200' : 'border-slate-200 bg-white text-slate-700 hover:border-pink-300'"
                                         class="text-left p-3 rounded-xl border transition-all">
                                     <div class="text-xs font-bold">Bedsheets</div>
                                     <div class="text-[10px] text-slate-500 mt-0.5">Meesho Template ID: 12776 &bull; Thread Count + Dimensions + Pillows</div>
                                 </button>
                            </div>
                        </div>

                        <!-- Step 2: Select Products -->
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-slate-800">
                                    Step 2: Select Active Product(s) <span class="text-rose-500">*</span>
                                    <span class="ml-1 text-[11px] font-semibold text-pink-700 bg-pink-100/70 px-2 py-0.5 rounded-full"
                                          x-text="selectedProductIds.length + ' selected &bull; ' + filteredMeeshoProducts.length + ' in category'"></span>
                                </label>
                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                    <button type="button" @click="selectAllFiltered('meesho')" class="text-pink-700 hover:text-pink-900 font-semibold hover:underline text-[11px]">
                                        Select All
                                    </button>
                                    <span class="text-slate-300">&bull;</span>
                                    <button type="button" @click="deselectAllFiltered('meesho')" class="text-slate-500 hover:text-slate-800 font-semibold hover:underline text-[11px]">
                                        Clear
                                    </button>
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2">
                                <div class="relative flex-1">
                                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                    <input type="text" x-model="productSearch" placeholder="Filter by product name, SKU or #ID..."
                                           class="w-full pl-9 pr-8 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-pink-500 focus:border-pink-500 shadow-2xs">
                                    <button type="button" x-show="productSearch" @click="productSearch = ''" class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-600 text-xs font-bold">&times;</button>
                                </div>
                                <select x-show="meeshoSubcategories.length > 0" x-model="meeshoCategoryId"
                                        class="sm:w-52 px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:ring-2 focus:ring-pink-500 focus:border-pink-500 shadow-2xs">
                                    <option value="">All Subcategories</option>
                                    <template x-for="cat in meeshoSubcategories" :key="cat.id">
                                        <option :value="cat.id" x-text="cat.name"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="max-h-56 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100 bg-white shadow-2xs">
                                <template x-for="prod in filteredMeeshoProducts" :key="prod.id">
                                    <label class="flex items-center gap-3 p-2.5 hover:bg-pink-50/50 cursor-pointer transition-colors"
                                           :class="isSelected(prod.id) ? 'bg-pink-50/70 border-l-4 border-l-pink-600 pl-2' : ''">
                                        <input type="checkbox"
                                               :value="prod.id"
                                               :checked="isSelected(prod.id)"
                                               @change="toggleProduct(prod.id)"
                                               class="rounded border-slate-300 text-pink-600 focus:ring-pink-500 w-4 h-4 cursor-pointer">
                                        <img :src="prod.image" :alt="prod.name"
                                             class="w-9 h-9 object-cover rounded-md border border-slate-200 shrink-0 bg-slate-50">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-[10px] font-mono font-bold text-slate-400" x-text="'#' + prod.id"></span>
                                                <span class="text-xs font-bold text-slate-800 truncate" x-text="prod.name"></span>
                                            </div>
                                            <div class="flex items-center gap-2 text-[10px] text-slate-500 mt-0.5">
                                                <span class="font-mono" x-text="prod.sku"></span>
                                                <span>&bull;</span>
                                                <span class="font-bold text-emerald-700" x-text="prod.price"></span>
                                                <span class="text-slate-300">&bull;</span>
                                                <span class="truncate text-slate-500" x-text="prod.category_name"></span>
                                            </div>
                                        </div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-pink-100 text-pink-800 shrink-0"
                                              x-text="prod.variants_count + ' variants'"></span>
                                    </label>
                                </template>
                                <div x-show="filteredMeeshoProducts.length === 0" class="p-6 text-center text-xs text-slate-400">
                                    No active <span x-text="meeshoKind === 'bedsheet' ? 'Bedsheets' : 'Kurti With Dupatta & Bottomwear'"></span> products found<span x-show="productSearch"> matching "<span x-text="productSearch"></span>"</span>.
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Pricing & Optional Template Override -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Wrong/Defective Return Discount (₹)
                                </label>
                                <input type="number" name="return_discount" min="0" max="500" step="1"
                                       x-model="meeshoReturnDiscount"
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-pink-500 focus:border-pink-500">
                                <p class="text-[10px] text-slate-500 mt-1">Subtracted from Meesho Price for the 2nd return price column.</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Optional: Custom Blank Meesho .xlsx
                                </label>
                                <div class="relative border border-dashed border-pink-300 hover:border-pink-500 rounded-lg bg-white px-3 py-2 text-center cursor-pointer">
                                    <input type="file" name="template_file" accept=".xlsx"
                                           @change="onMeeshoFileChange($event)"
                                           class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                                    <div class="text-[11px] font-semibold text-slate-700 truncate pointer-events-none">
                                        <span x-show="!meeshoFileName" class="text-pink-700">Use built-in official .xlsx (or drop custom)</span>
                                        <span x-show="meeshoFileName" class="text-emerald-700 font-bold" x-text="meeshoFileName"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="pt-1">
                            <button type="submit" :disabled="isSubmitting || selectedProductIds.length === 0"
                                    class="w-full inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold shadow-md hover:shadow-lg transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                                <template x-if="!isSubmitting">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span x-show="selectedProductIds.length > 0">
                                            Auto-Fill &amp; Download Meesho Excel (.xlsx) (<span x-text="selectedProductIds.length"></span> Products &bull; <span x-text="totalSelectedVariants"></span> Variants)
                                        </span>
                                        <span x-show="selectedProductIds.length === 0">
                                            Select Products Above to Download (.xlsx)
                                        </span>
                                    </span>
                                </template>
                                <template x-if="isSubmitting">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        <span>Populating Official Meesho .xlsx...</span>
                                    </span>
                                </template>
                            </button>
                        </div>
                    </div>

                    <!-- Right: Summary Card (5 cols) -->
                    <div class="lg:col-span-5 bg-white rounded-xl border border-pink-100 p-4 shadow-2xs space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                Meesho Feed Preview &amp; QC Checklist
                            </div>
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-pink-50 text-pink-700"
                                  x-text="selectedProductIds.length + ' Product(s) &bull; ' + totalSelectedVariants + ' Variants'"></span>
                        </div>

                        <div x-show="selectedProductIds.length > 0" class="rounded-lg bg-slate-50 p-3 text-[11px] text-slate-700 space-y-1.5 border border-slate-200/70">
                            <div class="font-bold text-slate-900">Automatically Validated Against Meesho Rules:</div>
                            <div>&bull; <strong>Images:</strong> Direct HTTPS <code class="bg-slate-200/70 px-1 rounded">.jpeg</code> links (auto-converted on server)</div>
                            <div>&bull; <strong>Brand Name:</strong> Set cleanly to <span class="font-bold">Dhansree</span> (unrestricted free-text column)</div>
                            <div>&bull; <strong>Dropdowns:</strong> GST %, HSN ID (<span x-text="meeshoKind === 'bedsheet' ? '6304' : '6204'"></span>), Size Chart, Net Quantity &amp; Colors matched verbatim to <code>Validation Sheet</code></div>
                            <div>&bull; <strong>Manufacturer / Packer / Importer:</strong> Jaipur store details &amp; pincode <code>302039</code> auto-filled</div>
                        </div>

                        <div x-show="selectedProductIds.length > 0" class="max-h-40 overflow-y-auto space-y-1.5 pr-1">
                            <template x-for="prod in selectedProductsList" :key="prod.id">
                                <div class="flex items-center justify-between gap-2 p-2 rounded-lg bg-pink-50/40 border border-pink-100">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <img :src="prod.image" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0">
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-slate-800 truncate" x-text="prod.name"></div>
                                            <div class="text-[10px] text-slate-500 font-mono" x-text="prod.sku + ' • ' + prod.price"></div>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-white text-pink-700 border border-pink-200 shrink-0" x-text="prod.variants_count + 'v'"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                </div>
            </form>

        </div>
    @elseif($selectedTemplate?->platform === 'AMAZON')
        <div id="amazon-template-card" class="rounded-2xl border-2 border-amber-200 bg-gradient-to-br from-amber-50/70 via-white to-orange-50/40 p-5 shadow-xs space-y-5">

            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-amber-100 pb-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-600 text-white flex items-center justify-center font-black text-base shadow-sm shrink-0">
                        AZ
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 flex flex-wrap items-center gap-2">
                            <span>Amazon Seller Central Bulk Catalog Auto-Populate</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                Official .xlsm (SALWAR_SUIT_SET &amp; BED_LINEN_SET)
                            </span>
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Generate Amazon India bulk upload files (.xlsm) for <strong>Women Suits &amp; Kurtis (SALWAR_SUIT_SET)</strong> and <strong>Bedsheets (BED_LINEN_SET)</strong> with Parent/Child variation rows, exact Browse Nodes, Valid Values dropdowns, GST Tax Codes &amp; HTTPS JPEG image URLs.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 text-[11px] font-semibold text-amber-800 bg-amber-100/70 px-3 py-1.5 rounded-lg shrink-0">
                    <span>Amazon Valid Values Matched</span>
                </div>
            </div>

            <!-- Form -->
            <form method="POST" action="{{ route('admin.marketplace.amazon-populate') }}" enctype="multipart/form-data"
                  @submit="isSubmitting = true; setTimeout(() => { isSubmitting = false; downloadDone = true; }, 4500)">
                @csrf
                <input type="hidden" name="template_kind" :value="amazonKind">
                <template x-for="pid in selectedProductIds" :key="pid">
                    <input type="hidden" name="product_ids[]" :value="pid">
                </template>
                <input type="hidden" name="product_id" :value="selectedProductIds[0] || ''">

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

                    <!-- Left: Inputs (7 cols) -->
                    <div class="lg:col-span-7 space-y-4">
                        <!-- Step 1: Select Amazon Category Template -->
                        <div>
                            <label class="block text-xs font-bold text-slate-800 mb-1.5">
                                Step 1: Select Amazon Product Type <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <button type="button"
                                        @click="setAmazonKind('salwar_suit')"
                                        :class="amazonKind === 'salwar_suit' ? 'border-amber-600 bg-amber-50 text-amber-950 ring-2 ring-amber-200' : 'border-slate-200 bg-white text-slate-700 hover:border-amber-300'"
                                        class="text-left p-3 rounded-xl border transition-all">
                                    <div class="text-xs font-bold">Women Suits &amp; Kurtis</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">SALWAR_SUIT_SET &bull; Parent/Child Size &bull; Node 3723380031</div>
                                </button>
                                <button type="button"
                                        @click="setAmazonKind('bedsheet')"
                                        :class="amazonKind === 'bedsheet' ? 'border-amber-600 bg-amber-50 text-amber-950 ring-2 ring-amber-200' : 'border-slate-200 bg-white text-slate-700 hover:border-amber-300'"
                                        class="text-left p-3 rounded-xl border transition-all">
                                    <div class="text-xs font-bold">Bedsheets</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">BED_LINEN_SET &bull; Dimensions &amp; Compliance &bull; Node 1380448031</div>
                                </button>
                            </div>
                        </div>

                        <!-- Step 2: Select Products -->
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-slate-800">
                                    Step 2: Select Active Product(s) <span class="text-rose-500">*</span>
                                    <span class="ml-1 text-[11px] font-semibold text-amber-800 bg-amber-100/80 px-2 py-0.5 rounded-full"
                                          x-text="selectedProductIds.length + ' selected &bull; ' + filteredAmazonProducts.length + ' in category'"></span>
                                </label>
                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                    <button type="button" @click="selectAllFiltered('amazon')" class="text-amber-700 hover:text-amber-900 font-semibold hover:underline text-[11px]">
                                        Select All
                                    </button>
                                    <span class="text-slate-300">&bull;</span>
                                    <button type="button" @click="deselectAllFiltered('amazon')" class="text-slate-500 hover:text-slate-800 font-semibold hover:underline text-[11px]">
                                        Clear
                                    </button>
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2">
                                <div class="relative flex-1">
                                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                    <input type="text" x-model="productSearch" placeholder="Filter by product name, SKU or #ID..."
                                           class="w-full pl-9 pr-8 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 shadow-2xs">
                                    <button type="button" x-show="productSearch" @click="productSearch = ''" class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-600 text-xs font-bold">&times;</button>
                                </div>
                                <select x-show="amazonSubcategories.length > 0" x-model="amazonCategoryId"
                                        class="sm:w-52 px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 shadow-2xs">
                                    <option value="">All Subcategories</option>
                                    <template x-for="cat in amazonSubcategories" :key="cat.id">
                                        <option :value="cat.id" x-text="cat.name"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="max-h-56 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100 bg-white shadow-2xs">
                                <template x-for="prod in filteredAmazonProducts" :key="prod.id">
                                    <label class="flex items-center gap-3 p-2.5 hover:bg-amber-50/50 cursor-pointer transition-colors"
                                           :class="isSelected(prod.id) ? 'bg-amber-50/70 border-l-4 border-l-amber-600 pl-2' : ''">
                                        <input type="checkbox"
                                               :value="prod.id"
                                               :checked="isSelected(prod.id)"
                                               @change="toggleProduct(prod.id)"
                                               class="rounded border-slate-300 text-amber-600 focus:ring-amber-500 w-4 h-4 cursor-pointer">
                                        <img :src="prod.image" :alt="prod.name"
                                             class="w-9 h-9 object-cover rounded-md border border-slate-200 shrink-0 bg-slate-50">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-[10px] font-mono font-bold text-slate-400" x-text="'#' + prod.id"></span>
                                                <span class="text-xs font-bold text-slate-800 truncate" x-text="prod.name"></span>
                                            </div>
                                            <div class="flex items-center gap-2 text-[10px] text-slate-500 mt-0.5">
                                                <span class="font-mono" x-text="prod.sku"></span>
                                                <span>&bull;</span>
                                                <span class="font-bold text-emerald-700" x-text="prod.price"></span>
                                                <span class="text-slate-300">&bull;</span>
                                                <span class="truncate text-slate-500" x-text="prod.category_name"></span>
                                            </div>
                                        </div>
                                        <div class="flex flex-col items-end gap-1 shrink-0">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800"
                                                  x-text="prod.variants_count + ' variants'"></span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9.5px] font-bold"
                                                  :class="prod.amazon_ready ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-50 text-rose-700 border border-rose-200'"
                                                  x-text="prod.amazon_ready ? ('✓ White-BG (' + prod.amazon_images_count + ')') : 'Needs White-BG'"></span>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredAmazonProducts.length === 0" class="p-6 text-center text-xs text-slate-400">
                                    No active <span x-text="amazonKind === 'bedsheet' ? 'Bedsheets' : 'Women Suits & Kurtis'"></span> products found<span x-show="productSearch"> matching "<span x-text="productSearch"></span>"</span>.
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Brand, Shipping Template & Optional Template Override -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Brand Name on Amazon
                                </label>
                                <select name="brand_mode" x-model="amazonBrandMode"
                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-amber-500 focus:border-amber-500">
                                    <option value="generic">Generic (Instant Upload — No Brand Approval)</option>
                                    <option value="dhansree">Dhansree (Requires Amazon Brand Approval)</option>
                                </select>
                                <p class="text-[10px] text-slate-500 mt-1" x-show="amazonBrandMode === 'dhansree'">
                                    If unapproved (Error 5665), complete Amazon's brand approval form first or switch to <strong>Generic</strong>.
                                </p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Shipping Template (IN)
                                </label>
                                <input type="text" name="shipping_template" x-model="amazonShippingTemplate"
                                       class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                                       placeholder="Migrated Template">
                                <p class="text-[10px] text-slate-500 mt-1">Default from sheet dropdown: <code>Migrated Template</code></p>
                            </div>
                        </div>

                        <!-- AI Amazon White-BG Image Studio -->
                        <div class="rounded-xl border border-slate-200 bg-slate-900 text-white p-3.5 space-y-2.5 shadow-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="text-xs font-bold text-amber-300 flex items-center gap-1.5">
                                        <span>✨ AI Amazon White-BG Main Image Studio</span>
                                    </div>
                                    <p class="text-[10.5px] text-slate-300 mt-0.5">
                                        Prevents "Search Suppressed" errors by generating 1200&times;1600 pure <code>#FFFFFF</code> uncropped MAIN images per color while keeping your website photos untouched.
                                    </p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <select x-model="amazonAiProvider"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-[11px] text-white">
                                    <option value="openai">OpenAI ChatGPT (gpt-image-2)</option>
                                    <option value="auto">Auto (OpenAI &rarr; Gemini)</option>
                                    <option value="gemini">Google Gemini (Nano Banana 2)</option>
                                </select>
                                <select x-model="amazonAiQuality"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-[11px] text-white">
                                    <option value="medium">Quality: Medium (~&#8377;4.50/img)</option>
                                    <option value="high">Quality: High (~&#8377;15.50/img)</option>
                                </select>
                                <select x-model="amazonAiMode"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-[11px] text-white">
                                    <option value="model_studio">New Studio Model (Full Body + Exact Outfit)</option>
                                    <option value="white_bg_clean">Keep Same Pose (Remove BG + White Pad)</option>
                                </select>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2">
                                <input type="text" x-model="amazonAiCustomPrompt"
                                       placeholder="Optional note (e.g. show full bottom & dupatta clearly)"
                                       class="flex-1 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-[11px] text-white placeholder:text-slate-400">
                                <label class="inline-flex items-center gap-1.5 text-[10.5px] text-slate-300 shrink-0 cursor-pointer px-1">
                                    <input type="checkbox" x-model="amazonAiForce" class="rounded border-slate-600 bg-slate-800 text-amber-500">
                                    <span>Regenerate existing</span>
                                </label>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <button type="button"
                                        @click="generateSelectedAmazonWhiteBg()"
                                        :disabled="amazonAiRunning || selectedProductIds.length === 0"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-amber-400 hover:bg-amber-300 disabled:opacity-50 text-slate-950 text-[11px] font-extrabold transition-colors cursor-pointer">
                                    <span x-show="!amazonAiRunning">✨ Generate White-BG Images for Selected (<span x-text="selectedProductIds.length"></span>)</span>
                                    <span x-show="amazonAiRunning" x-cloak x-text="amazonAiProgressText || 'Generating...'"></span>
                                </button>
                                <span x-show="amazonAiSummary" x-cloak class="text-[11px] font-semibold text-emerald-300" x-text="amazonAiSummary"></span>
                            </div>
                            <p x-show="amazonAiError" x-cloak class="text-[10.5px] text-rose-300" x-text="amazonAiError"></p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-800 mb-1">
                                Optional: Upload Custom Blank Amazon .xlsm
                            </label>
                            <div class="relative border border-dashed border-amber-300 hover:border-amber-500 rounded-lg bg-white px-3 py-2 text-center cursor-pointer">
                                <input type="file" name="template_file" accept=".xlsm,.xlsx"
                                       @change="onAmazonFileChange($event)"
                                       class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                                <div class="text-[11px] font-semibold text-slate-700 truncate pointer-events-none">
                                    <span x-show="!amazonFileName" class="text-amber-700">Use built-in official .xlsm (or drop fresh template from Seller Central)</span>
                                    <span x-show="amazonFileName" class="text-emerald-700 font-bold" x-text="amazonFileName"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="pt-1">
                            <button type="submit" :disabled="isSubmitting || selectedProductIds.length === 0"
                                    class="w-full inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-md hover:shadow-lg transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                                <template x-if="!isSubmitting">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span x-show="selectedProductIds.length > 0">
                                            Auto-Fill &amp; Download Amazon Excel (.xlsm) (<span x-text="selectedProductIds.length"></span> Products &bull; <span x-text="totalSelectedVariants"></span> Variants)
                                        </span>
                                        <span x-show="selectedProductIds.length === 0">
                                            Select Products Above to Download (.xlsm)
                                        </span>
                                    </span>
                                </template>
                                <template x-if="isSubmitting">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        <span>Populating Official Amazon .xlsm...</span>
                                    </span>
                                </template>
                            </button>
                        </div>
                    </div>

                    <!-- Right: Summary Card (5 cols) -->
                    <div class="lg:col-span-5 bg-white rounded-xl border border-amber-100 p-4 shadow-2xs space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                Amazon Feed Preview &amp; QC Checklist
                            </div>
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-800"
                                  x-text="selectedProductIds.length + ' Product(s) &bull; ' + totalSelectedVariants + ' Variants'"></span>
                        </div>

                        <div x-show="selectedProductIds.length > 0" class="rounded-lg bg-slate-50 p-3 text-[11px] text-slate-700 space-y-1.5 border border-slate-200/70">
                            <div class="font-bold text-slate-900">Automatically Validated Against Amazon India Rules:</div>
                            <div>&bull; <strong>Parent/Child Variations:</strong> Auto-grouped multi-size SKUs (<span x-text="amazonKind === 'bedsheet' ? 'COLOR/SIZE' : 'SIZE/COLOR'"></span>)</div>
                            <div>&bull; <strong>Required Child Fields:</strong> <code>Model Name</code>, <code>Part Number</code>, <code>Item Length/Width/Height</code> (<code>Centimetres</code>), <code>Shipping Template</code></div>
                            <div>&bull; <strong>Salwar Sizes &amp; Design:</strong> Exact dropdowns (<code>M (m)</code> .. <code>2XL (2x_l)</code>), <code>Item Length Description</code> &amp; <code>Design Name</code></div>
                            <div>&bull; <strong>Browse Node &amp; GTIN:</strong> Set to <code class="bg-slate-200/70 px-1 rounded" x-text="amazonKind === 'bedsheet' ? '1380448031' : '3723380031'"></code> &amp; <code>GTIN Exempt</code></div>
                            <div>&bull; <strong>GST Tax &amp; Fulfillment:</strong> <code>A_GEN_REDUCED</code> (5%) / HSN &amp; <code>Fulfillment by Merchant (Default)</code></div>
                        </div>

                        <div x-show="selectedProductIds.length > 0" class="max-h-40 overflow-y-auto space-y-1.5 pr-1">
                            <template x-for="prod in selectedProductsList" :key="prod.id">
                                <div class="flex items-center justify-between gap-2 p-2 rounded-lg bg-amber-50/40 border border-amber-100">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <img :src="prod.image" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0">
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-slate-800 truncate" x-text="prod.name"></div>
                                            <div class="text-[10px] text-slate-500 font-mono" x-text="prod.sku + ' • ' + prod.price"></div>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-white text-amber-800 border border-amber-200 shrink-0" x-text="prod.variants_count + 'v'"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                </div>
            </form>

        </div>
    @endif

    <!-- Stats & Filter Bar -->
    <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs space-y-4">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <!-- Filter Form -->
            <form method="GET" action="{{ route('admin.marketplace.listings') }}" class="flex flex-wrap items-center gap-3 flex-1">
                <input type="hidden" name="template" value="{{ $selectedTemplate?->id }}">

                <div class="w-48 sm:w-60">
                    <select name="category_id" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                        <option value="">All Categories</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ (string)($filters['category_id'] ?? '') === (string)$cat->id ? 'selected' : '' }}>
                                {{ $cat->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="w-56 sm:w-72">
                    <input type="text" name="q" value="{{ $filters['search'] ?? '' }}" placeholder="Search by name, slug or SKU..."
                           class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900">
                </div>

                <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition-colors">
                    Filter
                </button>

                @if(!empty($filters['category_id']) || !empty($filters['search']))
                    <a href="{{ route('admin.marketplace.listings', ['template' => $selectedTemplate?->id]) }}" class="text-xs text-slate-500 hover:underline">
                        Reset
                    </a>
                @endif
            </form>

            <!-- Summary KPI badges -->
            <div class="flex items-center gap-3 text-xs shrink-0 flex-wrap">
                <div class="px-3 py-1 rounded-lg bg-slate-100 text-slate-700 font-medium">
                    Total Variants: <strong class="text-slate-900">{{ $totalRows }}</strong>
                </div>
                <div class="px-3 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-medium border border-emerald-200">
                    Ready to List: <strong class="text-emerald-900">{{ $readyCount }}</strong>
                </div>
                @if($totalRows > $readyCount)
                    <div class="px-3 py-1 rounded-lg bg-amber-50 text-amber-800 font-medium border border-amber-200">
                        Incomplete: <strong class="text-amber-900">{{ $totalRows - $readyCount }}</strong>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Bulk Selection Action Banner -->
    <div x-show="selectedProductIds.length > 0" x-cloak
         class="sticky top-2 z-30 flex items-center justify-between p-3 bg-blue-600 text-white rounded-xl shadow-lg border border-blue-700 transition-all">
        <div class="flex items-center gap-3">
            <span class="flex h-2.5 w-2.5 relative">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
            </span>
            <div class="text-xs font-semibold">
                <strong x-text="selectedProductIds.length"></strong> product(s) selected
                (<span x-text="totalSelectedVariants"></span> variants)
            </div>
        </div>
        <div class="flex items-center gap-2">
            @if($selectedTemplate?->platform === 'FLIPKART')
                <button type="button" @click="scrollToTemplate()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white text-blue-700 hover:bg-blue-50 text-xs font-bold shadow-xs transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                    <span>Attach Flipkart Template & Download (.xls)</span>
                </button>
            @elseif($selectedTemplate?->platform === 'MEESHO')
                <button type="button" @click="scrollToTemplate()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white text-pink-700 hover:bg-pink-50 text-xs font-bold shadow-xs transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                    <span>Generate Meesho Bulk Excel (.xlsx)</span>
                </button>
            @elseif($selectedTemplate?->platform === 'AMAZON')
                <button type="button" @click="scrollToTemplate()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white text-amber-800 hover:bg-amber-50 text-xs font-bold shadow-xs transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                    <span>Generate Amazon Bulk Excel (.xlsm)</span>
                </button>
            @endif
            <button type="button" @click="deselectAll()"
                    class="px-2.5 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-xs font-medium transition-colors">
                Clear
            </button>
        </div>
    </div>

    <!-- Listing Table Preview -->
    <div class="rounded-xl border border-slate-200/80 bg-white shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex items-center justify-between bg-slate-50/50">
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                    {{ $selectedTemplate?->platform }} Listing Table Preview ({{ count($columns) }} columns &bull; {{ count($rows) }} items)
                </h3>
                <p class="text-[11px] text-slate-500">
                    Pre-formatted for direct upload or copy-paste into {{ $selectedTemplate?->platform }} seller portal.
                </p>
            </div>
            <div class="text-[11px] text-slate-400">
                Scroll horizontally to inspect all columns &rarr;
            </div>
        </div>

        <div class="overflow-x-auto max-h-[650px] relative">
            <table class="w-full text-left border-collapse text-xs whitespace-nowrap">
                <thead class="bg-slate-100/90 text-slate-700 font-bold sticky top-0 z-10 border-b border-slate-200">
                    <tr>
                        <th class="p-3 border-r border-slate-200 sticky left-0 bg-slate-100 z-20 shadow-xs w-10 text-center">
                            <input type="checkbox"
                                   @change="isAllFilteredSelected ? deselectAll() : selectAll()"
                                   :checked="isAllFilteredSelected"
                                   title="Select or deselect all products"
                                   class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 w-4 h-4 cursor-pointer">
                        </th>
                        <th class="p-3 border-r border-slate-200">Status</th>
                        @if($selectedTemplate?->platform === 'FLIPKART')
                            <th class="p-3 border-r border-slate-200">Flipkart Sync</th>
                        @endif
                        @foreach($columns as $col)
                            <th class="p-3 border-r border-slate-200">
                                <div class="flex items-center gap-1.5">
                                    <span>{{ $col->label }}</span>
                                    @if($col->need === 'REQUIRED')
                                        <span class="text-rose-500 font-bold" title="Compulsory field">*</span>
                                    @endif
                                </div>
                                <div class="text-[9px] font-mono text-slate-400 font-normal">Col {{ $col->ref }} &bull; {{ $col->scope }}</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rows as $r)
                        <tr class="transition-colors hover:bg-amber-50/30"
                            :class="isSelected('{{ $r['product_id'] }}') ? 'bg-blue-50/50' : ''">
                            <td class="p-3 border-r border-slate-200 sticky left-0 bg-white z-10 shadow-xs text-center"
                                :class="isSelected('{{ $r['product_id'] }}') ? '!bg-blue-100/70' : ''">
                                <input type="checkbox"
                                       value="{{ $r['product_id'] }}"
                                       :checked="isSelected('{{ $r['product_id'] }}')"
                                       @change="toggleProduct('{{ $r['product_id'] }}')"
                                       class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 w-4 h-4 cursor-pointer">
                            </td>
                            <td class="p-3 border-r border-slate-200">
                                @if($r['is_ready'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1 h-1 rounded-full bg-emerald-500"></span>
                                        READY
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200"
                                          title="Missing: {{ implode(', ', $r['missing']) }}">
                                        INCOMPLETE
                                    </span>
                                @endif
                            </td>
                            @if($selectedTemplate?->platform === 'FLIPKART')
                                @php $rowFkSync = isset($flipkartSyncMap) ? $flipkartSyncMap->get($r['product_id']) : null; @endphp
                                <td class="p-3 border-r border-slate-200">
                                    @if($rowFkSync)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
                                              title="FSN: {{ $rowFkSync->external_id }} • Synced {{ $rowFkSync->synced_at?->format('d M Y H:i') }}">
                                            ✓ Uploaded ({{ $rowFkSync->matched_skus_count }})
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                            Not Uploaded
                                        </span>
                                    @endif
                                </td>
                            @endif

                            @foreach($r['cells'] as $idx => $cell)
                                @php
                                    $col = $columns[$idx] ?? null;
                                    $isUrl = $col && $col->kind === 'URL' && str_starts_with((string)$cell, 'http');
                                @endphp
                                <td class="p-3 border-r border-slate-100 text-slate-700 max-w-xs truncate font-mono text-[11px]">
                                    @if($isUrl)
                                        <a href="{{ $cell }}" target="_blank" class="text-amber-700 hover:underline inline-flex items-center gap-1">
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span>
                                            <span>Image Link</span>
                                        </a>
                                    @else
                                        {{ $cell ?: '—' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($columns) + ($selectedTemplate?->platform === 'FLIPKART' ? 3 : 2) }}" class="p-12 text-center text-slate-400">
                                No products found matching your current filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
