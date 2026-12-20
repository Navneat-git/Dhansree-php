<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\AiListingLearningExample;
use App\Models\Category;
use App\Models\FaqEntry;
use App\Models\Product;
use App\Models\ProductContent;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Services\Catalog\AiProductLearningService;
use App\Services\Catalog\AiProductSchemaRegistry;
use App\Services\Catalog\AmazonMainImageAiService;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Catalog\GeminiProductListingService;
use App\Services\Catalog\OpenAiProductListingService;
use App\Services\Catalog\ProductImageService;
use App\Services\Catalog\ProductService;
use App\Services\Catalog\ProductVariantService;
use App\Services\Catalog\SlugService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AdminAiProductGeneratorController extends Controller
{
    private const MAX_IMAGES_PER_BATCH = 15;
    private const MAX_IMAGE_KB = 5120; // 5 MB

    public function __construct(
        private readonly GeminiProductListingService $geminiService,
        private readonly OpenAiProductListingService $openAiService,
        private readonly AiProductLearningService $learningService,
        private readonly CategoryTreeService $categoryTreeService,
        private readonly ProductService $productService,
        private readonly ProductVariantService $variantService,
        private readonly ProductImageService $imageService,
    ) {}

    /**
     * Display the AI Product Listing Generator studio.
     */
    public function index(Request $request): View
    {
        $this->cleanupStaleTempBatches();

        $store = StoreSettings::current();
        $batchToken = (string) Str::uuid();
        $provider = $this->activeProvider();
        $isOpenAi = $provider === 'openai';

        return view('admin.catalog.ai-generator.index', [
            'batchToken' => $batchToken,
            'activeProvider' => $provider,
            'providerLabel' => $isOpenAi ? 'OpenAI' : 'Google Gemini',
            'apiKeyEnvName' => $isOpenAi ? 'OPENAI_API_KEY' : 'GEMINI_API_KEY',
            'configuredModel' => $isOpenAi
                ? $this->openAiService->configuredModel()
                : $this->geminiService->configuredModel(),
            'configuredTimeout' => $isOpenAi
                ? $this->openAiService->configuredTimeout()
                : $this->geminiService->configuredTimeout(),
            'hasApiKey' => $isOpenAi
                ? trim((string) config('services.openai.api_key', '')) !== ''
                : $this->geminiService->hasApiKey(),
            'hasOpenAiImageKey' => trim((string) config('services.openai.api_key', '')) !== '',
            'photoshootShots' => AmazonMainImageAiService::catalogShotDefinitions(),
            'categoryOptions' => $this->categoryTreeService->toCategoryOptions(),
            'womenSlugs' => AiProductSchemaRegistry::allowedCategorySlugs(AiProductSchemaRegistry::CATEGORY_WOMEN),
            'bedsheetSlugs' => AiProductSchemaRegistry::allowedCategorySlugs(AiProductSchemaRegistry::CATEGORY_BEDSHEETS),
            'jewellerySlugs' => AiProductSchemaRegistry::allowedCategorySlugs(AiProductSchemaRegistry::CATEGORY_JEWELLERY),
            'womenSections' => AiProductSchemaRegistry::sectionGroups(AiProductSchemaRegistry::CATEGORY_WOMEN),
            'bedsheetSections' => AiProductSchemaRegistry::sectionGroups(AiProductSchemaRegistry::CATEGORY_BEDSHEETS),
            'jewellerySections' => AiProductSchemaRegistry::sectionGroups(AiProductSchemaRegistry::CATEGORY_JEWELLERY),
            'womenMarketplaceSection' => AiProductSchemaRegistry::marketplaceSectionConfig(AiProductSchemaRegistry::CATEGORY_WOMEN),
            'bedsheetMarketplaceSection' => AiProductSchemaRegistry::marketplaceSectionConfig(AiProductSchemaRegistry::CATEGORY_BEDSHEETS),
            'jewelleryMarketplaceSection' => AiProductSchemaRegistry::marketplaceSectionConfig(AiProductSchemaRegistry::CATEGORY_JEWELLERY),
            'womenHeaders' => AiProductSchemaRegistry::csvHeaders(AiProductSchemaRegistry::CATEGORY_WOMEN),
            'bedsheetHeaders' => AiProductSchemaRegistry::csvHeaders(AiProductSchemaRegistry::CATEGORY_BEDSHEETS),
            'jewelleryHeaders' => AiProductSchemaRegistry::csvHeaders(AiProductSchemaRegistry::CATEGORY_JEWELLERY),
            'defaultGstRateBps' => $store->default_gst_rate_bps ?? 500,
            'learningCounts' => $this->learningService->countsByCategory(),
            'learningExamples' => $this->learningService->listExamplesForAdmin(),
        ]);
    }

    /**
     * Stage multiple uploaded images securely for preview, reordering, OpenAI vision input, and Draft saving.
     */
    public function stageImages(Request $request): JsonResponse
    {
        $request->validate([
            'batch_token' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'images' => ['required', 'array', 'min:1', 'max:' . self::MAX_IMAGES_PER_BATCH],
            'images.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . self::MAX_IMAGE_KB],
        ]);

        $adminId = (int) ($request->attributes->get('admin_user')?->id ?? auth('admin')->id());
        $batchToken = (string) $request->input('batch_token');
        $dir = $this->batchDirectory($adminId, $batchToken);

        $existingCount = is_dir($dir) ? count($this->listBatchFiles($dir)) : 0;
        $incomingFiles = array_values(array_filter((array) $request->file('images')));

        if ($existingCount + count($incomingFiles) > self::MAX_IMAGES_PER_BATCH) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum ' . self::MAX_IMAGES_PER_BATCH . ' images allowed per product batch.',
            ], 422);
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $staged = [];
        foreach ($incomingFiles as $file) {
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'One of the uploaded files is invalid or corrupted.',
                ], 422);
            }

            $info = @getimagesize($file->getRealPath());
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return response()->json([
                    'success' => false,
                    'message' => "File '{$file->getClientOriginalName()}' is not a valid JPG, PNG, or WEBP image.",
                ], 422);
            }

            $ext = match ($info[2]) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_WEBP => 'webp',
            };
            $storedName = (string) Str::uuid() . '.' . $ext;
            $file->move($dir, $storedName);

            $fullPath = $dir . DIRECTORY_SEPARATOR . $storedName;
            $staged[] = [
                'filename' => $storedName,
                'original_name' => Str::limit($file->getClientOriginalName(), 80),
                'width' => (int) $info[0],
                'height' => (int) $info[1],
                'size_kb' => round((filesize($fullPath) ?: 0) / 1024, 1),
                'url' => route('admin.ai-generator.images.show', ['batchToken' => $batchToken, 'filename' => $storedName]),
            ];
        }

        return response()->json([
            'success' => true,
            'images' => $staged,
        ]);
    }

    /**
     * Serve staged temporary image strictly to the owning authenticated admin.
     */
    public function previewStagedImage(Request $request, string $batchToken, string $filename): BinaryFileResponse
    {
        $path = $this->resolveStagedFilePath($request, $batchToken, $filename);
        if (!$path || !is_file($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Delete a single staged image from the temporary batch.
     */
    public function deleteStagedImage(Request $request, string $batchToken, string $filename): JsonResponse
    {
        $path = $this->resolveStagedFilePath($request, $batchToken, $filename);
        if ($path && is_file($path)) {
            @unlink($path);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Generate one AI catalog pose or Amazon Pure White-BG image from a staged reference photo.
     */
    public function generatePhotoshootImage(Request $request, AmazonMainImageAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'batch_token' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'source_filename' => ['required', 'string', 'regex:/^[A-Za-z0-9._-]+$/'],
            'color_reference_filename' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._-]+$/'],
            'category' => ['required', 'string'],
            'shot_type' => ['required', 'string', 'in:shot_1_hero,shot_2_angle,shot_3_movement,shot_3_lifestyle,shot_4_lifestyle,shot_4_closeup,shot_5_closeup,shot_6_fabric,amazon_white_bg'],
            'source_type' => ['nullable', 'string', 'in:model_wearing,product_only'],
            'provider' => ['nullable', 'string', 'in:openai,gemini,auto'],
            'quality' => ['nullable', 'string', 'in:low,medium,high'],
            'custom_prompt' => ['nullable', 'string', 'max:600'],
            'product_hint' => ['nullable', 'string', 'max:500'],
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $adminId = (int) ($request->attributes->get('admin_user')?->id ?? auth('admin')->id());
        $batchToken = (string) $validated['batch_token'];
        $sourceFilename = (string) $validated['source_filename'];
        $sourcePath = $this->resolveStagedFilePath($request, $batchToken, $sourceFilename);
        if (!$sourcePath || !is_file($sourcePath)) {
            return response()->json([
                'success' => false,
                'message' => 'Reference image not found in staging batch. Please upload a reference photo first.',
            ], 422);
        }

        $rawBytes = @file_get_contents($sourcePath);
        if ($rawBytes === false || $rawBytes === '') {
            return response()->json([
                'success' => false,
                'message' => 'Unable to read staged reference image.',
            ], 422);
        }

        $rawColorRefBytes = null;
        $colorRefFilename = trim((string) ($validated['color_reference_filename'] ?? ''));
        if ($colorRefFilename !== '' && $colorRefFilename !== $sourceFilename) {
            $colorRefPath = $this->resolveStagedFilePath($request, $batchToken, $colorRefFilename);
            if ($colorRefPath && is_file($colorRefPath)) {
                $bytes = @file_get_contents($colorRefPath);
                if ($bytes !== false && $bytes !== '') {
                    $rawColorRefBytes = $bytes;
                }
            }
        }

        try {
            $res = $aiService->generateCatalogShotFromBytes(
                rawSourceBytes: $rawBytes,
                category: (string) $validated['category'],
                shotType: (string) $validated['shot_type'],
                sourceType: (string) ($validated['source_type'] ?? 'model_wearing'),
                provider: (string) ($validated['provider'] ?? 'openai'),
                quality: (string) ($validated['quality'] ?? 'medium'),
                customPrompt: (string) ($validated['custom_prompt'] ?? ''),
                productHint: (string) ($validated['product_hint'] ?? ''),
                rawColorRefBytes: $rawColorRefBytes
            );

            $dir = $this->batchDirectory($adminId, $batchToken);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            $storedName = $validated['shot_type'] . '_' . (string) Str::uuid() . '.jpg';
            $destPath = $dir . DIRECTORY_SEPARATOR . $storedName;
            file_put_contents($destPath, $res['bytes']);

            $shotDefs = AmazonMainImageAiService::catalogShotDefinitions();
            $shotDef = $shotDefs[$validated['shot_type']] ?? ['label' => $validated['shot_type'], 'badge' => 'AI Shot', 'is_amazon' => false];

            return response()->json([
                'success' => true,
                'image' => [
                    'filename' => $storedName,
                    'original_name' => $shotDef['label'],
                    'badge' => $shotDef['badge'],
                    'shot_type' => $validated['shot_type'],
                    'is_amazon' => (bool) $res['is_amazon'],
                    'is_actual' => false,
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'size_kb' => round(strlen($res['bytes']) / 1024, 1),
                    'provider' => $res['provider'],
                    'model' => $res['model'],
                    'url' => route('admin.ai-generator.images.show', [
                        'batchToken' => $batchToken,
                        'filename' => $storedName,
                    ]),
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('AI photoshoot image generation failed', [
                'shot_type' => $validated['shot_type'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Generate structured product content via OpenAI Responses API.
     */
    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string'],
            'supplier_description' => ['nullable', 'string', 'max:15000'],
            'batch_token' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'image_order' => ['nullable', 'array', 'max:' . self::MAX_IMAGES_PER_BATCH],
            'image_order.*' => ['string', 'regex:/^[A-Za-z0-9._-]+$/'],
            'target_section' => ['nullable', 'string', 'in:all,basic,description,seo,options,specs,faqs,marketplace'],
            'existing_draft' => ['nullable', 'array'],
            'optional' => ['nullable', 'array'],
            'optional.selling_price' => ['nullable', 'string', 'max:32'],
            'optional.mrp' => ['nullable', 'string', 'max:32'],
            'optional.colours' => ['nullable', 'string', 'max:250'],
            'optional.sizes' => ['nullable', 'string', 'max:250'],
            'optional.weight_grams' => ['nullable', 'string', 'max:32'],
            'optional.hsn_code' => ['nullable', 'string', 'max:16'],
            'optional.gst_rate' => ['nullable', 'string', 'max:16'],
            'optional.category_slug' => ['nullable', 'string', 'max:100'],
            'optional.sku' => ['nullable', 'string', 'max:64'],
            'images' => ['nullable', 'array', 'max:' . self::MAX_IMAGES_PER_BATCH],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:' . self::MAX_IMAGE_KB],
        ]);

        try {
            $category = AiProductSchemaRegistry::normalizeCategory($validated['category']);
            $adminId = (int) ($request->attributes->get('admin_user')?->id ?? auth('admin')->id());
            $batchToken = $validated['batch_token'] ?? '';
            $imageOrder = $validated['image_order'] ?? [];

            $visionInputs = [];
            if ($batchToken !== '' && !empty($imageOrder)) {
                $visionInputs = $this->loadStagedVisionInputs($adminId, $batchToken, $imageOrder);
            }

            if ($request->hasFile('images')) {
                foreach ((array) $request->file('images') as $directFile) {
                    if ($directFile instanceof UploadedFile && $directFile->isValid()) {
                        $visionInputs[] = $this->encodeFileForVision($directFile->getRealPath());
                    }
                }
            }

            $provider = $this->activeProvider();
            $service = $provider === 'openai' ? $this->openAiService : $this->geminiService;
            $execLimit = $provider === 'openai'
                ? $this->openAiService->configuredTimeout()
                : $this->geminiService->configuredTimeout();
            if (function_exists('set_time_limit')) {
                @set_time_limit($execLimit + 15);
            }

            $result = $service->generateListing(
                category: $category,
                supplierDescription: (string) ($validated['supplier_description'] ?? ''),
                optionalDetails: (array) ($validated['optional'] ?? []),
                imageInputs: $visionInputs,
                targetSection: (string) ($validated['target_section'] ?? 'all'),
                existingDraft: (array) ($validated['existing_draft'] ?? [])
            );

            return response()->json([
                'success' => true,
                'provider' => $provider,
                'category' => $result['category'],
                'model' => $result['model'],
                'learned_examples_count' => $result['learned_examples_count'] ?? 0,
                'product' => $result['product'],
                'marketplace' => $result['marketplace'] ?? [],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 502);
        } catch (Throwable $e) {
            Log::error('AI Product Generator unexpected failure', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred while generating product content.',
            ], 500);
        }
    }

    /**
     * Export the reviewed product strictly in the selected category's CSV format.
     */
    public function exportCsv(Request $request): StreamedResponse|JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string'],
            'product' => ['required', 'array'],
        ]);

        try {
            $category = AiProductSchemaRegistry::normalizeCategory($validated['category']);
            $csvBytes = AiProductSchemaRegistry::buildCsvExport($category, $validated['product']);
            $slugPart = AiProductSchemaRegistry::normalizeSlug((string) ($validated['product']['slug'] ?? $validated['product']['name'] ?? 'product'));
            if ($slugPart === '') {
                $slugPart = 'product';
            }
            $prefix = match ($category) {
                AiProductSchemaRegistry::CATEGORY_WOMEN => 'dhansree-women-clothing',
                AiProductSchemaRegistry::CATEGORY_JEWELLERY => 'dhansree-jewellery',
                default => 'dhansree-bedsheet',
            };
            $filename = "{$prefix}-{$slugPart}.csv";

            return response()->streamDownload(function () use ($csvBytes) {
                echo $csvBytes;
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Save approved AI product fields + staged images cleanly as a DRAFT product in Dhansree catalog.
     */
    public function saveDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string'],
            'product' => ['required', 'array'],
            'marketplace' => ['nullable', 'array'],
            'initial_product' => ['nullable', 'array'],
            'supplier_description' => ['nullable', 'string', 'max:15000'],
            'learn_from_edits' => ['nullable', 'boolean'],
            'optional' => ['nullable', 'array'],
            'optional.selling_price' => ['nullable', 'numeric', 'min:0'],
            'optional.mrp' => ['nullable', 'numeric', 'min:0'],
            'optional.sku' => ['nullable', 'string', 'max:64'],
            'batch_token' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'image_order' => ['nullable', 'array', 'max:' . self::MAX_IMAGES_PER_BATCH],
            'image_order.*' => ['string', 'regex:/^[A-Za-z0-9._-]+$/'],
            'amazon_image_filenames' => ['nullable', 'array', 'max:5'],
            'amazon_image_filenames.*' => ['string', 'regex:/^[A-Za-z0-9._-]+$/'],
            'actual_image_filenames' => ['nullable', 'array', 'max:' . self::MAX_IMAGES_PER_BATCH],
            'actual_image_filenames.*' => ['string', 'regex:/^[A-Za-z0-9._-]+$/'],
        ]);

        $adminUser = $request->attributes->get('admin_user');
        $adminId = (int) ($adminUser?->id ?? auth('admin')->id());

        try {
            $category = AiProductSchemaRegistry::normalizeCategory($validated['category']);
            $normalized = AiProductSchemaRegistry::validateAndNormalizeProduct($category, $validated['product']);
            $normalizedMarketplace = AiProductSchemaRegistry::validateAndNormalizeMarketplaceFields(
                $category,
                is_array($validated['marketplace'] ?? null) ? $validated['marketplace'] : []
            );

            if ($normalized['name'] === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Product Name cannot be empty before saving as Draft.',
                ], 422);
            }

            $optional = (array) ($validated['optional'] ?? []);
            $sellingPrice = isset($optional['selling_price']) && $optional['selling_price'] !== ''
                ? (float) $optional['selling_price']
                : 0.0;
            $mrp = isset($optional['mrp']) && $optional['mrp'] !== ''
                ? (float) $optional['mrp']
                : $sellingPrice;

            if ($mrp < $sellingPrice) {
                $mrp = $sellingPrice;
            }

            $categoryModel = $this->resolveStoreCategory($category, $normalized['category_slug']);

            $product = DB::transaction(function () use ($category, $normalized, $normalizedMarketplace, $categoryModel, $sellingPrice, $mrp, $optional, $adminId, $request) {
                $sku = strtoupper(trim((string) ($optional['sku'] ?? '')));
                $desiredSlug = $normalized['slug'] !== '' ? $normalized['slug'] : SlugService::slugify($normalized['name']);
                $uniqueSlug = $this->ensureUniqueSlug($desiredSlug);

                $created = $this->productService->create([
                    'name' => $normalized['name'],
                    'slug' => $uniqueSlug,
                    'category_id' => $categoryModel?->id,
                    'card_shape' => $normalized['card_shape'],
                    'sku' => $sku !== '' ? $sku : null,
                    'price_rupees' => $sellingPrice,
                    'mrp_rupees' => $mrp,
                    'weight_grams' => $normalized['estimated_weight_grams'] !== ''
                        ? (int) $normalized['estimated_weight_grams']
                        : ($category === AiProductSchemaRegistry::CATEGORY_JEWELLERY ? 100 : 250),
                    'hsn_code' => $normalized['hsn_code'] !== ''
                        ? $normalized['hsn_code']
                        : ($category === AiProductSchemaRegistry::CATEGORY_JEWELLERY ? '7117' : null),
                    'gst_rate_bps' => $normalized['gst_rate_bps'] !== ''
                        ? (int) $normalized['gst_rate_bps']
                        : ($category === AiProductSchemaRegistry::CATEGORY_JEWELLERY ? 300 : null),
                    'brand' => $normalized['brand'] !== '' ? $normalized['brand'] : 'Dhansree',
                    'short_description' => $normalized['short_description'],
                    'description' => AiProductSchemaRegistry::sanitizeDescriptionHtml($normalized['description']),
                    'seo_title' => $normalized['seo_title'] !== '' ? $normalized['seo_title'] : null,
                    'seo_description' => $normalized['seo_description'] !== '' ? $normalized['seo_description'] : null,
                ], $adminId ?: null, $request);

                // Ensure SEO fields persisted (create() stores seo_title & seo_description too, enforce clean sync)
                $created->update([
                    'status' => ProductStatus::DRAFT,
                    'seo_title' => $normalized['seo_title'] !== '' ? Str::limit($normalized['seo_title'], 120, '') : null,
                    'seo_description' => $normalized['seo_description'] !== '' ? Str::limit($normalized['seo_description'], 320, '') : null,
                ]);

                // Map Specifications + Meesho/Flipkart/Amazon Marketplace Fields -> ProductAttribute rows
                $attributes = [];
                foreach (AiProductSchemaRegistry::specLabelMap($category) as $specKey => $label) {
                    $val = trim($normalized[$specKey] ?? '');
                    if ($val !== '') {
                        $attributes[] = ['label' => $label, 'value' => $val];
                    }
                }
                foreach (AiProductSchemaRegistry::marketplaceAttributeLabelMap($category) as $mktKey => $label) {
                    $val = trim($normalizedMarketplace[$mktKey] ?? '');
                    if ($val !== '') {
                        $attributes[] = ['label' => $label, 'value' => $val];
                    }
                }
                if (!empty($attributes)) {
                    $this->productService->setAttributes($created, $attributes, $adminId ?: null, $request);
                }

                // Map Options -> ProductOption / ProductOptionValue
                $optionsInput = [];
                $primaryOptKey = $category === AiProductSchemaRegistry::CATEGORY_BEDSHEETS ? 'design_options' : 'color_options';
                $primaryOptName = $category === AiProductSchemaRegistry::CATEGORY_BEDSHEETS ? 'Design' : 'Color';
                $primaryVals = array_values(array_filter(array_map('trim', explode(',', $normalized[$primaryOptKey] ?? ''))));
                if (!empty($primaryVals)) {
                    $optionsInput[] = ['name' => $primaryOptName, 'values' => $primaryVals];
                }
                $sizeVals = array_values(array_filter(array_map('trim', explode(',', $normalized['size_options'] ?? ''))));
                if (!empty($sizeVals)) {
                    $optionsInput[] = ['name' => 'Size', 'values' => $sizeVals];
                }
                if (!empty($optionsInput)) {
                    $this->variantService->syncOptions($created, $optionsInput, $adminId ?: null, $request);
                }

                // Map FAQs -> ProductContent CUSTOM + FaqEntry rows
                $faqPairs = [];
                foreach ([1, 2, 3] as $idx) {
                    $q = trim($normalized["faq_{$idx}_question"] ?? '');
                    $a = trim($normalized["faq_{$idx}_answer"] ?? '');
                    if ($q !== '' && $a !== '') {
                        $faqPairs[] = ['question' => $q, 'answer' => $a];
                    }
                }
                if (!empty($faqPairs)) {
                    ProductContent::updateOrCreate(
                        ['product_id' => $created->id],
                        ['faq_mode' => 'CUSTOM']
                    );
                    foreach ($faqPairs as $pos => $pair) {
                        FaqEntry::create([
                            'product_id' => $created->id,
                            'group_id' => null,
                            'question' => Str::limit($pair['question'], 197, '...'),
                            'answer' => $pair['answer'],
                            'position' => $pos,
                            'is_visible' => true,
                        ]);
                    }
                }

                return $created;
            });

            // Attach staged product images in order (index 0 automatically becomes Primary position=0)
            $batchToken = (string) ($validated['batch_token'] ?? '');
            $imageOrder = (array) ($validated['image_order'] ?? []);
            $amazonFilenames = (array) ($validated['amazon_image_filenames'] ?? []);
            $hasExplicitActual = array_key_exists('actual_image_filenames', $validated);
            $actualFilenames = (array) ($validated['actual_image_filenames'] ?? []);

            if ($batchToken !== '' && (!empty($imageOrder) || !empty($amazonFilenames))) {
                $dir = $this->batchDirectory($adminId, $batchToken);
                foreach ($imageOrder as $fname) {
                    if (str_contains($fname, '..') || str_contains($fname, '/') || str_contains($fname, '\\')) {
                        continue;
                    }
                    $fullPath = $dir . DIRECTORY_SEPARATOR . $fname;
                    if (!is_file($fullPath)) {
                        continue;
                    }
                    $mime = mime_content_type($fullPath) ?: 'image/jpeg';
                    $uploadedFile = new UploadedFile($fullPath, $fname, $mime, null, true);
                    $isActual = $hasExplicitActual ? in_array($fname, $actualFilenames, true) : true;
                    $this->imageService->addImage(
                        $product,
                        $uploadedFile,
                        $normalized['name'],
                        [],
                        [],
                        $adminId ?: null,
                        $request,
                        $isActual
                    );
                }

                $aspect = $normalized['card_shape'] === 'SQUARE' ? 'square' : 'portrait';
                foreach ($amazonFilenames as $amzFname) {
                    if (str_contains($amzFname, '..') || str_contains($amzFname, '/') || str_contains($amzFname, '\\')) {
                        continue;
                    }
                    $fullPath = $dir . DIRECTORY_SEPARATOR . $amzFname;
                    if (!is_file($fullPath)) {
                        continue;
                    }
                    $rawBytes = @file_get_contents($fullPath);
                    if ($rawBytes !== false && $rawBytes !== '') {
                        $this->imageService->addAmazonMainImageFromBytes(
                            product: $product,
                            rawBytes: $rawBytes,
                            altText: $normalized['name'] . ' - Amazon Main',
                            variantIds: [],
                            optionValueIds: [],
                            adminUserId: $adminId ?: null,
                            request: $request,
                            aspect: $aspect
                        );
                    }
                }

                if (is_dir($dir)) {
                    File::deleteDirectory($dir);
                }
            }

            if ($request->boolean('learn_from_edits', true)) {
                $this->learningService->recordApprovedExample(
                    category: $category,
                    approvedProduct: $normalized,
                    initialAiProduct: is_array($validated['initial_product'] ?? null) ? $validated['initial_product'] : null,
                    supplierDescription: (string) ($validated['supplier_description'] ?? ''),
                    optionalContext: $optional,
                    productId: $product->id,
                    adminUserId: $adminId ?: null,
                    isPinned: false,
                );
            }

            return response()->json([
                'success' => true,
                'product_id' => $product->id,
                'edit_url' => route('admin.products.edit', $product),
                'learning_counts' => $this->learningService->countsByCategory(),
                'learning_examples' => $this->learningService->listExamplesForAdmin(),
                'message' => "Draft product '{$product->name}' created! Review images and pricing before publishing.",
            ]);
        } catch (Throwable $e) {
            Log::error('AI Product Generator saveDraft failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Return stored learning examples and counts per category.
     */
    public function listLearningExamples(Request $request): JsonResponse
    {
        $category = $request->query('category');
        $cleanCategory = is_string($category) && trim($category) !== ''
            ? AiProductSchemaRegistry::normalizeCategory($category)
            : null;

        return response()->json([
            'success' => true,
            'counts' => $this->learningService->countsByCategory(),
            'examples' => $this->learningService->listExamplesForAdmin($cleanCategory),
        ]);
    }

    /**
     * Save admin-reviewed/edited product listing directly into AI learning memory.
     */
    public function storeLearningExample(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string'],
            'product' => ['required', 'array'],
            'initial_product' => ['nullable', 'array'],
            'supplier_description' => ['nullable', 'string', 'max:15000'],
            'optional' => ['nullable', 'array'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $adminUser = $request->attributes->get('admin_user');
        $adminId = (int) ($adminUser?->id ?? auth('admin')->id());

        try {
            $example = $this->learningService->recordApprovedExample(
                category: $validated['category'],
                approvedProduct: $validated['product'],
                initialAiProduct: is_array($validated['initial_product'] ?? null) ? $validated['initial_product'] : null,
                supplierDescription: (string) ($validated['supplier_description'] ?? ''),
                optionalContext: (array) ($validated['optional'] ?? []),
                productId: isset($validated['product_id']) ? (int) $validated['product_id'] : null,
                adminUserId: $adminId ?: null,
                isPinned: (bool) ($validated['is_pinned'] ?? false),
            );

            $editedCount = count((array) ($example->edited_fields_summary['edited_fields'] ?? []));
            $msg = $editedCount > 0
                ? "Saved to Gemini learning memory! Learned from {$editedCount} updated field(s) for future products."
                : 'Saved approved listing example to Gemini learning memory for future products.';

            return response()->json([
                'success' => true,
                'example_id' => $example->id,
                'counts' => $this->learningService->countsByCategory(),
                'examples' => $this->learningService->listExamplesForAdmin(),
                'message' => $msg,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Pin or unpin a gold-standard learning example so it stays prioritized in prompts.
     */
    public function togglePinLearningExample(AiListingLearningExample $example): JsonResponse
    {
        $example->update(['is_pinned' => !$example->is_pinned]);

        return response()->json([
            'success' => true,
            'is_pinned' => (bool) $example->is_pinned,
            'counts' => $this->learningService->countsByCategory(),
            'examples' => $this->learningService->listExamplesForAdmin(),
        ]);
    }

    /**
     * Remove a learned example from memory.
     */
    public function deleteLearningExample(AiListingLearningExample $example): JsonResponse
    {
        $example->delete();

        return response()->json([
            'success' => true,
            'counts' => $this->learningService->countsByCategory(),
            'examples' => $this->learningService->listExamplesForAdmin(),
            'message' => 'Removed example from AI learning memory.',
        ]);
    }

    private function resolveStoreCategory(string $mainCategory, string $preferredSlug): ?Category
    {
        $preferredSlug = trim($preferredSlug);
        if ($preferredSlug !== '') {
            $match = Category::where('slug', $preferredSlug)->whereNull('archived_at')->first();
            if ($match) {
                return $match;
            }
        }

        $fallbackSlugs = match ($mainCategory) {
            AiProductSchemaRegistry::CATEGORY_WOMEN => ['women-fashion', 'kurta-set', 'women-suit-set'],
            AiProductSchemaRegistry::CATEGORY_JEWELLERY => ['jewellery', 'kundan-jewellery', 'ladies-necklace-set'],
            default => ['jaipuri-bedsheets', 'sanganeri-bedsheets'],
        };

        foreach ($fallbackSlugs as $slug) {
            $match = Category::where('slug', $slug)->whereNull('archived_at')->first();
            if ($match) {
                return $match;
            }
        }

        return Category::whereNull('archived_at')->orderBy('id')->first();
    }

    private function ensureUniqueSlug(string $desiredSlug): string
    {
        $base = SlugService::slugify($desiredSlug);
        if ($base === '') {
            $base = 'dhansree-product-' . strtolower(Str::random(4));
        }

        $candidate = mb_substr($base, 0, 100);
        if (!Product::where('slug', $candidate)->exists()) {
            return $candidate;
        }

        for ($i = 1; $i <= 20; $i++) {
            $suffix = '-' . strtolower(Str::random(4));
            $trimmed = mb_substr($base, 0, 100 - strlen($suffix)) . $suffix;
            if (!Product::where('slug', $trimmed)->exists()) {
                return $trimmed;
            }
        }

        return mb_substr($base, 0, 88) . '-' . time();
    }

    private function batchDirectory(int $adminId, string $batchToken): string
    {
        $safeToken = preg_replace('/[^A-Za-z0-9_-]/', '', $batchToken) ?: 'default';

        return storage_path("app/ai-generator-tmp/{$adminId}/{$safeToken}");
    }

    private function resolveStagedFilePath(Request $request, string $batchToken, string $filename): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $batchToken)) {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $filename) || str_contains($filename, '..')) {
            return null;
        }

        $adminId = (int) ($request->attributes->get('admin_user')?->id ?? auth('admin')->id());
        return $this->batchDirectory($adminId, $batchToken) . DIRECTORY_SEPARATOR . $filename;
    }

    /**
     * @return string[]
     */
    private function listBatchFiles(string $dir): array
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return [];
        }

        return array_values(array_filter($items, fn(string $f) => $f !== '.' && $f !== '..' && is_file($dir . DIRECTORY_SEPARATOR . $f)));
    }

    /**
     * @param string[] $imageOrder
     * @return array<int, array{mime: string, data_url: string}>
     */
    private function loadStagedVisionInputs(int $adminId, string $batchToken, array $imageOrder): array
    {
        $dir = $this->batchDirectory($adminId, $batchToken);
        $inputs = [];

        foreach ($imageOrder as $fname) {
            if (str_contains($fname, '..') || str_contains($fname, '/') || str_contains($fname, '\\')) {
                continue;
            }
            $fullPath = $dir . DIRECTORY_SEPARATOR . $fname;
            if (is_file($fullPath)) {
                $inputs[] = $this->encodeFileForVision($fullPath);
            }
        }

        return $inputs;
    }

    /**
     * Downscale large images to max 1280px for compact OpenAI vision payload without altering original staged upload.
     *
     * @return array{mime: string, data_url: string}
     */
    private function encodeFileForVision(string $path): array
    {
        $info = @getimagesize($path);
        $rawBytes = @file_get_contents($path) ?: '';
        $mime = $info && !empty($info['mime']) ? (string) $info['mime'] : 'image/jpeg';

        if ($info && function_exists('imagecreatetruecolor')) {
            $w = (int) $info[0];
            $h = (int) $info[1];
            $maxDim = 1280;
            if ($w > $maxDim || $h > $maxDim) {
                $src = match ($info[2]) {
                    IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
                    IMAGETYPE_PNG => @imagecreatefrompng($path),
                    IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
                    default => false,
                };
                if ($src) {
                    $scale = min($maxDim / $w, $maxDim / $h);
                    $nw = max(1, (int) round($w * $scale));
                    $nh = max(1, (int) round($h * $scale));
                    $dst = imagecreatetruecolor($nw, $nh);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    ob_start();
                    imagejpeg($dst, null, 82);
                    $scaled = ob_get_clean();
                    imagedestroy($src);
                    imagedestroy($dst);
                    if (is_string($scaled) && $scaled !== '') {
                        $rawBytes = $scaled;
                        $mime = 'image/jpeg';
                    }
                }
            }
        }

        $encoded = base64_encode($rawBytes);

        return [
            'mime' => $mime,
            'base64' => $encoded,
            'data_url' => 'data:' . $mime . ';base64,' . $encoded,
        ];
    }

    private function activeProvider(): string
    {
        $provider = strtolower(trim((string) config('services.ai_generator.provider', 'gemini')));

        return $provider === 'openai' ? 'openai' : 'gemini';
    }

    private function cleanupStaleTempBatches(): void
    {
        $root = storage_path('app/ai-generator-tmp');
        if (!is_dir($root)) {
            return;
        }

        $cutoff = time() - 86400; // 24 hours
        foreach (File::directories($root) as $adminDir) {
            foreach (File::directories($adminDir) as $batchDir) {
                if (@filemtime($batchDir) < $cutoff) {
                    File::deleteDirectory($batchDir);
                }
            }
        }
    }
}
