@extends('layouts.admin')

@section('title', 'AI Product Listing Generator')
@section('page_title', 'AI Product Listing Generator')

@section('content')
<div x-data="aiProductGenerator()" class="space-y-6">

    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">AI Product Listing Generator</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 border border-indigo-200 px-2.5 py-0.5 text-[11px] font-bold text-indigo-800">
                    Provider: {{ $providerLabel }}
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                    Model: {{ $configuredModel }}
                </span>
                @if($hasApiKey)
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
                        <span class="size-1.5 rounded-full bg-emerald-500"></span> {{ $apiKeyEnvName }} Ready
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700">
                        <span class="size-1.5 rounded-full bg-rose-500"></span> {{ $apiKeyEnvName }} Missing
                    </span>
                @endif
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Upload product photos and supplier notes to generate strict Dhansree CSV-ready listings, preview/edit every field, export CSV, or save directly as a Draft product.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('admin.products.ai-template', ['type' => 'women']) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs shadow-2xs transition-colors">
                Women Template CSV
            </a>
            <a href="{{ route('admin.products.ai-template', ['type' => 'bedsheet']) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs shadow-2xs transition-colors">
                Bedsheet Template CSV
            </a>
            <a href="{{ route('admin.products.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-2xs transition-colors">
                Products List
            </a>
        </div>
    </div>

    <!-- Status / Error Alert -->
    <template x-if="errorMessage">
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 flex items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <svg class="size-5 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                </svg>
                <div>
                    <p class="font-semibold">Generation Error</p>
                    <p class="text-xs mt-0.5" x-text="errorMessage"></p>
                </div>
            </div>
            <button type="button" @click="errorMessage = ''" class="text-rose-500 hover:text-rose-800 font-bold text-base">&times;</button>
        </div>
    </template>

    <template x-if="statusMessage">
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <svg class="size-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span x-text="statusMessage"></span>
            </div>
            <button type="button" @click="statusMessage = ''" class="text-emerald-600 hover:text-emerald-900 font-bold text-base">&times;</button>
        </div>
    </template>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

        <!-- ================================================================
             LEFT PANEL: INPUTS (CATEGORY, SUPPLIER NOTES, IMAGES, OPTIONAL)
             ================================================================ -->
        <div class="xl:col-span-5 space-y-5">

            <!-- A & B: Category + Supplier Product Description -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-5 space-y-4">
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800 border-b border-slate-100 pb-2.5">
                    1. Category &amp; Supplier Details
                </h2>

                <div>
                    <label for="ai-main-category" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        A. Main Category <span class="text-rose-500">*</span>
                    </label>
                    <select id="ai-main-category"
                            x-model="category"
                            @change="onCategoryChange()"
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm font-semibold text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500">
                        <option value="women_clothing">Women Clothing (31 CSV Fields)</option>
                        <option value="bedsheets">Bedsheets (29 CSV Fields)</option>
                    </select>
                </div>

                <div>
                    <label for="ai-supplier-desc" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        B. Supplier Product Description
                    </label>
                    <textarea id="ai-supplier-desc"
                              x-model="supplierDescription"
                              rows="7"
                              placeholder="Paste supplier WhatsApp note or product specs here (e.g. fabric, dimensions, pieces included, print/work, available colors/sizes)..."
                              class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500"></textarea>
                    <p class="text-[11px] text-slate-500 mt-1">
                        AI uses strictly the facts provided here and what is visibly confirmed in the uploaded images.
                    </p>
                </div>
            </div>

            <!-- C: Multiple Product Images Upload, Reorder, Primary Selection -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800">
                        C. Product Images
                    </h2>
                    <span class="text-[11px] font-medium text-slate-500" x-text="images.length + ' / 10 uploaded'"></span>
                </div>

                <label class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/70 hover:bg-amber-50/40 hover:border-amber-400 transition-colors p-5 cursor-pointer text-center">
                    <svg class="size-8 text-slate-400 mb-2" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                    </svg>
                    <span class="text-xs font-semibold text-slate-700" x-show="!uploadingImages">Click to upload multiple product images</span>
                    <span class="text-xs font-semibold text-amber-700" x-show="uploadingImages" x-cloak>Uploading &amp; validating images...</span>
                    <span class="text-[11px] text-slate-500 mt-1">JPG, JPEG, PNG, WEBP &bull; Max 5 MB each &bull; First image = Primary</span>
                    <input type="file"
                           class="hidden"
                           multiple
                           accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                           @change="handleImageSelect($event)">
                </label>

                <template x-if="images.length > 0">
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <template x-for="(img, idx) in images" :key="img.filename">
                            <div class="group relative rounded-lg border overflow-hidden bg-slate-50"
                                 :class="idx === 0 ? 'border-amber-400 ring-2 ring-amber-400/30' : 'border-slate-200'">
                                <div class="aspect-square bg-white overflow-hidden">
                                    <img :src="img.url" :alt="img.original_name" class="w-full h-full object-cover">
                                </div>
                                <div class="p-1.5 bg-white border-t border-slate-100 space-y-1">
                                    <div class="flex items-center justify-between gap-1">
                                        <span x-show="idx === 0" class="px-1.5 py-0.5 rounded bg-amber-500 text-slate-950 text-[9px] font-bold uppercase">Primary</span>
                                        <button x-show="idx !== 0" type="button" @click="makePrimary(idx)"
                                                class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-900 text-[9px] font-semibold">
                                            Set Primary
                                        </button>
                                        <span class="text-[9px] text-slate-400" x-text="img.width + 'x' + img.height"></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-1 pt-0.5">
                                        <div class="flex items-center gap-1">
                                            <button type="button" :disabled="idx === 0" @click="moveImage(idx, -1)"
                                                    class="px-1.5 py-0.5 rounded border border-slate-200 text-[10px] font-bold disabled:opacity-35 hover:bg-slate-100" title="Move left">
                                                &larr;
                                            </button>
                                            <button type="button" :disabled="idx === images.length - 1" @click="moveImage(idx, 1)"
                                                    class="px-1.5 py-0.5 rounded border border-slate-200 text-[10px] font-bold disabled:opacity-35 hover:bg-slate-100" title="Move right">
                                                &rarr;
                                            </button>
                                        </div>
                                        <button type="button" @click="removeImage(idx)"
                                                class="px-1.5 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 text-[10px] font-bold" title="Remove image">
                                            &times;
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <!-- D: Optional Product Information -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800">
                        D. Optional Product Information
                    </h2>
                    <span class="text-[11px] text-slate-400">All fields optional</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Selling Price (&#8377;)</label>
                        <input type="text" x-model="optional.selling_price" placeholder="e.g. 1199"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">MRP (&#8377;)</label>
                        <input type="text" x-model="optional.mrp" placeholder="e.g. 1999"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Available Colours / Designs</label>
                        <input type="text" x-model="optional.colours" placeholder="e.g. Pink, Blue or D1, D2"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Available Sizes</label>
                        <input type="text" x-model="optional.sizes" placeholder="e.g. M, L, XL, XXL"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Weight (grams)</label>
                        <input type="text" x-model="optional.weight_grams" placeholder="e.g. 450"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">HSN Code</label>
                        <input type="text" x-model="optional.hsn_code" placeholder="e.g. 6204 / 63022190"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">GST Rate (% or bps)</label>
                        <input type="text" x-model="optional.gst_rate" placeholder="e.g. 5 or 500"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Product SKU</label>
                        <input type="text" x-model="optional.sku" placeholder="e.g. DS-KURTI-101"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:border-amber-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-semibold text-slate-700 mb-1">Category Slug</label>
                        <select x-model="optional.category_slug"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white focus:outline-none focus:border-amber-500">
                            <option value="">Auto-detect from details &amp; images</option>
                            <template x-for="[slugVal, slugTitle] in Object.entries(activeCategorySlugOptions())" :key="slugVal">
                                <option :value="slugVal" x-text="slugTitle + ' (' + slugVal + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <!-- E: Generate Button -->
                <div class="pt-2">
                    <button type="button"
                            @click="generate('all')"
                            :disabled="generating || uploadingImages"
                            class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 disabled:opacity-60 disabled:cursor-not-allowed text-slate-950 font-bold text-sm shadow-sm transition-all cursor-pointer">
                        <svg x-show="generating" x-cloak class="animate-spin size-4 text-slate-950" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span x-show="!generating">Generate Product Content</span>
                        <span x-show="generating" x-cloak>Generating with {{ $providerLabel }} (<span x-text="regeneratingSection === 'all' ? 'All Sections' : regeneratingSection"></span>)...</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ================================================================
             RIGHT PANEL: EDITABLE PREVIEW, LIVE CARD PREVIEW, JSON, CSV, DRAFT
             ================================================================ -->
        <div class="xl:col-span-7 space-y-5">

            <!-- Empty Initial State -->
            <template x-if="!hasGenerated">
                <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center space-y-3">
                    <div class="mx-auto size-12 rounded-full bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-600">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z" />
                        </svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">Ready to Generate Your Product Listing</h3>
                    <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
                        Select <strong>Women Clothing</strong> or <strong>Bedsheets</strong>, paste the supplier description, upload product photos, and click <strong>Generate Product Content</strong>. Nothing is published automatically.
                    </p>
                </div>
            </template>

            <!-- Generated Workspace -->
            <template x-if="hasGenerated">
                <div class="space-y-5">

                    <!-- Toolbar: Tabs + Export CSV + Save Draft -->
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
                        <div class="inline-flex rounded-lg bg-slate-100 p-1 gap-1">
                            <button type="button" @click="viewTab = 'edit'"
                                    :class="viewTab === 'edit' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-3 py-1.5 rounded-md text-xs font-bold transition-all">
                                Edit Fields
                            </button>
                            <button type="button" @click="viewTab = 'preview'"
                                    :class="viewTab === 'preview' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-3 py-1.5 rounded-md text-xs font-bold transition-all">
                                Live Preview
                            </button>
                            <button type="button" @click="viewTab = 'json'"
                                    :class="viewTab === 'json' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-3 py-1.5 rounded-md text-xs font-bold transition-all">
                                JSON Output
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button"
                                    @click="generate('all')"
                                    :disabled="generating"
                                    class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 disabled:opacity-50">
                                Regenerate All
                            </button>

                            <button type="button"
                                    x-show="generatedCategory === 'women_clothing'"
                                    @click="exportCsv('women_clothing')"
                                    class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-xs font-bold text-blue-800">
                                Download Women Clothing CSV
                            </button>

                            <button type="button"
                                    x-show="generatedCategory === 'bedsheets'"
                                    @click="exportCsv('bedsheets')"
                                    class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-xs font-bold text-blue-800">
                                Download Bedsheets CSV
                            </button>

                            <button type="button"
                                    @click="saveDraft()"
                                    :disabled="savingDraft || generating"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-xs font-bold shadow-xs">
                                <span x-show="!savingDraft">Save as Draft Product</span>
                                <span x-show="savingDraft" x-cloak>Saving Draft...</span>
                            </button>
                        </div>
                    </div>

                    <!-- TAB 1: EDITABLE 6-GROUP FORM -->
                    <div x-show="viewTab === 'edit'" class="space-y-4">
                        <template x-for="[sectionKey, sectionDef] in Object.entries(activeSections())" :key="sectionKey">
                            <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-5 space-y-4">
                                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                                    <h3 class="text-sm font-bold text-slate-900" x-text="sectionDef.title"></h3>
                                    <button type="button"
                                            @click="generate(sectionKey)"
                                            :disabled="generating"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-semibold disabled:opacity-50">
                                        Regenerate Section
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                    <template x-for="fieldKey in sectionDef.fields" :key="fieldKey">
                                        <div :class="isWideField(fieldKey) ? 'sm:col-span-2' : ''">
                                            <div class="flex items-center justify-between gap-2 mb-1">
                                                <label class="block text-xs font-semibold text-slate-700" x-text="formatFieldLabel(fieldKey)"></label>
                                                <span class="text-[10px] font-mono text-slate-400" x-text="fieldKey"></span>
                                            </div>

                                            <template x-if="fieldKey === 'description' || fieldKey.endsWith('_answer')">
                                                <textarea x-model="product[fieldKey]"
                                                          :rows="fieldKey === 'description' ? 7 : 2"
                                                          class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs sm:text-sm text-slate-900 focus:outline-none focus:border-amber-500"></textarea>
                                            </template>

                                            <template x-if="fieldKey === 'card_shape'">
                                                <select x-model="product.card_shape"
                                                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white focus:outline-none focus:border-amber-500">
                                                    <option value="PORTRAIT">PORTRAIT</option>
                                                    <option value="SQUARE">SQUARE</option>
                                                </select>
                                            </template>

                                            <template x-if="fieldKey !== 'description' && !fieldKey.endsWith('_answer') && fieldKey !== 'card_shape'">
                                                <input type="text"
                                                       x-model="product[fieldKey]"
                                                       class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500">
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- TAB 2: STOREFRONT & SEO PREVIEW -->
                    <div x-show="viewTab === 'preview'" x-cloak class="space-y-5">
                        <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-6 space-y-5">
                            <div class="flex flex-col md:flex-row gap-5">
                                <div class="w-full md:w-48 shrink-0 space-y-2">
                                    <template x-if="images.length > 0">
                                        <img :src="images[0].url" alt="Primary preview" class="w-full aspect-[3/4] object-cover rounded-xl border border-slate-200">
                                    </template>
                                    <template x-if="images.length === 0">
                                        <div class="w-full aspect-[3/4] rounded-xl border border-dashed border-slate-300 bg-slate-50 flex items-center justify-center text-xs text-slate-400">
                                            No image uploaded
                                        </div>
                                    </template>
                                    <div class="flex gap-1.5 overflow-x-auto">
                                        <template x-for="(img, idx) in images" :key="img.filename">
                                            <img :src="img.url" class="size-10 rounded object-cover border" :class="idx === 0 ? 'border-amber-500' : 'border-slate-200'">
                                        </template>
                                    </div>
                                </div>

                                <div class="flex-1 space-y-3">
                                    <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-semibold" x-text="product.brand || 'Dhansree'"></span>
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono" x-text="'/product/' + (product.slug || '')"></span>
                                    </div>
                                    <h2 class="text-xl font-bold text-slate-900" x-text="product.name || '(Untitled Product)'"></h2>
                                    <p class="text-sm text-slate-600 leading-relaxed" x-text="product.short_description"></p>
                                    <div class="pt-2 border-t border-slate-100">
                                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Full Description</h4>
                                        <div class="text-sm text-slate-700 leading-relaxed space-y-2 [&_ul]:list-disc [&_ul]:pl-5 [&_li]:my-1" x-html="safePreviewHtml(product.description)"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SEO Snippet Card -->
                        <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-5 space-y-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Google Search SEO Preview</h3>
                            <div class="text-xs text-emerald-700 font-medium">https://dhansree.com/product/<span x-text="product.slug"></span></div>
                            <div class="text-lg font-medium text-blue-700 leading-snug" x-text="product.seo_title || product.name"></div>
                            <div class="text-xs text-slate-600 leading-relaxed" x-text="product.seo_description || product.short_description"></div>
                        </div>

                        <!-- Specifications Table -->
                        <div class="rounded-xl border border-slate-200 bg-white shadow-xs p-5 space-y-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Product Specifications</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-xs">
                                <template x-for="specKey in activeSections().specs.fields" :key="specKey">
                                    <div class="flex justify-between gap-3 py-1.5 border-b border-slate-100">
                                        <dt class="font-semibold text-slate-600" x-text="formatFieldLabel(specKey)"></dt>
                                        <dd class="text-slate-900 text-right" x-text="product[specKey] || '—'"></dd>
                                    </div>
                                </template>
                            </dl>
                        </div>
                    </div>

                    <!-- TAB 3: STRICT JSON RESPONSE PREVIEW -->
                    <div x-show="viewTab === 'json'" x-cloak class="rounded-xl border border-slate-200 bg-slate-950 text-emerald-200 p-5 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-amber-400">
                                Strict Schema JSON (<span x-text="activeHeaderCount()"></span> Fields)
                            </span>
                            <button type="button"
                                    @click="navigator.clipboard?.writeText(formattedJson()); statusMessage = 'JSON copied to clipboard.';"
                                    class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200">
                                Copy JSON
                            </button>
                        </div>
                        <pre class="text-xs overflow-x-auto leading-relaxed font-mono" x-text="formattedJson()"></pre>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Hidden Form for Standard Browser CSV File Download -->
    <form x-ref="csvExportForm" method="POST" action="{{ route('admin.ai-generator.export-csv') }}" class="hidden">
        @csrf
        <input type="hidden" name="category" x-ref="csvCategoryInput">
        <div x-ref="csvProductInputs"></div>
    </form>
</div>

<script>
function aiProductGenerator() {
    const womenSections = @js($womenSections);
    const bedsheetSections = @js($bedsheetSections);
    const womenHeaders = @js($womenHeaders);
    const bedsheetHeaders = @js($bedsheetHeaders);
    const womenSlugs = @js($womenSlugs);
    const bedsheetSlugs = @js($bedsheetSlugs);

    return {
        batchToken: @js($batchToken),
        category: 'women_clothing',
        generatedCategory: 'women_clothing',
        supplierDescription: '',
        optional: {
            selling_price: '',
            mrp: '',
            colours: '',
            sizes: '',
            weight_grams: '',
            hsn_code: '',
            gst_rate: '',
            category_slug: '',
            sku: '',
        },
        images: [],
        uploadingImages: false,
        generating: false,
        regeneratingSection: 'all',
        savingDraft: false,
        hasGenerated: false,
        viewTab: 'edit',
        errorMessage: '',
        statusMessage: '',
        product: {},

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        activeCategorySlugOptions() {
            return this.category === 'women_clothing' ? womenSlugs : bedsheetSlugs;
        },

        activeSections() {
            return this.generatedCategory === 'women_clothing' ? womenSections : bedsheetSections;
        },

        activeHeaderCount() {
            return this.generatedCategory === 'women_clothing' ? womenHeaders.length : bedsheetHeaders.length;
        },

        onCategoryChange() {
            this.optional.category_slug = '';
        },

        isWideField(key) {
            return ['name', 'slug', 'short_description', 'description', 'seo_title', 'seo_description'].includes(key)
                || key.endsWith('_question') || key.endsWith('_answer');
        },

        formatFieldLabel(key) {
            return key
                .replace(/^spec_/, '')
                .replace(/_/g, ' ')
                .replace(/\b\w/g, (c) => c.toUpperCase());
        },

        safePreviewHtml(raw) {
            if (!raw) return '';
            const parser = new DOMParser();
            const doc = parser.parseFromString(String(raw), 'text/html');
            const allowed = new Set(['P', 'BR', 'UL', 'OL', 'LI', 'STRONG', 'B', 'EM', 'I']);
            const walk = (node) => {
                Array.from(node.children || []).forEach((child) => {
                    if (!allowed.has(child.tagName)) {
                        const textNode = doc.createTextNode(child.textContent || '');
                        child.replaceWith(textNode);
                    } else {
                        Array.from(child.attributes).forEach((attr) => child.removeAttribute(attr.name));
                        walk(child);
                    }
                });
            };
            walk(doc.body);
            return doc.body.innerHTML;
        },

        formattedJson() {
            return JSON.stringify({
                success: true,
                category: this.generatedCategory,
                product: this.product,
            }, null, 2);
        },

        async handleImageSelect(event) {
            const files = Array.from(event.target.files || []);
            event.target.value = '';
            if (!files.length) return;

            this.errorMessage = '';
            const allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
            for (const f of files) {
                const ext = (f.name.split('.').pop() || '').toLowerCase();
                if (!allowedExts.includes(ext)) {
                    this.errorMessage = `Unsupported image type for "${f.name}". Allowed: JPG, JPEG, PNG, WEBP.`;
                    return;
                }
                if (f.size > 5 * 1024 * 1024) {
                    this.errorMessage = `Image "${f.name}" exceeds the 5 MB limit.`;
                    return;
                }
            }

            if (this.images.length + files.length > 10) {
                this.errorMessage = 'You can upload up to 10 images per product.';
                return;
            }

            const formData = new FormData();
            formData.append('batch_token', this.batchToken);
            files.forEach((f) => formData.append('images[]', f));

            this.uploadingImages = true;
            try {
                const res = await fetch('{{ route('admin.ai-generator.images.store') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'Accept': 'application/json',
                    },
                    body: formData,
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.errorMessage = data.message || 'Image upload failed.';
                    return;
                }
                this.images = this.images.concat(data.images || []);
            } catch (e) {
                this.errorMessage = 'Network error while uploading product images.';
            } finally {
                this.uploadingImages = false;
            }
        },

        moveImage(index, delta) {
            const target = index + delta;
            if (target < 0 || target >= this.images.length) return;
            const copy = [...this.images];
            const [item] = copy.splice(index, 1);
            copy.splice(target, 0, item);
            this.images = copy;
        },

        makePrimary(index) {
            if (index <= 0 || index >= this.images.length) return;
            const copy = [...this.images];
            const [item] = copy.splice(index, 1);
            copy.unshift(item);
            this.images = copy;
        },

        async removeImage(index) {
            const target = this.images[index];
            if (!target) return;
            this.images.splice(index, 1);
            try {
                const url = '{{ url('/admin/catalog/ai-product-generator/images') }}/' + encodeURIComponent(this.batchToken) + '/' + encodeURIComponent(target.filename);
                await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'Accept': 'application/json',
                    },
                });
            } catch (e) {
                // Ignore cleanup network errors
            }
        },

        async generate(section = 'all') {
            this.errorMessage = '';
            this.statusMessage = '';
            this.generating = true;
            this.regeneratingSection = section;

            try {
                const res = await fetch('{{ route('admin.ai-generator.generate') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({
                        category: section === 'all' ? this.category : this.generatedCategory,
                        supplier_description: this.supplierDescription,
                        batch_token: this.batchToken,
                        image_order: this.images.map((i) => i.filename),
                        target_section: section,
                        existing_draft: section === 'all' ? null : this.product,
                        optional: this.optional,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.errorMessage = data.message || 'AI generation failed. Please review inputs and try again.';
                    return;
                }

                this.generatedCategory = data.category;
                this.product = data.product;
                this.hasGenerated = true;
                this.statusMessage = section === 'all'
                    ? `Generated ${this.activeHeaderCount()} structured fields using ${data.model}. Review & edit before saving or exporting.`
                    : `Regenerated '${section}' section while keeping your other edits intact.`;
            } catch (e) {
                this.errorMessage = 'Request failed or timed out while contacting the server.';
            } finally {
                this.generating = false;
            }
        },

        exportCsv(category) {
            const form = this.$refs.csvExportForm;
            this.$refs.csvCategoryInput.value = category;
            const container = this.$refs.csvProductInputs;
            container.innerHTML = '';

            Object.entries(this.product).forEach(([k, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `product[${k}]`;
                input.value = v ?? '';
                container.appendChild(input);
            });

            form.submit();
        },

        async saveDraft() {
            this.errorMessage = '';
            this.statusMessage = '';
            this.savingDraft = true;

            try {
                const res = await fetch('{{ route('admin.ai-generator.save-draft') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({
                        category: this.generatedCategory,
                        product: this.product,
                        optional: this.optional,
                        batch_token: this.batchToken,
                        image_order: this.images.map((i) => i.filename),
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.errorMessage = data.message || 'Could not save Draft Product.';
                    return;
                }

                this.statusMessage = data.message;
                if (data.edit_url) {
                    window.location.href = data.edit_url;
                }
            } catch (e) {
                this.errorMessage = 'Network error while saving Draft Product.';
            } finally {
                this.savingDraft = false;
            }
        },
    };
}
</script>
@endsection
