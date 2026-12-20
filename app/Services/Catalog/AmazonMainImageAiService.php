<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AmazonMainImageAiService
{
    public function __construct(
        private readonly ProductImageService $imageService
    ) {}

    /**
     * Catalog photoshoot shot definitions shared by controller and UI.
     *
     * @return array<string, array{label: string, badge: string, is_amazon: bool}>
     */
    public static function catalogShotDefinitions(): array
    {
        return [
            'shot_1_hero' => [
                'label' => 'Shot 1 — Hero Front View (Full-Length Studio Standing)',
                'badge' => 'AI Shot 1 Hero',
                'is_amazon' => false,
            ],
            'shot_2_angle' => [
                'label' => 'Shot 2 — Three-Quarter Angle (30–45° Silhouette & Drape)',
                'badge' => 'AI Shot 2 3/4',
                'is_amazon' => false,
            ],
            'shot_3_movement' => [
                'label' => 'Shot 3 — Side or Movement View (Side Slit & Flowing Drape)',
                'badge' => 'AI Shot 3 Side',
                'is_amazon' => false,
            ],
            'shot_4_lifestyle' => [
                'label' => 'Shot 4 — Lifestyle with Props (Sunlit Boutique / Chair)',
                'badge' => 'AI Shot 4 Lifestyle',
                'is_amazon' => false,
            ],
            'shot_5_closeup' => [
                'label' => 'Shot 5 — Neckline, Sleeve & Embroidery Close-Up',
                'badge' => 'AI Shot 5 Neckline',
                'is_amazon' => false,
            ],
            'shot_6_fabric' => [
                'label' => 'Shot 6 — Fabric, Print & Embroidery Macro Detail',
                'badge' => 'AI Shot 6 Detail',
                'is_amazon' => false,
            ],
            'amazon_white_bg' => [
                'label' => 'Amazon MAIN — Pure #FFFFFF White BG (Hidden on Website)',
                'badge' => 'Amazon White-BG',
                'is_amazon' => true,
            ],
        ];
    }

    /**
     * Generate a staged catalog image or Amazon Pure White-BG main image from raw uploaded bytes,
     * optionally anchored by a second flat-lay / true-color reference image.
     *
     * @return array{bytes: string, width: int, height: int, is_amazon: bool, provider: string, model: string, shot_type: string}
     */
    public function generateCatalogShotFromBytes(
        string $rawSourceBytes,
        string $category,
        string $shotType,
        string $sourceType = 'model_wearing',
        string $provider = 'openai',
        string $quality = 'medium',
        string $customPrompt = '',
        string $productHint = '',
        ?string $rawColorRefBytes = null
    ): array {
        $normCategory = AiProductSchemaRegistry::normalizeCategory($category);
        $isSquare = in_array($normCategory, [
            AiProductSchemaRegistry::CATEGORY_BEDSHEETS,
            AiProductSchemaRegistry::CATEGORY_JEWELLERY,
        ], true);
        $aspect = $isSquare ? 'square' : 'portrait';
        $isAmazon = $shotType === 'amazon_white_bg';

        $sourcePngs = [$this->normalizeBytesToPng($rawSourceBytes)];
        $hasColorRef = false;
        if ($rawColorRefBytes !== null && $rawColorRefBytes !== '') {
            $sourcePngs[] = $this->normalizeBytesToPng($rawColorRefBytes);
            $hasColorRef = true;
        }

        $prompt = $this->buildCatalogShotPrompt(
            category: $normCategory,
            shotType: $shotType,
            sourceType: $sourceType,
            customPrompt: $customPrompt,
            productHint: $productHint,
            isSquare: $isSquare,
            hasColorRef: $hasColorRef
        );

        $result = $this->dispatchImageGeneration(
            sourcePngBytes: $sourcePngs,
            prompt: $prompt,
            provider: $provider,
            aspect: $aspect,
            quality: $quality
        );

        if ($isAmazon) {
            $processed = $this->imageService->prepareAmazonWhiteCanvasJpeg($result['bytes'], $aspect);
        } else {
            $processed = $this->encodeCatalogJpegBytes($result['bytes'], $aspect);
        }

        return [
            'bytes' => $processed['data'],
            'width' => $processed['width'],
            'height' => $processed['height'],
            'is_amazon' => $isAmazon,
            'provider' => $result['provider'],
            'model' => $result['model'],
            'shot_type' => $shotType,
        ];
    }

    /**
     * Generate an Amazon-compliant pure #FFFFFF white-background main image from an existing ProductImage
     * and save it as a dedicated Amazon Main Image (is_amazon_main_image = true) with the same color/variant tags.
     *
     * @return array{image: ProductImage, provider: string, model: string}
     */
    public function generateFromProductImage(
        Product $product,
        ProductImage $sourceImage,
        string $provider = 'auto',
        string $mode = 'model_studio',
        string $customPrompt = '',
        ?int $adminUserId = null,
        ?Request $request = null,
        string $quality = 'medium',
        ?array $referenceImages = null
    ): array {
        $product->loadMissing(['category', 'options.values', 'variants', 'images.productImageOptionValues']);
        $sourceImage->loadMissing(['productImageVariants', 'productImageOptionValues']);

        $refs = $referenceImages !== null && !empty($referenceImages)
            ? array_slice($referenceImages, 0, 4)
            : $this->collectColorReferenceImages($product, $sourceImage, 4);

        $sourcePngs = [];
        foreach ($refs as $refImg) {
            try {
                $bytes = $this->readProductImageBytes($refImg);
                $sourcePngs[] = $this->normalizeBytesToPng($bytes);
            } catch (\Throwable $e) {
                if ($refImg->id === $sourceImage->id) {
                    throw $e;
                }
                Log::warning('Skipping unreadable sibling reference image for Amazon AI generation', [
                    'product_id' => $product->id,
                    'image_id' => $refImg->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        if (empty($sourcePngs)) {
            $sourcePngs[] = $this->normalizeBytesToPng($this->readProductImageBytes($sourceImage));
        }

        $isSquare = $this->isSquareCategory($product);
        $aspect = $isSquare ? 'square' : 'portrait';
        $prompt = $this->buildPrompt($product, $mode, $customPrompt, $isSquare, count($sourcePngs));

        $result = $this->dispatchImageGeneration(
            sourcePngBytes: $sourcePngs,
            prompt: $prompt,
            provider: $provider,
            aspect: $aspect,
            quality: $quality
        );

        $variantIds = $sourceImage->productImageVariants->pluck('variant_id')->map(fn($id) => (int) $id)->all();
        $optionValueIds = $sourceImage->productImageOptionValues->pluck('option_value_id')->map(fn($id) => (int) $id)->all();

        $savedImage = $this->imageService->addAmazonMainImageFromBytes(
            product: $product,
            rawBytes: $result['bytes'],
            altText: $sourceImage->alt_text ?: ($product->name . ' - Amazon White BG Main'),
            variantIds: $variantIds,
            optionValueIds: $optionValueIds,
            adminUserId: $adminUserId,
            request: $request,
            aspect: $aspect
        );

        return [
            'image' => $savedImage,
            'provider' => $result['provider'],
            'model' => $result['model'],
        ];
    }

    /**
     * Generate missing Amazon White-BG Main Images for a product (one per distinct pinned color/design,
     * passing all available angles/flat photos of that color as multi-image references).
     *
     * @return array{generated: ProductImage[], skipped: int, errors: string[]}
     */
    public function generateMissingForProduct(
        Product $product,
        string $provider = 'auto',
        string $mode = 'model_studio',
        string $customPrompt = '',
        bool $force = false,
        ?int $adminUserId = null,
        ?Request $request = null,
        string $quality = 'medium'
    ): array {
        $product->loadMissing([
            'category',
            'images.productImageOptionValues',
            'images.productImageVariants',
            'amazonImages.productImageOptionValues',
            'amazonImages.productImageVariants',
        ]);

        $storefrontImages = $product->images;
        if ($storefrontImages->isEmpty()) {
            return [
                'generated' => [],
                'skipped' => 0,
                'errors' => ["Product #{$product->id} ({$product->name}) has no storefront photos to convert."],
            ];
        }

        // Group storefront source images by pinned option_value_ids (e.g. Color/Design) so we generate
        // one white-BG main image per distinct color while giving the AI model ALL photos of that color
        // (model pose + close-up + flat hanger shot) so hidden embroidery/sleeves/dupatta are never guessed.
        $groupsByColorKey = [];
        foreach ($storefrontImages as $img) {
            $ovIds = $img->productImageOptionValues->pluck('option_value_id')->map(fn($v) => (int) $v)->sort()->values()->all();
            if (!empty($ovIds)) {
                $key = 'ov:' . implode(',', $ovIds);
                $groupsByColorKey[$key][] = $img;
            }
        }
        if (empty($groupsByColorKey)) {
            $groupsByColorKey['primary'] = $storefrontImages->all();
        }

        // Track existing Amazon white-BG keys
        $existingKeys = [];
        foreach ($product->amazonImages as $aImg) {
            $ovIds = $aImg->productImageOptionValues->pluck('option_value_id')->map(fn($v) => (int) $v)->sort()->values()->all();
            $existingKeys[] = !empty($ovIds) ? ('ov:' . implode(',', $ovIds)) : 'primary';
        }

        $generated = [];
        $skipped = 0;
        $errors = [];

        foreach ($groupsByColorKey as $key => $groupImgs) {
            if (!$force && in_array($key, $existingKeys, true)) {
                $skipped++;
                continue;
            }

            // Prioritize unobstructed actual product photos first, then remaining angles (up to 4 refs)
            usort($groupImgs, function (ProductImage $a, ProductImage $b): int {
                $aActual = $a->is_actual_product_image ? 1 : 0;
                $bActual = $b->is_actual_product_image ? 1 : 0;
                if ($aActual !== $bActual) {
                    return $bActual <=> $aActual;
                }
                return ((int) $a->position) <=> ((int) $b->position);
            });
            $refs = array_slice($groupImgs, 0, 4);
            $primarySrc = $refs[0];

            try {
                $res = $this->generateFromProductImage(
                    product: $product,
                    sourceImage: $primarySrc,
                    provider: $provider,
                    mode: $mode,
                    customPrompt: $customPrompt,
                    adminUserId: $adminUserId,
                    request: $request,
                    quality: $quality,
                    referenceImages: $refs
                );
                $generated[] = $res['image'];
            } catch (\Throwable $e) {
                $errors[] = "Product #{$product->id} image #{$primarySrc->id}: " . $e->getMessage();
            }
        }

        return [
            'generated' => $generated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Collect up to $max reference images for the same color/option tags, keeping $primary first.
     *
     * @return ProductImage[]
     */
    private function collectColorReferenceImages(Product $product, ProductImage $primary, int $max = 4): array
    {
        $targetOv = $primary->productImageOptionValues
            ->pluck('option_value_id')
            ->map(fn($v) => (int) $v)
            ->sort()
            ->values()
            ->all();

        $siblings = $product->images
            ->filter(function (ProductImage $img) use ($primary, $targetOv): bool {
                if ((int) $img->id === (int) $primary->id) {
                    return false;
                }
                $ov = $img->productImageOptionValues
                    ->pluck('option_value_id')
                    ->map(fn($v) => (int) $v)
                    ->sort()
                    ->values()
                    ->all();
                return $ov === $targetOv;
            })
            ->sortByDesc(fn(ProductImage $img) => $img->is_actual_product_image ? 1 : 0)
            ->values()
            ->all();

        return array_slice(array_merge([$primary], $siblings), 0, $max);
    }

    /**
     * Dispatch image generation/edit request to OpenAI or Gemini with clean fallback.
     *
     * @param string|array<int, string> $sourcePngBytes Single PNG byte string or list of up to 4 PNG reference images
     * @return array{bytes: string, provider: string, model: string}
     */
    public function dispatchImageGeneration(
        string|array $sourcePngBytes,
        string $prompt,
        string $provider = 'auto',
        string $aspect = 'portrait',
        string $quality = 'medium'
    ): array {
        $pngList = is_array($sourcePngBytes) ? array_values(array_filter($sourcePngBytes, fn($b) => is_string($b) && $b !== '')) : [$sourcePngBytes];
        if (empty($pngList)) {
            throw new RuntimeException('No valid source PNG image bytes supplied for AI image generation.');
        }
        $pngList = array_slice($pngList, 0, 4);

        $p = strtolower(trim($provider));
        $cleanQuality = in_array(strtolower(trim($quality)), ['low', 'medium', 'high'], true)
            ? strtolower(trim($quality))
            : 'medium';
        $geminiKey = trim((string) config('services.gemini.api_key', ''));
        $openaiKey = trim((string) config('services.openai.api_key', ''));

        if ($p === 'gemini') {
            if ($geminiKey === '') {
                throw new RuntimeException('GEMINI_API_KEY is not configured on the server.');
            }
            return $this->callGeminiImageApi($geminiKey, $pngList, $prompt, $aspect);
        }

        if ($p === 'openai' || $p === 'chatgpt') {
            if ($openaiKey === '') {
                throw new RuntimeException('OPENAI_API_KEY is not configured on the server.');
            }
            return $this->callOpenAiImageEditApi($openaiKey, $pngList, $prompt, $aspect, $cleanQuality);
        }

        // Auto order: prefer OpenAI when OPENAI_API_KEY is configured since Gemini image models require Paid Tier,
        // otherwise fall back to Gemini.
        $order = $openaiKey !== '' ? ['openai', 'gemini'] : ['gemini', 'openai'];

        $errors = [];
        foreach ($order as $candidate) {
            if ($candidate === 'gemini' && $geminiKey !== '') {
                try {
                    return $this->callGeminiImageApi($geminiKey, $pngList, $prompt, $aspect);
                } catch (\Throwable $e) {
                    $errors[] = 'Gemini: ' . $e->getMessage();
                }
            } elseif ($candidate === 'openai' && $openaiKey !== '') {
                try {
                    return $this->callOpenAiImageEditApi($openaiKey, $pngList, $prompt, $aspect, $cleanQuality);
                } catch (\Throwable $e) {
                    $errors[] = 'OpenAI: ' . $e->getMessage();
                }
            }
        }

        if (empty($errors)) {
            throw new RuntimeException('Neither OPENAI_API_KEY nor GEMINI_API_KEY is configured for AI image generation.');
        }

        throw new RuntimeException(implode(' | ', $errors));
    }

    /**
     * Call Google Gemini Image API (Nano Banana 2 / Nano Banana / Nano Banana Pro).
     *
     * @param array<int, string> $sourcePngBytesList
     * @return array{bytes: string, provider: string, model: string}
     */
    private function callGeminiImageApi(string $apiKey, array $sourcePngBytesList, string $prompt, string $aspect): array
    {
        $primary = trim((string) config('services.gemini.image_model', 'gemini-3.1-flash-image'));
        $fallbacks = array_filter(array_map('trim', explode(',', (string) config('services.gemini.image_fallback_models', 'gemini-2.5-flash-image,gemini-3-pro-image'))));
        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = max(60, (int) config('services.gemini.timeout', 120));
        $aspectRatio = $aspect === 'square' ? '1:1' : '3:4';

        $lastError = 'Gemini image generation failed.';

        $requestParts = [];
        foreach ($sourcePngBytesList as $pngBytes) {
            $requestParts[] = [
                'inlineData' => [
                    'mimeType' => 'image/png',
                    'data' => base64_encode($pngBytes),
                ],
            ];
        }
        $requestParts[] = ['text' => $prompt];

        foreach ($models as $model) {
            $endpoint = $baseUrl . '/models/' . $model . ':generateContent';

            $payload = [
                'contents' => [
                    [
                        'parts' => $requestParts,
                    ],
                ],
                'generationConfig' => [
                    'responseModalities' => ['TEXT', 'IMAGE'],
                    'imageConfig' => [
                        'aspectRatio' => $aspectRatio,
                    ],
                ],
            ];

            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                    ->acceptJson()
                    ->asJson()
                    ->timeout($timeout)
                    ->connectTimeout(15)
                    ->post($endpoint, $payload);

                if (!$response->successful()) {
                    $apiMsg = $response->json('error.message') ?: ('HTTP ' . $response->status());
                    $lastError = "{$model}: {$apiMsg}";
                    Log::warning('Gemini image API error', ['model' => $model, 'status' => $response->status(), 'error' => $apiMsg]);
                    if (in_array($response->status(), [404, 429, 500, 502, 503, 504], true)) {
                        continue;
                    }
                    throw new RuntimeException($lastError);
                }

                $parts = (array) $response->json('candidates.0.content.parts', []);
                foreach ($parts as $part) {
                    $b64 = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
                    if (is_string($b64) && $b64 !== '') {
                        $decoded = base64_decode($b64, true);
                        if ($decoded !== false && strlen($decoded) > 256) {
                            return [
                                'bytes' => $decoded,
                                'provider' => 'gemini',
                                'model' => $model,
                            ];
                        }
                    }
                }

                $finishReason = (string) $response->json('candidates.0.finishReason', '');
                $lastError = "{$model} did not return image bytes" . ($finishReason ? " (finishReason: {$finishReason})" : '.');
            } catch (RuntimeException $e) {
                $lastError = $e->getMessage();
            } catch (\Throwable $e) {
                $lastError = "{$model}: " . $e->getMessage();
                Log::warning('Gemini image API exception', ['model' => $model, 'error' => $e->getMessage()]);
            }
        }

        throw new RuntimeException($lastError);
    }

    /**
     * Call OpenAI Images Edit API (/v1/images/edits) with 1 or more reference garment/product images.
     *
     * @param array<int, string> $sourcePngBytesList
     * @return array{bytes: string, provider: string, model: string}
     */
    private function callOpenAiImageEditApi(
        string $apiKey,
        array $sourcePngBytesList,
        string $prompt,
        string $aspect,
        string $quality = 'medium'
    ): array {
        $primary = trim((string) config('services.openai.image_model', 'gpt-image-2'));
        $fallbacks = array_filter(array_map('trim', explode(',', (string) config('services.openai.image_fallback_models', 'gpt-image-2.6-sunburst,gpt-image-2.5-sunburst'))));
        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));

        $endpoint = trim((string) config('services.openai.images_edits_url', 'https://api.openai.com/v1/images/edits'));
        $timeout = max(60, (int) config('services.openai.timeout', 120));
        $size = $aspect === 'square' ? '1024x1024' : '1024x1536';

        $lastError = 'OpenAI image generation failed.';

        foreach ($models as $model) {
            try {
                $pending = Http::withToken($apiKey)
                    ->acceptJson()
                    ->timeout($timeout)
                    ->connectTimeout(15);

                if (count($sourcePngBytesList) === 1) {
                    $pending = $pending->attach('image', $sourcePngBytesList[0], 'product.png', ['Content-Type' => 'image/png']);
                } else {
                    foreach (array_values($sourcePngBytesList) as $idx => $pngBytes) {
                        $pending = $pending->attach('image[]', $pngBytes, 'ref_' . ($idx + 1) . '.png', ['Content-Type' => 'image/png']);
                    }
                }

                $response = $pending->post($endpoint, [
                    'model' => $model,
                    'prompt' => $prompt,
                    'size' => $size,
                    'quality' => $quality,
                ]);

                if (!$response->successful()) {
                    $apiMsg = $response->json('error.message') ?: ('HTTP ' . $response->status());
                    $lastError = "{$model}: {$apiMsg}";
                    Log::warning('OpenAI image edit API error', ['model' => $model, 'status' => $response->status(), 'error' => $apiMsg]);
                    if (in_array($response->status(), [404, 429, 500, 502, 503, 504], true)) {
                        continue;
                    }
                    throw new RuntimeException($lastError);
                }

                $b64 = $response->json('data.0.b64_json');
                if (is_string($b64) && $b64 !== '') {
                    $decoded = base64_decode($b64, true);
                    if ($decoded !== false && strlen($decoded) > 256) {
                        return [
                            'bytes' => $decoded,
                            'provider' => 'openai',
                            'model' => $model,
                        ];
                    }
                }

                $url = $response->json('data.0.url');
                if (is_string($url) && $url !== '') {
                    $imgRes = Http::timeout(30)->get($url);
                    if ($imgRes->successful() && strlen($imgRes->body()) > 256) {
                        return [
                            'bytes' => $imgRes->body(),
                            'provider' => 'openai',
                            'model' => $model,
                        ];
                    }
                }

                $lastError = "{$model} returned empty image response.";
            } catch (RuntimeException $e) {
                $lastError = $e->getMessage();
            } catch (\Throwable $e) {
                $lastError = "{$model}: " . $e->getMessage();
                Log::warning('OpenAI image edit API exception', ['model' => $model, 'error' => $e->getMessage()]);
            }
        }

        throw new RuntimeException($lastError);
    }

    private function isSquareCategory(Product $product): bool
    {
        if (strtoupper((string) $product->card_shape) === 'SQUARE') {
            return true;
        }
        $catText = strtolower(($product->category?->slug ?? '') . ' ' . ($product->category?->name ?? '') . ' ' . $product->name);

        return str_contains($catText, 'bedsheet') || str_contains($catText, 'jewel') || str_contains($catText, 'kundan') || str_contains($catText, 'bangle');
    }

    private function buildPrompt(Product $product, string $mode, string $customPrompt, bool $isSquare, int $refCount = 1): string
    {
        $catName = $product->category?->name ?? ($isSquare ? 'Home Textiles / Jewellery' : 'Women Ethnic Wear');
        $extra = trim($customPrompt);
        $extraBlock = $extra !== '' ? "\nAdditional merchant instructions: {$extra}" : '';
        $multiRefNote = $refCount > 1
            ? "\nMULTI-PHOTO REFERENCE ({$refCount} PHOTOS OF THE EXACT SAME ITEM): Cross-reference ALL {$refCount} attached photos together (use any flat-lay / real-product photo as the absolute fabric color, print, and embroidery placement anchor, and worn pose for drape/fit). Ignore hangers, background clutter, phones, hands, and any overlaid text labels like 'Real pic'."
            : "\nIgnore hangers, background clutter, phones, hands, and any overlaid text labels like 'Real pic'.";

        if ($mode === 'white_bg_clean') {
            return <<<PROMPT
Edit the provided product reference photograph to strictly comply with Amazon India MAIN listing image requirements for "{$product->name}" ({$catName}):
1. PURE WHITE BACKGROUND: Completely remove the existing studio/room/colored background and place the product onto a 100% pure seamless solid white (#FFFFFF) background. Only a very subtle soft contact shadow directly underneath is allowed; no grey walls, no floor seams, no props, no text, no watermarks.
2. FULL UNCROPED FRAMING: Every part of the product (including bottom hems, dupatta edges, corners, or clasps) MUST be completely visible and centered inside the frame with clean pure white margin around all 4 sides. Never clip or crop any part of the product.
3. 100% EXACT PRODUCT FIDELITY & NEUTRAL COLOR-MATCH: Keep the exact product design, fabric base color shade, print motifs, embroidery placement, neckline placket, scalloped cuffs, lace, borders, and textures identical to the reference image without brightening, oversaturating, shifting hue, or hallucinating unseen details.{$multiRefNote}{$extraBlock}
PROMPT;
        }

        if ($isSquare) {
            return <<<PROMPT
Create a crisp Amazon India e-commerce MAIN listing photograph for "{$product->name}" ({$catName}) using the exact item in the reference photo:
1. PURE WHITE BACKGROUND: Place the product on a 100% pure solid white (#FFFFFF) seamless studio background with zero text, logos, badges, props, or borders.
2. FULL UNCROPED PRODUCT: Show the complete item neatly styled and centered with clean pure white margin on all 4 sides so zero edges are cut off.
3. 100% EXACT DESIGN & COLOR PRESERVATION: Preserve the exact fabric pattern, print colors, borders, weave, stones, and craftsmanship from the reference photo using neutral balanced white balance without color shift.{$multiRefNote}{$extraBlock}
PROMPT;
        }

        return <<<PROMPT
ROLE: Act as a premium Indian ethnic-fashion e-commerce photographer, fashion art director, and product photography specialist for DHANSREE.

Create an Amazon India MAIN catalog photograph of an adult Indian female fashion model wearing the EXACT outfit shown in the reference photos ("{$product->name}" - {$catName}):
1. PURE WHITE STUDIO BACKGROUND: Seamless 100% pure solid white (#FFFFFF) background with neutral color-accurate studio lighting, balanced white balance, and only a very light natural shadow under her feet. Zero props, zero furniture, zero text, logos, or watermarks.
2. FULL-LENGTH UNCROPED FRAMING: Show the model full-body head-to-toe in a clean front-facing standing pose with comfortable pure-white padding above her head, below her footwear, and on both sides so NO portion of her head, hands, feet, kurta, sleeves, dupatta, or bottom pant/salwar is cropped or touches the edges.
3. STRICT GARMENT FIDELITY (ZERO REDESIGN): The garment is the product being sold — photographic creativity must NEVER compromise product accuracy. Copy every visible detail faithfully from the reference photos:
   - Neckline, collar, placket width/length, piping, lace, and stitching.
   - Sleeve length, sleeve embroidery motifs, and sleeve cuff border (e.g. scalloped edges or lace if present).
   - Kurti length, silhouette, side slits, hemline, matching bottom wear, and dupatta.
   - Exact embroidery placement, motif count, mirror work, threadwork, and symmetry (do NOT move center floral clusters onto one side/hip, do NOT replace prints with a similar pattern, and do NOT invent unprinted borders or extra lace on the dupatta).
4. STRICT COLOR-MATCH & MODEL STYLING: Use a realistic adult Indian female model with natural skin, hands, and relaxed styling (avoid excessive jewelry or hair/hands covering embroidery). Match the kurta, bottom, and dupatta to the EXACT fabric color shade and saturation shown in the reference/flat-lay photo — avoid warm tint, excessive saturation, or lighting that shifts the fabric shade.{$multiRefNote}{$extraBlock}
PROMPT;
    }

    private function buildCatalogShotPrompt(
        string $category,
        string $shotType,
        string $sourceType,
        string $customPrompt,
        string $productHint,
        bool $isSquare,
        bool $hasColorRef = false
    ): string {
        $extra = trim($customPrompt);
        $hint = trim($productHint);
        $contextLine = $hint !== '' ? "\nProduct notes: {$hint}." : '';
        $extraBlock = $extra !== '' ? "\nAdditional merchant styling instruction: {$extra}" : '';
        $colorRefRule = $hasColorRef
            ? "\nAlso use the fabric color and garment details shown in the SECOND uploaded reference image (the flat-lay / real-product color anchor) as the absolute reference for color shade, saturation, embroidery placement, and borders."
            : '';

        if ($shotType === 'amazon_white_bg') {
            $srcRule = $sourceType === 'product_only'
                ? ($isSquare
                    ? 'Take the exact product shown in the reference image and display it cleanly centered.'
                    : 'Dress a natural full-length adult Indian female fashion studio model wearing the EXACT garment set (kurta, bottom wear, dupatta) shown in the reference image, with arms relaxed or lightly holding the dupatta clear of the front embroidery.')
                : ($isSquare
                    ? 'Extract the exact product from the reference photo cleanly.'
                    : 'Use the uploaded model photograph as primary garment reference, refreshing the studio pose for clean full-length uncropped framing while keeping the EXACT outfit fabric color shade, neckline placket, sleeve cuffs, front embroidery layout, pants, and dupatta buttis/borders 100% identical.');

            return <<<PROMPT
ROLE: Premium Indian ethnic-fashion e-commerce photographer for DHANSREE.

Create an Amazon India e-commerce MAIN listing image:
1. {$srcRule}
2. PURE WHITE BACKGROUND: Seamless 100% solid pure white (#FFFFFF) background with neutral color-accurate studio lighting, balanced white balance, and subtle contact shadow under the feet only. Zero props, zero furniture, zero text or watermarks (never copy labels like 'Real pic').
3. FULL UNCROPED FRAMING: Keep the entire product/model head-to-toe comfortably inside the canvas with clean pure-white margin around all four sides (never crop head, hands, feet, or garment hem).
4. STRICT GARMENT FIDELITY & COLOR-MATCH: Do NOT redesign, simplify, recolor, oversaturate, or invent garment details. Preserve exact neckline placket, sleeve cuffs, embroidery placement, mirror work, and dupatta motifs/borders without warm/cool color shift.{$colorRefRule}{$contextLine}{$extraBlock}
PROMPT;
        }

        if ($category === AiProductSchemaRegistry::CATEGORY_BEDSHEETS) {
            $scene = match ($shotType) {
                'shot_1_hero' => 'Front-elevated full view of a plush king-size bed neatly made with the exact Jaipuri cotton bedsheet and two matching pillow covers in a sunlit modern Indian luxury bedroom with warm beige walls.',
                'shot_2_angle' => 'Three-quarter bedroom angle highlighting the folded top edge, two matching pillow covers arranged neatly, and rich print border across the mattress.',
                'shot_3_movement' => 'Soft corner drape view showing the natural cotton fall over the edge of the bed with pillow covers in soft diffused daylight.',
                'shot_4_lifestyle' => 'Warm sunlit contemporary Indian bedroom lifestyle composition with wooden nightstand, neutral linen accents, and subtle indoor greenery.',
                'shot_5_closeup' => 'Close-up editorial crop focusing on the crisp handblock border alignment, piping/hem stitching, and pillowcase flange.',
                default => 'Macro fabric weave & handblock print detail photograph showing sharp motif clarity, yarn texture, and accurate true-to-reference colors.',
            };

            return <<<PROMPT
Create an upscale Indian e-commerce catalog photograph for DHANSREE featuring a Jaipuri cotton bedsheet set using the EXACT fabric print, color palette, and motifs from the reference photo(s):
Scene: {$scene}
CRITICAL FIDELITY: The print pattern, motif colors, borders, and cotton texture on both the bedsheet and pillow covers MUST match the reference image 100% accurately under neutral balanced white balance. Zero text, zero watermarks, single image (no collage).{$colorRefRule}{$contextLine}{$extraBlock}
PROMPT;
        }

        if ($category === AiProductSchemaRegistry::CATEGORY_JEWELLERY) {
            $scene = match ($shotType) {
                'shot_1_hero' => 'Indian bridal/festive female studio model in a clean neck-and-shoulders editorial portrait wearing the exact artificial jewellery piece in neutral soft boutique lighting against an ivory/warm beige backdrop.',
                'shot_2_angle' => 'Graceful 3/4 side-angle close portrait of an Indian woman wearing the exact jewellery set so earrings, necklace contour, and stone sparkle are clearly visible.',
                'shot_3_movement' => 'Soft editorial movement portrait showcasing the graceful drop of earrings, necklace chain, or bangles without hair covering the jewellery.',
                'shot_4_lifestyle' => 'Festive Indian contemporary boutique portrait wearing the exact imitation jewellery set styled with understated ethnic attire.',
                'shot_5_closeup' => 'Close-up beauty crop focusing sharply on the clasp, necklace setting, and matching earrings worn cleanly.',
                default => 'Macro studio close-up focusing sharply on the Kundan/AD stones, metallic plating tone, pearl drops, and craftsmanship details from the reference photo.',
            };

            return <<<PROMPT
Create a luxury Indian imitation jewellery e-commerce catalog photograph for DHANSREE using the EXACT jewellery design, stone colors, plating tone, and craftsmanship from the reference photo(s):
Scene: {$scene}
CRITICAL FIDELITY: Do NOT change stone shapes, pearl drops, plating color, or filigree patterns of the jewellery. Keep neutral true-to-life color balance, zero text, zero watermarks, single photograph (no collage).{$colorRefRule}{$contextLine}{$extraBlock}
PROMPT;
        }

        // Women Ethnic Clothing — DHANSREE Universal Women's Fashion Ecommerce Catalog Prompt
        $refRoleLine = $sourceType === 'product_only'
            ? 'The uploaded primary reference photograph shows the garment without a model. Dress a realistic adult Indian female fashion model in this EXACT complete outfit (kurti/kurta, bottom wear/trousers/palazzo/salwar, and dupatta if present).'
            : 'The uploaded primary reference photograph shows a model wearing a garment. Use that image as the primary and authoritative reference for the clothing.';

        $shotInstruction = match ($shotType) {
            'shot_1_hero' => "SHOT 1 — HERO FRONT VIEW\nFull-length, straight-on view of the model wearing the complete outfit. Use an elegant, relaxed standing pose. Clearly show the entire garment, sleeves, hemline, and matching bottom or dupatta, if included. Use a clean neutral cream/ivory/warm beige studio background. Leave comfortable space above the head and below footwear so a 4:5 portrait crop never clips head or feet. This is the main ecommerce product image.",
            'shot_2_angle' => "SHOT 2 — THREE-QUARTER ANGLE\nPhotograph the same model from a natural three-quarter angle, approximately 30–45 degrees. Use a graceful pose that reveals the garment's silhouette, fit, side profile, and natural drape. Keep the neckline, print/embroidery, and overall outfit clearly visible against a neutral warm studio backdrop with comfortable head/foot margin.",
            'shot_3_movement' => "SHOT 3 — SIDE OR MOVEMENT VIEW\nCapture a natural side-angle or gentle walking pose that shows how the garment falls and moves. Reveal the side slit, sleeve shape, hemline, and fabric drape where applicable against a clean neutral studio background. Keep the clothing realistic, uncropped head-to-toe, and consistent with the reference.",
            'shot_4_lifestyle' => "SHOT 4 — LIFESTYLE WITH PROPS\nPlace the model in an elegant, sunlit contemporary Indian home, tasteful boutique, or minimal architectural setting (neutral cream/beige/muted taupe walls). Use a wooden chair, small side table, neutral sofa, or subtle greenery. Capture a relaxed standing or seated pose while keeping the entire outfit and embroidery clearly visible and unobstructed by props or hands.",
            'shot_5_closeup' => "SHOT 5 — NECKLINE, SLEEVE, AND EMBROIDERY CLOSE-UP\nCreate a detailed fashion product photograph focusing on the neckline, collar, placket, buttons, sleeve cuff design, embroidery, lace, or mirror work visible in the reference. Show realistic stitching, print alignment, fabric texture, and craftsmanship from upper torso/waist up. Preserve the exact original design.",
            default => "SHOT 6 — FABRIC AND PRINT DETAIL\nCreate a high-quality macro close-up of the garment's fabric, print, embroidery motif, border, or embellishment (or natural hand-held fabric/dupatta detail pose). Show the actual weave texture, pattern alignment, colors, and workmanship accurately without inventing details or altering the pattern.",
        };

        return <<<PROMPT
# DHANSREE — UNIVERSAL WOMEN'S FASHION ECOMMERCE CATALOG PROMPT

ROLE: Act as a premium Indian ethnic-fashion ecommerce photographer, fashion art director, and product photography specialist for DHANSREE.
{$refRoleLine}

1. GARMENT PRESERVATION — HIGHEST PRIORITY:
Reproduce the garment as accurately as possible from the uploaded reference image(s). Preserve ALL visible product details: exact garment color, shades, prints, motifs, patterns and placement; fabric weave, texture, drape; neckline, collar, placket, piping, lace, borders, stitching; sleeve length, shape, cuffs, embroidery; kurti length, side slits, hemline; matching dupatta/trousers/palazzo/salwar; original embroidery, mirror work, and threadwork.
Do NOT redesign, simplify, beautify, recolor, or invent garment details. Do NOT replace the print with a similar pattern or add unprinted borders/lace/buttons. Ignore hangers, clutter, and any overlaid text labels like 'Real pic'.

2. MODEL AND STYLING:
Use a realistic adult Indian female fashion model with natural skin texture, anatomically correct hands, and natural proportions. Avoid excessive jewelry, oversized accessories, or hair/hands covering the clothing.

3. PHOTOGRAPHY STYLE:
High-resolution photorealistic ecommerce catalog photography with neutral balanced white balance, soft diffused daylight/studio lighting, neutral cream/ivory/warm beige/taupe backdrop, realistic fabric folds, and zero AI artifacts or distorted hands.

4. TARGET CATALOG SHOT (SINGLE IMAGE — NOT A COLLAGE):
{$shotInstruction}

5. FORMAT & COMPOSITION:
Portrait orientation (4:5 aspect ratio), crisp high-resolution framing without cropping head, hands, feet, or garment hem on full-length shots, and zero text, watermarks, logos, or borders.

6. STRICT NEGATIVE INSTRUCTIONS:
Never alter color, print, neckline, sleeves, embroidery placement, or matching pieces; avoid extra fingers, distorted hands, props covering product details, or collage layouts.

7. STRICT COLOR-MATCH INSTRUCTION:
Use the original flat-lay/real-product photo as the absolute color reference. Match the kurta, bottom, and dupatta to the EXACT base shade and saturation shown in the original image — avoid color shifts (e.g. brightening into lemon/orange-yellow), excessive saturation, or warm lighting tint. Use neutral color-accurate studio lighting and balanced white balance.{$colorRefRule}{$contextLine}{$extraBlock}
PROMPT;
    }

    /**
     * Normalize AI-generated catalog shot into crisp 4:5 portrait (1600x2000) or 1:1 square (1600x1600) JPEG bytes.
     *
     * @return array{data: string, width: int, height: int, byteSize: int}
     */
    private function encodeCatalogJpegBytes(string $rawBytes, string $aspect = 'portrait'): array
    {
        $source = @imagecreatefromstring($rawBytes);
        if ($source === false) {
            throw new RuntimeException('Unable to decode AI-generated catalog image bytes.');
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $targetW = 1600;
        $targetH = $aspect === 'square' ? 1600 : 2000;

        $canvas = imagecreatetruecolor($targetW, $targetH);
        if ($canvas === false) {
            imagedestroy($source);
            throw new RuntimeException('Failed to allocate GD canvas for catalog image.');
        }

        $bg = imagecolorallocate($canvas, 250, 248, 245);
        imagefill($canvas, 0, 0, $bg);

        // Cover-crop cleanly to fill 4:5 / 1:1 catalog ratio without stretching, favoring upper-center headroom
        $scale = max($targetW / max(1, $srcW), $targetH / max(1, $srcH));
        $cropW = (int) round($targetW / $scale);
        $cropH = (int) round($targetH / $scale);
        $srcX = max(0, (int) round(($srcW - $cropW) / 2));
        $srcY = max(0, (int) round(($srcH - $cropH) / 4));

        imagecopyresampled($canvas, $source, 0, 0, $srcX, $srcY, $targetW, $targetH, $cropW, $cropH);
        imagedestroy($source);

        ob_start();
        imagejpeg($canvas, null, 92);
        $jpeg = (string) ob_get_clean();
        imagedestroy($canvas);

        if ($jpeg === '') {
            throw new RuntimeException('Failed to encode generated catalog JPEG.');
        }

        return [
            'data' => $jpeg,
            'width' => $targetW,
            'height' => $targetH,
            'byteSize' => strlen($jpeg),
        ];
    }

    private function readProductImageBytes(ProductImage $img): string
    {
        $key = ltrim((string) $img->storage_key, '/');
        if ($key !== '' && !str_starts_with($key, 'http://') && !str_starts_with($key, 'https://')) {
            $candidates = [
                storage_path('app/public/media/' . $key),
                public_path('media/' . $key),
            ];
            $extraDir = config('store.media_local_directory') ?: (is_dir('/home/dhansree/files/ds-assets/ds-web') ? '/home/dhansree/files/ds-assets/ds-web' : null);
            if ($extraDir) {
                $candidates[] = rtrim($extraDir, '/') . '/' . $key;
            }
            foreach ($candidates as $path) {
                if (is_file($path)) {
                    $bytes = @file_get_contents($path);
                    if ($bytes !== false && $bytes !== '') {
                        return $bytes;
                    }
                }
            }
        }

        $url = $img->url;
        if ($url !== '') {
            $res = Http::timeout(15)->get($url);
            if ($res->successful() && $res->body() !== '') {
                return $res->body();
            }
        }

        throw new RuntimeException("Could not locate source file bytes for product image #{$img->id}.");
    }

    private function normalizeBytesToPng(string $rawBytes): string
    {
        $gd = @imagecreatefromstring($rawBytes);
        if ($gd === false) {
            throw new RuntimeException('Unable to decode source product image.');
        }

        $w = imagesx($gd);
        $h = imagesy($gd);
        $maxSide = 1600;
        if (max($w, $h) > $maxSide) {
            $scale = $maxSide / max($w, $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $resized = imagecreatetruecolor($nw, $nh);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $gd, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($gd);
            $gd = $resized;
        }

        ob_start();
        imagepng($gd);
        $png = (string) ob_get_clean();
        imagedestroy($gd);

        if ($png === '') {
            throw new RuntimeException('Failed to normalize source image to PNG.');
        }

        return $png;
    }
}
