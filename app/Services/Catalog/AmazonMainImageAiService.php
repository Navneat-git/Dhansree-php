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
        ?Request $request = null
    ): array {
        $product->loadMissing(['category', 'options.values', 'variants']);
        $sourceImage->loadMissing(['productImageVariants', 'productImageOptionValues']);

        $sourceBytes = $this->readProductImageBytes($sourceImage);
        $sourcePng = $this->normalizeBytesToPng($sourceBytes);

        $isSquare = $this->isSquareCategory($product);
        $aspect = $isSquare ? 'square' : 'portrait';
        $prompt = $this->buildPrompt($product, $mode, $customPrompt, $isSquare);

        $result = $this->dispatchImageGeneration(
            sourcePngBytes: $sourcePng,
            prompt: $prompt,
            provider: $provider,
            aspect: $aspect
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
     * or one from the primary storefront photo if no color-specific photos exist).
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
        ?Request $request = null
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
        // one white-BG main image per distinct color rather than duplicating for every size.
        $sourcesByColorKey = [];
        foreach ($storefrontImages as $img) {
            $ovIds = $img->productImageOptionValues->pluck('option_value_id')->map(fn($v) => (int) $v)->sort()->values()->all();
            if (!empty($ovIds)) {
                $key = 'ov:' . implode(',', $ovIds);
                if (!isset($sourcesByColorKey[$key])) {
                    $sourcesByColorKey[$key] = $img;
                }
            }
        }
        if (empty($sourcesByColorKey)) {
            $sourcesByColorKey['primary'] = $storefrontImages->first();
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

        foreach ($sourcesByColorKey as $key => $srcImg) {
            if (!$force && in_array($key, $existingKeys, true)) {
                $skipped++;
                continue;
            }

            try {
                $res = $this->generateFromProductImage(
                    product: $product,
                    sourceImage: $srcImg,
                    provider: $provider,
                    mode: $mode,
                    customPrompt: $customPrompt,
                    adminUserId: $adminUserId,
                    request: $request
                );
                $generated[] = $res['image'];
            } catch (\Throwable $e) {
                $errors[] = "Product #{$product->id} image #{$srcImg->id}: " . $e->getMessage();
            }
        }

        return [
            'generated' => $generated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Dispatch image generation/edit request to Gemini or OpenAI with clean fallback.
     *
     * @return array{bytes: string, provider: string, model: string}
     */
    public function dispatchImageGeneration(
        string $sourcePngBytes,
        string $prompt,
        string $provider = 'auto',
        string $aspect = 'portrait'
    ): array {
        $p = strtolower(trim($provider));
        $geminiKey = trim((string) config('services.gemini.api_key', ''));
        $openaiKey = trim((string) config('services.openai.api_key', ''));

        if ($p === 'gemini') {
            if ($geminiKey === '') {
                throw new RuntimeException('GEMINI_API_KEY is not configured on the server.');
            }
            return $this->callGeminiImageApi($geminiKey, $sourcePngBytes, $prompt, $aspect);
        }

        if ($p === 'openai' || $p === 'chatgpt') {
            if ($openaiKey === '') {
                throw new RuntimeException('OPENAI_API_KEY is not configured on the server.');
            }
            return $this->callOpenAiImageEditApi($openaiKey, $sourcePngBytes, $prompt, $aspect);
        }

        // Auto order: try configured default provider first, fall back to the other if available
        $preferred = strtolower(trim((string) config('services.ai_generator.provider', 'gemini')));
        $order = $preferred === 'openai' ? ['openai', 'gemini'] : ['gemini', 'openai'];

        $errors = [];
        foreach ($order as $candidate) {
            if ($candidate === 'gemini' && $geminiKey !== '') {
                try {
                    return $this->callGeminiImageApi($geminiKey, $sourcePngBytes, $prompt, $aspect);
                } catch (\Throwable $e) {
                    $errors[] = 'Gemini: ' . $e->getMessage();
                }
            } elseif ($candidate === 'openai' && $openaiKey !== '') {
                try {
                    return $this->callOpenAiImageEditApi($openaiKey, $sourcePngBytes, $prompt, $aspect);
                } catch (\Throwable $e) {
                    $errors[] = 'OpenAI: ' . $e->getMessage();
                }
            }
        }

        if (empty($errors)) {
            throw new RuntimeException('Neither GEMINI_API_KEY nor OPENAI_API_KEY is configured for AI image generation.');
        }

        throw new RuntimeException(implode(' | ', $errors));
    }

    /**
     * Call Google Gemini Image API (Nano Banana 2 / Nano Banana / Nano Banana Pro).
     *
     * @return array{bytes: string, provider: string, model: string}
     */
    private function callGeminiImageApi(string $apiKey, string $sourcePngBytes, string $prompt, string $aspect): array
    {
        $primary = trim((string) config('services.gemini.image_model', 'gemini-3.1-flash-image'));
        $fallbacks = array_filter(array_map('trim', explode(',', (string) config('services.gemini.image_fallback_models', 'gemini-2.5-flash-image,gemini-3-pro-image'))));
        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = max(60, (int) config('services.gemini.timeout', 120));
        $aspectRatio = $aspect === 'square' ? '1:1' : '3:4';

        $lastError = 'Gemini image generation failed.';

        foreach ($models as $model) {
            $endpoint = $baseUrl . '/models/' . $model . ':generateContent';

            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            [
                                'inlineData' => [
                                    'mimeType' => 'image/png',
                                    'data' => base64_encode($sourcePngBytes),
                                ],
                            ],
                            [
                                'text' => $prompt,
                            ],
                        ],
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
     * Call OpenAI Images Edit API (/v1/images/edits) with reference garment/product image.
     *
     * @return array{bytes: string, provider: string, model: string}
     */
    private function callOpenAiImageEditApi(string $apiKey, string $sourcePngBytes, string $prompt, string $aspect): array
    {
        $primary = trim((string) config('services.openai.image_model', 'gpt-image-2'));
        $fallbacks = array_filter(array_map('trim', explode(',', (string) config('services.openai.image_fallback_models', 'gpt-image-2.6-sunburst,gpt-image-2.5-sunburst'))));
        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));

        $endpoint = trim((string) config('services.openai.images_edits_url', 'https://api.openai.com/v1/images/edits'));
        $timeout = max(60, (int) config('services.openai.timeout', 120));
        $size = $aspect === 'square' ? '1024x1024' : '1024x1536';

        $lastError = 'OpenAI image generation failed.';

        foreach ($models as $model) {
            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->timeout($timeout)
                    ->connectTimeout(15)
                    ->attach('image', $sourcePngBytes, 'product.png', ['Content-Type' => 'image/png'])
                    ->post($endpoint, [
                        'model' => $model,
                        'prompt' => $prompt,
                        'size' => $size,
                        'quality' => 'high',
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

    private function buildPrompt(Product $product, string $mode, string $customPrompt, bool $isSquare): string
    {
        $catName = $product->category?->name ?? ($isSquare ? 'Home Textiles / Jewellery' : 'Women Ethnic Wear');
        $extra = trim($customPrompt);
        $extraBlock = $extra !== '' ? "\nAdditional merchant instructions: {$extra}" : '';

        if ($mode === 'white_bg_clean') {
            return <<<PROMPT
Edit the provided product reference photograph to strictly comply with Amazon India MAIN listing image requirements for "{$product->name}" ({$catName}):
1. PURE WHITE BACKGROUND: Completely remove the existing studio/room/colored background and place the product onto a 100% pure seamless solid white (#FFFFFF) background. Only a very subtle soft contact shadow directly underneath is allowed; no grey walls, no floor seams, no props, no text, no watermarks.
2. FULL UNCROPED FRAMING: Every part of the product (including bottom hems, dupatta edges, corners, or clasps) MUST be completely visible and centered inside the frame with clean pure white margin around all 4 sides. Never clip or crop any part of the product.
3. 100% EXACT PRODUCT FIDELITY: Keep the exact product design, fabric color shades, print motifs, embroidery, lace, borders, and textures identical to the reference image without altering or hallucinating details.{$extraBlock}
PROMPT;
        }

        if ($isSquare) {
            return <<<PROMPT
Create a crisp Amazon India e-commerce MAIN listing photograph for "{$product->name}" ({$catName}) using the exact item in the reference photo:
1. PURE WHITE BACKGROUND: Place the product on a 100% pure solid white (#FFFFFF) seamless studio background with zero text, logos, badges, props, or borders.
2. FULL UNCROPED PRODUCT: Show the complete item neatly styled and centered with clean pure white margin on all 4 sides so zero edges are cut off.
3. 100% EXACT DESIGN & COLOR PRESERVATION: Preserve the exact fabric pattern, print colors, borders, weave, stones, and craftsmanship from the reference photo without changing any design detail.{$extraBlock}
PROMPT;
        }

        return <<<PROMPT
Create a professional Amazon India e-commerce MAIN catalog photograph of an Indian female fashion model wearing the EXACT outfit shown in the reference image ("{$product->name}" - {$catName}):
1. PURE WHITE STUDIO BACKGROUND: Seamless 100% pure white (#FFFFFF) background with soft natural studio lighting and only a light natural shadow under her feet. Zero props, zero backdrop furniture, zero text or watermarks.
2. FULL-LENGTH UNCROPED FRAMING: Show the model full-body head-to-toe in a clean front-facing standing pose with comfortable pure-white padding above her head, below her footwear, and on both left and right sides so NO portion of the kurta, sleeves, dupatta, farshi/salwar pant, or head is cropped or touches the edges.
3. STRICT PRODUCT PRESERVATION (CRITICAL): You may change/adjust the model face and standing pose for clean full-body framing, BUT the outfit itself (kurta, bottom wear, dupatta) MUST keep the exact same fabric texture, color shade, embroidery motifs, neckline pattern, sleeve work, prints, borders, and proportions as the reference photo. Do not recolor, simplify, or alter the outfit design.{$extraBlock}
PROMPT;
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
