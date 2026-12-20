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
                <button type="button"
                        @click="showMemoryPanel = !showMemoryPanel"
                        class="inline-flex items-center gap-1.5 rounded-full bg-purple-50 hover:bg-purple-100 border border-purple-200 px-2.5 py-0.5 text-[11px] font-bold text-purple-800 transition-colors cursor-pointer">
                    <span class="size-1.5 rounded-full bg-purple-600"></span>
                    <span>Learning Memory: <span x-text="activeLearningCount()"></span> (<span x-text="category === 'women_clothing' ? 'Women' : (category === 'jewellery' ? 'Jewellery' : 'Bedsheets')"></span>)</span>
                </button>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Upload product photos and supplier notes to generate strict Dhansree CSV-ready listings, edit visually without raw HTML tags, teach Gemini from your edits, or save directly as a Draft product.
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
            <a href="{{ route('admin.products.ai-template', ['type' => 'jewellery']) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 font-semibold text-xs shadow-2xs transition-colors">
                Jewellery Template CSV
            </a>
            <a href="{{ route('admin.products.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-2xs transition-colors">
                Products List
            </a>
        </div>
    </div>

    <!-- Collapsible Gemini Learning Memory Panel -->
    <div x-show="showMemoryPanel" x-cloak class="rounded-xl border border-purple-200 bg-white p-5 shadow-xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-purple-100 pb-2.5">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Gemini Style &amp; Learning Memory (<span x-text="category === 'women_clothing' ? 'Women Clothing' : 'Bedsheets'"></span>)</h2>
                <p class="text-xs text-slate-500">Whenever you edit a generated title, description, or other fields and save (as Draft or Learning Example), Gemini learns your preferred tone, title pattern, and formatting for future products.</p>
            </div>
            <button type="button" @click="showMemoryPanel = false" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Close &times;</button>
        </div>

        <template x-if="filteredLearningExamples().length === 0">
            <p class="text-xs text-slate-500 py-3">No saved learning examples for this category yet. Generate a listing, customize the title/description or any field, and click <strong>Learn from My Edits</strong> or <strong>Save as Draft Product</strong>.</p>
        </template>

        <template x-if="filteredLearningExamples().length > 0">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 max-h-72 overflow-y-auto pr-1">
                <template x-for="ex in filteredLearningExamples()" :key="ex.id">
                    <div class="rounded-lg border p-3 text-xs space-y-1.5"
                         :class="ex.is_pinned ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200 bg-slate-50/50'">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold text-slate-900 leading-snug" x-text="ex.product_title"></p>
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button"
                                        @click="togglePinExample(ex.id)"
                                        class="px-2 py-0.5 rounded border text-[10px] font-bold"
                                        :class="ex.is_pinned ? 'border-amber-300 bg-amber-100 text-amber-800' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100'">
                                    <span x-text="ex.is_pinned ? 'Pinned' : 'Pin'"></span>
                                </button>
                                <button type="button"
                                        @click="deleteLearningExample(ex.id)"
                                        class="px-1.5 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 text-[10px] font-bold" title="Remove">
                                    &times;
                                </button>
                            </div>
                        </div>
                        <p x-show="ex.supplier_snippet" class="text-[11px] text-slate-500 truncate" x-text="'Input: ' + ex.supplier_snippet"></p>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5 text-[10px]">
                            <span x-show="ex.edited_fields && ex.edited_fields.length > 0"
                                  class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 font-semibold"
                                  x-text="'Learned edits: ' + ex.edited_fields.slice(0, 4).join(', ') + (ex.edited_fields.length > 4 ? ' +' + (ex.edited_fields.length - 4) : '')"></span>
                            <span x-show="!ex.edited_fields || ex.edited_fields.length === 0"
                                  class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">Approved Style</span>
                            <span class="text-slate-400" x-text="ex.updated_at_human"></span>
                        </div>
                    </div>
                </template>
            </div>
        </template>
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
                        <option value="jewellery">Imitation Jewellery (30 CSV Fields)</option>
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
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            <template x-for="(img, idx) in images" :key="img.filename">
                                <div class="group relative rounded-lg border overflow-hidden bg-slate-50"
                                     :class="idx === 0 ? 'border-amber-400 ring-2 ring-amber-400/30' : 'border-slate-200'">
                                    <div class="aspect-square bg-white overflow-hidden relative">
                                        <img :src="img.url" :alt="img.original_name" class="w-full h-full object-cover">
                                        <span x-show="img.is_actual"
                                              class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded text-[9px] font-bold bg-white/95 text-rose-900 border border-amber-400 shadow-2xs">
                                            Actual Photo
                                        </span>
                                        <span x-show="!img.is_actual"
                                              class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-900/90 text-amber-300 shadow-2xs"
                                              x-text="img.badge || 'AI Pose'"></span>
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
                                                <button x-show="img.shot_type" type="button"
                                                        :disabled="generatingPhotoshoot"
                                                        @click="regenerateCatalogShot(idx)"
                                                        class="px-1.5 py-0.5 rounded border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-[10px] font-bold disabled:opacity-40"
                                                        title="Regenerate this AI pose">
                                                    ↻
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

                        <!-- Amazon White-BG Generated Preview Strip -->
                        <template x-if="amazonImages.length > 0">
                            <div class="rounded-xl border border-amber-300 bg-amber-50/50 p-3 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold text-slate-900">
                                        Amazon MAIN Image — Pure #FFFFFF White BG (<span x-text="amazonImages.length"></span>)
                                    </span>
                                    <span class="text-[10px] font-semibold text-amber-800">Hidden on dhansree.com &bull; Used for Amazon Feed</span>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                    <template x-for="(aImg, aIdx) in amazonImages" :key="aImg.filename">
                                        <div class="rounded-lg border border-amber-300 bg-white overflow-hidden">
                                            <div class="aspect-[3/4] bg-white relative">
                                                <img :src="aImg.url" alt="Amazon Pure White BG" class="w-full h-full object-contain">
                                                <span class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded bg-slate-900 text-amber-300 text-[9px] font-bold">AMAZON MAIN</span>
                                            </div>
                                            <div class="p-1.5 flex items-center justify-between border-t border-slate-100 text-[9.5px]">
                                                <span class="font-mono text-slate-500" x-text="aImg.width + 'x' + aImg.height"></span>
                                                <div class="flex items-center gap-1">
                                                    <button type="button" :disabled="generatingPhotoshoot" @click="regenerateAmazonShot(aIdx)"
                                                            class="px-1.5 py-0.5 rounded bg-amber-50 hover:bg-amber-100 text-amber-900 font-bold border border-amber-200" title="Regenerate Amazon White-BG">
                                                        ↻
                                                    </button>
                                                    <button type="button" @click="removeAmazonImage(aIdx)"
                                                            class="px-1.5 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold" title="Remove">
                                                        &times;
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- AI Catalog Photoshoot & Amazon White-BG Studio -->
                        <div class="rounded-xl border border-slate-800 bg-slate-900 text-white p-4 space-y-3 shadow-sm">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-xs font-bold text-amber-300 flex items-center gap-1.5">
                                        <span>✨ DHANSREE AI Catalog Photoshoot + Amazon White-BG Studio</span>
                                    </h3>
                                    <p class="text-[11px] text-slate-300 mt-0.5 leading-relaxed">
                                        Uses the universal DHANSREE catalog prompt (4:5 1600&times;2000 shots + 1200&times;1600 Amazon #FFFFFF main). Upload 1 model/product photo + optional flat-lay photo for exact color match.
                                    </p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                                <div>
                                    <label class="block text-[10.5px] font-semibold text-slate-300 mb-1">1st Reference Photo (Primary)</label>
                                    <select x-model="photoshootReferenceFilename"
                                            class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs text-white">
                                        <template x-for="refImg in actualUploadedImages()" :key="refImg.filename">
                                            <option :value="refImg.filename" x-text="refImg.original_name + ' (' + refImg.width + 'x' + refImg.height + ')'"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10.5px] font-semibold text-slate-300 mb-1">2nd Reference — Flat-Lay / True Color (Optional)</label>
                                    <select x-model="photoshootColorReferenceFilename"
                                            class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs text-white">
                                        <option value="">None (Single Reference Only)</option>
                                        <template x-for="refImg in actualUploadedImages()" :key="'col_' + refImg.filename">
                                            <option :value="refImg.filename" x-text="refImg.original_name + ' (' + refImg.width + 'x' + refImg.height + ')'"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10.5px] font-semibold text-slate-300 mb-1">What is in 1st Reference Photo?</label>
                                    <select x-model="photoshootSourceType"
                                            class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs text-white">
                                        <option value="model_wearing">Model Wearing Outfit (Keep Garment, Swap Model/Pose)</option>
                                        <option value="product_only">Product Only / No Model (Dress Studio Model)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10.5px] font-semibold text-slate-300 mb-1">AI Image Engine</label>
                                    <select x-model="photoshootProvider"
                                            class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs text-white">
                                        <option value="openai">OpenAI ChatGPT (gpt-image-2)</option>
                                        <option value="auto">Auto (OpenAI &rarr; Gemini)</option>
                                        <option value="gemini">Google Gemini (Nano Banana 2)</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[10.5px] font-semibold text-slate-300 mb-1">Quality &amp; Estimated Cost</label>
                                    <select x-model="photoshootQuality"
                                            class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs text-white">
                                        <option value="medium">Medium (~&#8377;4.50/img &bull; ~&#8377;22 for 5 / ~&#8377;31 for 7)</option>
                                        <option value="high">High (~&#8377;15.50/img &bull; Best for intricate embroidery/mirror work)</option>
                                    </select>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="block text-[10.5px] font-semibold text-slate-300">Shots to Generate:</span>
                                    <div class="flex items-center gap-2 text-[10px]">
                                        <button type="button" @click="selectedPhotoshootShots = ['shot_1_hero','shot_2_angle','shot_4_lifestyle','shot_5_closeup','amazon_white_bg']" class="text-amber-300 hover:underline cursor-pointer">4 Core + Amazon</button>
                                        <span class="text-slate-600">&bull;</span>
                                        <button type="button" @click="selectedPhotoshootShots = Object.keys(photoshootShotDefs)" class="text-emerald-300 hover:underline cursor-pointer">All 6 + Amazon</button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 gap-1.5 text-[11px]">
                                    <template x-for="(shotDef, shotKey) in photoshootShotDefs" :key="shotKey">
                                        <label class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-slate-800/80 border border-slate-700/80 cursor-pointer hover:border-amber-400/60">
                                            <input type="checkbox"
                                                   :value="shotKey"
                                                   x-model="selectedPhotoshootShots"
                                                   class="rounded border-slate-600 bg-slate-900 text-amber-400 focus:ring-amber-400">
                                            <span class="text-slate-100 font-medium" x-text="shotDef.label"></span>
                                        </label>
                                    </template>
                                </div>
                            </div>

                            <div>
                                <input type="text" x-model="photoshootCustomPrompt"
                                       placeholder="Optional note (e.g. deep mustard-yellow ochre shade, mirror center flowers)"
                                       class="w-full px-3 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs text-white placeholder:text-slate-400">
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2 pt-0.5">
                                <button type="button"
                                        @click="runPhotoshoot(false)"
                                        :disabled="generatingPhotoshoot || generating || selectedPhotoshootShots.length === 0 || !photoshootReferenceFilename"
                                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-amber-400 hover:bg-amber-300 disabled:opacity-50 text-slate-950 text-xs font-extrabold cursor-pointer transition-colors">
                                    <span x-show="!generatingPhotoshoot">✨ Generate <span x-text="selectedPhotoshootShots.length"></span> AI Image(s)</span>
                                    <span x-show="generatingPhotoshoot" x-cloak x-text="photoshootProgressText || 'Generating...'"></span>
                                </button>
                                <button type="button"
                                        @click="runPhotoshoot(true)"
                                        :disabled="generatingPhotoshoot || generating || selectedPhotoshootShots.length === 0 || !photoshootReferenceFilename"
                                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-slate-950 text-xs font-extrabold cursor-pointer transition-colors">
                                    <span>🚀 Generate Images + Full Listing</span>
                                </button>
                            </div>
                            <p x-show="photoshootError" x-cloak class="text-[11px] text-rose-300 leading-snug" x-text="photoshootError"></p>
                        </div>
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

                    <!-- Toolbar: Tabs + Learn + Export CSV + Save Draft -->
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="inline-flex rounded-lg bg-slate-100 p-1 gap-1">
                                <button type="button" @click="viewTab = 'edit'; $nextTick(() => syncRichEditor(true))"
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
                                <span x-show="editedFields().length > 0" x-cloak
                                      class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-purple-50 border border-purple-200 text-[11px] font-bold text-purple-800"
                                      x-text="'Customized ' + editedFields().length + ' field(s)'"></span>

                                <button type="button"
                                        @click="generate('all')"
                                        :disabled="generating"
                                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 disabled:opacity-50">
                                    Regenerate All
                                </button>

                                <button type="button"
                                        @click="saveLearningExample()"
                                        :disabled="savingExample || generating"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-purple-300 bg-purple-50 hover:bg-purple-100 disabled:opacity-60 text-purple-900 text-xs font-bold">
                                    <span x-show="!savingExample">Learn from My Edits</span>
                                    <span x-show="savingExample" x-cloak>Saving Memory...</span>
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
                                        x-show="generatedCategory === 'jewellery'"
                                        @click="exportCsv('jewellery')"
                                        class="px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-xs font-bold text-amber-900">
                                    Download Jewellery CSV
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

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px] text-slate-600">
                            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" x-model="learnFromEdits" class="rounded border-slate-300 text-purple-600 focus:ring-purple-500">
                                <span>Automatically teach Gemini from my edited Title, Description &amp; fields when saving Draft</span>
                            </label>
                            <span class="text-slate-400">Edits saved here automatically improve future generations in this category.</span>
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

                                            <!-- Visual Rich Text Editor for Description (no raw HTML tags shown) -->
                                            <template x-if="fieldKey === 'description'">
                                                <div class="rounded-lg border border-slate-300 bg-white overflow-hidden focus-within:border-amber-500 focus-within:ring-1 focus-within:ring-amber-500">
                                                    <div class="flex flex-wrap items-center justify-between gap-2 px-2.5 py-1.5 bg-slate-50 border-b border-slate-200 text-xs">
                                                        <div class="flex flex-wrap items-center gap-1">
                                                            <button type="button" @mousedown.prevent="execDescCmd('bold')" class="px-2 py-1 rounded hover:bg-slate-200 font-bold text-slate-800" title="Bold selected text">B</button>
                                                            <button type="button" @mousedown.prevent="execDescCmd('italic')" class="px-2 py-1 rounded hover:bg-slate-200 italic font-serif text-slate-800" title="Italic selected text">I</button>
                                                            <span class="w-px h-4 bg-slate-300 mx-0.5"></span>
                                                            <button type="button" @mousedown.prevent="execDescCmd('insertUnorderedList')" class="px-2 py-1 rounded hover:bg-slate-200 font-medium text-slate-700" title="Bullet list">&bull; List</button>
                                                            <button type="button" @mousedown.prevent="execDescCmd('insertOrderedList')" class="px-2 py-1 rounded hover:bg-slate-200 font-medium text-slate-700" title="Numbered list">1. List</button>
                                                            <span class="w-px h-4 bg-slate-300 mx-0.5"></span>
                                                            <button type="button" @mousedown.prevent="execDescCmd('clearFormat')" class="px-2 py-1 rounded hover:bg-slate-200 text-[11px] text-slate-500" title="Clear formatting">Clear</button>
                                                        </div>
                                                        <span class="text-[10px] text-slate-400">Select text &amp; click B to bold on site</span>
                                                    </div>
                                                    <div x-ref="richDescEditor"
                                                         x-init="$nextTick(() => syncRichEditor(true))"
                                                         contenteditable="true"
                                                         @input="onRichEditorInput($event)"
                                                         @blur="syncRichEditor(true)"
                                                         class="min-h-[170px] max-h-[380px] overflow-y-auto px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none leading-relaxed [&_p]:mb-2 [&_p:last-child]:mb-0 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:mb-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_li]:my-0.5 [&_strong]:font-bold [&_b]:font-bold [&_em]:italic [&_i]:italic"></div>
                                                </div>
                                            </template>

                                            <template x-if="fieldKey.endsWith('_answer')">
                                                <textarea x-model="product[fieldKey]"
                                                          rows="2"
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

                        <!-- 7. Marketplace Fields (Meesho, Flipkart & Amazon) -->
                        <div class="rounded-xl border border-pink-200 bg-white shadow-xs p-5 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-pink-100 pb-2.5">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900" x-text="activeMarketplaceSection().title"></h3>
                                    <p class="text-[11px] text-slate-500 mt-0.5">Saved automatically into product attributes for one-click Meesho (.xlsx), Flipkart (.xls) &amp; Amazon feeds.</p>
                                </div>
                                <button type="button"
                                        @click="generate('marketplace')"
                                        :disabled="generating"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-pink-200 bg-pink-50 hover:bg-pink-100 text-pink-800 text-[11px] font-semibold disabled:opacity-50">
                                    Regenerate Section
                                </button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <template x-for="mktKey in activeMarketplaceSection().fields" :key="mktKey">
                                    <div :class="['marketplace_keywords', 'marketplace_key_features', 'package_contents'].includes(mktKey) ? 'sm:col-span-2' : ''">
                                        <div class="flex items-center justify-between gap-2 mb-1">
                                            <label class="block text-xs font-semibold text-slate-700" x-text="activeMarketplaceSection().labels[mktKey] || formatFieldLabel(mktKey)"></label>
                                            <span class="text-[10px] font-mono text-slate-400" x-text="mktKey"></span>
                                        </div>

                                        <template x-if="['marketplace_keywords', 'marketplace_key_features'].includes(mktKey)">
                                            <textarea x-model="marketplace[mktKey]"
                                                      rows="2"
                                                      class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs sm:text-sm text-slate-900 focus:outline-none focus:border-amber-500"></textarea>
                                        </template>

                                        <template x-if="!['marketplace_keywords', 'marketplace_key_features'].includes(mktKey)">
                                            <input type="text"
                                                   x-model="marketplace[mktKey]"
                                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm text-slate-900 focus:outline-none focus:border-amber-500">
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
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

@include('admin.catalog.partials.rich-description-helpers')
<script>
function aiProductGenerator() {
    const sectionsMap = {
        women_clothing: @js($womenSections),
        bedsheets: @js($bedsheetSections),
        jewellery: @js($jewellerySections),
    };
    const marketplaceSectionMap = {
        women_clothing: @js($womenMarketplaceSection),
        bedsheets: @js($bedsheetMarketplaceSection),
        jewellery: @js($jewelleryMarketplaceSection),
    };
    const headersMap = {
        women_clothing: @js($womenHeaders),
        bedsheets: @js($bedsheetHeaders),
        jewellery: @js($jewelleryHeaders),
    };
    const slugsMap = {
        women_clothing: @js($womenSlugs),
        bedsheets: @js($bedsheetSlugs),
        jewellery: @js($jewellerySlugs),
    };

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
        amazonImages: [],
        photoshootShotDefs: @js($photoshootShots ?? []),
        selectedPhotoshootShots: ['shot_1_hero', 'shot_2_angle', 'shot_4_lifestyle', 'shot_5_closeup', 'amazon_white_bg'],
        photoshootReferenceFilename: '',
        photoshootColorReferenceFilename: '',
        photoshootSourceType: 'model_wearing',
        photoshootProvider: 'openai',
        photoshootQuality: 'medium',
        photoshootCustomPrompt: '',
        generatingPhotoshoot: false,
        photoshootProgressText: '',
        photoshootError: '',
        uploadingImages: false,
        generating: false,
        regeneratingSection: 'all',
        savingDraft: false,
        savingExample: false,
        learnFromEdits: true,
        showMemoryPanel: false,
        learningCounts: @js($learningCounts ?? ['women_clothing' => 0, 'bedsheets' => 0, 'jewellery' => 0]),
        learningExamples: @js($learningExamples ?? []),
        hasGenerated: false,
        viewTab: 'edit',
        errorMessage: '',
        statusMessage: '',
        product: {},
        marketplace: {},
        initialAiProduct: null,

        actualUploadedImages() {
            const actual = (this.images || []).filter((i) => i.is_actual);
            return actual.length > 0 ? actual : (this.images || []);
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        activeCategorySlugOptions() {
            return slugsMap[this.category] || slugsMap.women_clothing;
        },

        activeSections() {
            return sectionsMap[this.generatedCategory] || sectionsMap.women_clothing;
        },

        activeMarketplaceSection() {
            return marketplaceSectionMap[this.generatedCategory] || marketplaceSectionMap.women_clothing;
        },

        activeHeaderCount() {
            return (headersMap[this.generatedCategory] || headersMap.women_clothing).length;
        },

        activeLearningCount() {
            return Number(this.learningCounts?.[this.category] ?? 0);
        },

        filteredLearningExamples() {
            return (this.learningExamples || []).filter((ex) => ex.category === this.category);
        },

        editedFields() {
            if (!this.initialAiProduct || !this.product) return [];
            const changed = [];
            Object.keys(this.product).forEach((k) => {
                const a = String(this.initialAiProduct[k] ?? '').trim();
                const b = String(this.product[k] ?? '').trim();
                if (a !== b) changed.push(k);
            });
            return changed;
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
            return window.DhansreeRichEditor
                ? window.DhansreeRichEditor.normalizeHtml(raw)
                : String(raw || '');
        },

        syncRichEditor(force = false) {
            const el = this.$refs.richDescEditor;
            if (!el || !window.DhansreeRichEditor) return;
            if (!force && document.activeElement === el) return;
            const formatted = window.DhansreeRichEditor.normalizeHtml(this.product.description || '');
            if (el.innerHTML !== formatted) {
                el.innerHTML = formatted;
            }
        },

        onRichEditorInput(event) {
            if (!window.DhansreeRichEditor) return;
            this.product.description = window.DhansreeRichEditor.normalizeHtml(event.target.innerHTML);
        },

        execDescCmd(command) {
            const el = this.$refs.richDescEditor;
            if (!el || !window.DhansreeRichEditor) return;
            window.DhansreeRichEditor.applyCommand(el, command, (normalized) => {
                this.product.description = normalized;
            });
        },

        formattedJson() {
            return JSON.stringify({
                success: true,
                category: this.generatedCategory,
                product: this.product,
                marketplace: this.marketplace,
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

            if (this.images.length + files.length > 15) {
                this.errorMessage = 'You can have up to 15 images per product batch.';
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
                const uploaded = (data.images || []).map((img) => ({ ...img, is_actual: true }));
                this.images = this.images.concat(uploaded);
                if (!this.photoshootReferenceFilename && uploaded.length > 0) {
                    this.photoshootReferenceFilename = uploaded[0].filename;
                }
                const allActual = this.actualUploadedImages();
                if (!this.photoshootColorReferenceFilename && allActual.length > 1) {
                    const second = allActual.find((x) => x.filename !== this.photoshootReferenceFilename);
                    if (second) {
                        this.photoshootColorReferenceFilename = second.filename;
                    }
                }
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
            if (this.photoshootReferenceFilename === target.filename) {
                const refs = this.actualUploadedImages();
                this.photoshootReferenceFilename = refs.length > 0 ? refs[0].filename : '';
            }
            if (this.photoshootColorReferenceFilename === target.filename) {
                this.photoshootColorReferenceFilename = '';
            }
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

        async removeAmazonImage(index) {
            const target = this.amazonImages[index];
            if (!target) return;
            this.amazonImages.splice(index, 1);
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

        async requestSingleShot(shotType, refFilename = null) {
            const sourceFilename = refFilename || this.photoshootReferenceFilename || (this.actualUploadedImages()[0]?.filename || '');
            if (!sourceFilename) {
                throw new Error('Please upload a reference photo first.');
            }
            const res = await fetch('{{ route('admin.ai-generator.generate-image') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                },
                body: JSON.stringify({
                    batch_token: this.batchToken,
                    source_filename: sourceFilename,
                    color_reference_filename: (this.photoshootColorReferenceFilename && this.photoshootColorReferenceFilename !== sourceFilename)
                        ? this.photoshootColorReferenceFilename
                        : null,
                    category: this.category,
                    shot_type: shotType,
                    source_type: this.photoshootSourceType,
                    provider: this.photoshootProvider,
                    quality: this.photoshootQuality,
                    custom_prompt: this.photoshootCustomPrompt,
                    product_hint: this.supplierDescription ? this.supplierDescription.slice(0, 450) : '',
                }),
            });
            const data = await res.json();
            if (!res.ok || !data.success || !data.image) {
                throw new Error(data.message || `Failed generating ${shotType}`);
            }
            return data.image;
        },

        async runPhotoshoot(alsoGenerateListing = false) {
            if (this.generatingPhotoshoot || !this.photoshootReferenceFilename) return;
            const orderedShots = ['shot_1_hero', 'shot_2_angle', 'shot_3_movement', 'shot_4_lifestyle', 'shot_5_closeup', 'shot_6_fabric', 'amazon_white_bg']
                .filter((s) => this.selectedPhotoshootShots.includes(s));
            if (orderedShots.length === 0) return;

            this.generatingPhotoshoot = true;
            this.photoshootError = '';
            this.errorMessage = '';
            this.statusMessage = '';

            let createdCatalog = 0;
            let createdAmazon = 0;
            const generatedStorefront = [];

            try {
                for (let i = 0; i < orderedShots.length; i++) {
                    const shotKey = orderedShots[i];
                    const def = this.photoshootShotDefs[shotKey] || { label: shotKey };
                    this.photoshootProgressText = `Generating ${i + 1}/${orderedShots.length}: ${def.badge || shotKey}...`;
                    const img = await this.requestSingleShot(shotKey);
                    if (img.is_amazon) {
                        this.amazonImages = [img, ...this.amazonImages.filter((x) => x.shot_type !== shotKey)];
                        createdAmazon++;
                    } else {
                        // Keep order: shot_1..4 first, keeping user's real Actual Photo at the end as proof!
                        this.images = this.images.filter((x) => x.shot_type !== shotKey);
                        generatedStorefront.push(img);
                        createdCatalog++;
                    }
                }

                if (generatedStorefront.length > 0) {
                    const actualImgs = this.images.filter((x) => x.is_actual);
                    const otherAiImgs = this.images.filter((x) => !x.is_actual);
                    this.images = [...generatedStorefront, ...otherAiImgs, ...actualImgs].slice(0, 15);
                }

                this.statusMessage = `Generated ${createdCatalog} AI catalog pose(s)` + (createdAmazon > 0 ? ` + ${createdAmazon} Amazon Pure White-BG main image` : '') + '. Review each photo below or regenerate any pose!';
            } catch (e) {
                this.photoshootError = e.message || 'Failed generating AI photoshoot image.';
            } finally {
                this.generatingPhotoshoot = false;
                this.photoshootProgressText = '';
            }

            if (alsoGenerateListing && !this.photoshootError) {
                await this.generate('all');
            }
        },

        async regenerateCatalogShot(idx) {
            const target = this.images[idx];
            if (!target || !target.shot_type || this.generatingPhotoshoot) return;
            this.generatingPhotoshoot = true;
            this.photoshootError = '';
            this.photoshootProgressText = `Regenerating ${target.badge || target.shot_type}...`;
            try {
                const fresh = await this.requestSingleShot(target.shot_type);
                this.images.splice(idx, 1, fresh);
                this.statusMessage = `Regenerated ${fresh.badge || fresh.shot_type} cleanly.`;
            } catch (e) {
                this.photoshootError = e.message || 'Regeneration failed.';
            } finally {
                this.generatingPhotoshoot = false;
                this.photoshootProgressText = '';
            }
        },

        async regenerateAmazonShot(aIdx) {
            const target = this.amazonImages[aIdx];
            if (!target || this.generatingPhotoshoot) return;
            this.generatingPhotoshoot = true;
            this.photoshootError = '';
            this.photoshootProgressText = 'Regenerating Amazon White-BG...';
            try {
                const fresh = await this.requestSingleShot('amazon_white_bg');
                this.amazonImages.splice(aIdx, 1, fresh);
                this.statusMessage = 'Regenerated Amazon Pure White-BG main image.';
            } catch (e) {
                this.photoshootError = e.message || 'Regeneration failed.';
            } finally {
                this.generatingPhotoshoot = false;
                this.photoshootProgressText = '';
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
                if (section === 'all') {
                    this.marketplace = data.marketplace || {};
                    this.initialAiProduct = JSON.parse(JSON.stringify(data.product));
                } else if (section === 'marketplace' && data.marketplace) {
                    this.marketplace = data.marketplace;
                }
                this.hasGenerated = true;
                this.$nextTick(() => this.syncRichEditor(true));

                const learnedNote = Number(data.learned_examples_count || 0) > 0
                    ? ` Applied ${data.learned_examples_count} learned style example(s).`
                    : '';
                this.statusMessage = section === 'all'
                    ? `Generated ${this.activeHeaderCount()} catalog fields + ${Object.keys(this.marketplace || {}).length} marketplace fields using ${data.model}.${learnedNote} Review & edit before saving or exporting.`
                    : `Regenerated '${section}' section while keeping your other edits intact.`;
            } catch (e) {
                this.errorMessage = 'Request failed or timed out while contacting the server.';
            } finally {
                this.generating = false;
            }
        },

        async saveLearningExample() {
            this.errorMessage = '';
            this.statusMessage = '';
            this.savingExample = true;

            try {
                const res = await fetch('{{ route('admin.ai-generator.learning.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({
                        category: this.generatedCategory,
                        product: this.product,
                        initial_product: this.initialAiProduct,
                        supplier_description: this.supplierDescription,
                        optional: this.optional,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.errorMessage = data.message || 'Failed to save learning example.';
                    return;
                }
                this.learningCounts = data.counts || this.learningCounts;
                this.learningExamples = data.examples || this.learningExamples;
                this.initialAiProduct = JSON.parse(JSON.stringify(this.product));
                this.statusMessage = data.message;
            } catch (e) {
                this.errorMessage = 'Network error while saving learning example.';
            } finally {
                this.savingExample = false;
            }
        },

        async togglePinExample(id) {
            try {
                const url = '{{ url('/admin/catalog/ai-product-generator/learning-examples') }}/' + encodeURIComponent(id) + '/toggle-pin';
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    this.learningCounts = data.counts || this.learningCounts;
                    this.learningExamples = data.examples || this.learningExamples;
                }
            } catch (e) {
                // Ignore transient errors
            }
        },

        async deleteLearningExample(id) {
            try {
                const url = '{{ url('/admin/catalog/ai-product-generator/learning-examples') }}/' + encodeURIComponent(id);
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    this.learningCounts = data.counts || this.learningCounts;
                    this.learningExamples = data.examples || this.learningExamples;
                    this.statusMessage = data.message || 'Removed example from AI learning memory.';
                }
            } catch (e) {
                // Ignore transient errors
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
                        marketplace: this.marketplace,
                        initial_product: this.initialAiProduct,
                        supplier_description: this.supplierDescription,
                        learn_from_edits: this.learnFromEdits,
                        optional: this.optional,
                        batch_token: this.batchToken,
                        image_order: this.images.map((i) => i.filename),
                        actual_image_filenames: this.images.filter((i) => Boolean(i.is_actual)).map((i) => i.filename),
                        amazon_image_filenames: this.amazonImages.map((i) => i.filename),
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.errorMessage = data.message || 'Could not save Draft Product.';
                    return;
                }

                if (data.learning_counts) this.learningCounts = data.learning_counts;
                if (data.learning_examples) this.learningExamples = data.learning_examples;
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
