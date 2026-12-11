<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Models\SocialSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Integrates with the official OpenAI Responses API (POST /v1/responses)
 * using strict Structured Outputs (json_schema) and vision image inputs.
 */
class OpenAiProductListingService
{
    public function configuredModel(): string
    {
        $model = trim((string) config('services.openai.model', 'gpt-6.2-sol'));

        return $model !== '' ? $model : 'gpt-6.2-sol';
    }

    public function configuredTimeout(): int
    {
        $timeout = (int) config('services.openai.timeout', 120);

        return max(15, min($timeout, 300));
    }

    public function responsesEndpoint(): string
    {
        return trim((string) config('services.openai.responses_url', 'https://api.openai.com/v1/responses'));
    }

    /**
     * Generate or section-regenerate structured Dhansree product listing fields.
     *
     * @param array<string, mixed> $optionalDetails
     * @param array<int, array{mime: string, data_url: string, label?: string}> $imageInputs
     * @param array<string, mixed> $existingDraft
     * @return array{category: string, model: string, product: array<string, string>}
     */
    public function generateListing(
        string $category,
        string $supplierDescription,
        array $optionalDetails = [],
        array $imageInputs = [],
        string $targetSection = 'all',
        array $existingDraft = []
    ): array {
        $cat = AiProductSchemaRegistry::normalizeCategory($category);
        $apiKey = $this->resolveApiKey();
        if ($apiKey === '') {
            throw new RuntimeException('OpenAI API key is not configured. Please set OPENAI_API_KEY in the server environment.');
        }

        $supplierDescription = trim($supplierDescription);
        if ($supplierDescription === '' && empty($imageInputs)) {
            throw new InvalidArgumentException('Please provide supplier product details or upload at least one product image.');
        }

        $model = $this->configuredModel();
        $timeout = $this->configuredTimeout();
        $endpoint = $this->responsesEndpoint();

        $systemPrompt = AiProductSchemaRegistry::buildSystemPrompt($cat, $targetSection);
        $userContent = $this->buildUserContentParts(
            $cat,
            $supplierDescription,
            $optionalDetails,
            $imageInputs,
            $targetSection,
            $existingDraft
        );

        $payload = [
            'model' => $model,
            'input' => [
                [
                    'role' => 'system',
                    'content' => [
                        [
                            'type' => 'input_text',
                            'text' => $systemPrompt,
                        ],
                    ],
                ],
                [
                    'role' => 'user',
                    'content' => $userContent,
                ],
            ],
            'text' => [
                'format' => [
                    'type' => 'json_schema',
                    'name' => 'dhansree_' . $cat . '_listing',
                    'strict' => true,
                    'schema' => AiProductSchemaRegistry::buildStrictJsonSchema($cat),
                ],
            ],
        ];

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->connectTimeout(15)
                ->post($endpoint, $payload);
        } catch (ConnectionException $e) {
            Log::warning('OpenAI Responses API network timeout or connection error', [
                'category' => $cat,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Unable to reach OpenAI right now (network timeout or connection error). Please try again in a moment.');
        } catch (\Throwable $e) {
            Log::error('OpenAI Responses API unexpected HTTP failure', [
                'category' => $cat,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Failed while communicating with OpenAI API. Please try again.');
        }

        if (!$response->successful()) {
            $this->handleHttpError($response->status(), $response->json(), $cat, $model);
        }

        $body = $response->json();
        if (!is_array($body)) {
            Log::warning('OpenAI Responses API returned non-JSON payload', [
                'category' => $cat,
                'model' => $model,
                'status' => $response->status(),
            ]);
            throw new RuntimeException('OpenAI returned an unreadable response format. Please retry.');
        }

        $parsed = $this->extractAndValidateStructuredJson($cat, $body, $model);

        // Enforce explicit optional inputs if provided and AI omitted/altered them
        $parsed = $this->applyExplicitOptionalOverrides($cat, $parsed, $optionalDetails);

        // If regenerating a specific section, keep all manually edited fields in other sections intact
        if ($targetSection !== 'all' && !empty($existingDraft)) {
            $parsed = $this->mergeRegeneratedSection($cat, $existingDraft, $parsed, $targetSection);
        }

        return [
            'category' => $cat,
            'model' => $model,
            'product' => $parsed,
        ];
    }

    protected function resolveApiKey(): string
    {
        $envKey = trim((string) config('services.openai.api_key', ''));
        if ($envKey !== '') {
            return $envKey;
        }

        try {
            return trim((string) SocialSetting::get('openai_api_key', ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Build Responses API multi-modal user content (prompt text + ordered input_image blocks).
     *
     * @param array<string, mixed> $optionalDetails
     * @param array<int, array{mime: string, data_url: string, label?: string}> $imageInputs
     * @param array<string, mixed> $existingDraft
     * @return array<int, array<string, mixed>>
     */
    protected function buildUserContentParts(
        string $category,
        string $supplierDescription,
        array $optionalDetails,
        array $imageInputs,
        string $targetSection,
        array $existingDraft
    ): array {
        $label = AiProductSchemaRegistry::categoryLabel($category);
        $optionalLines = [];

        $optionalMap = [
            'selling_price' => 'Selling Price (INR, reference only — do not invent if omitted)',
            'mrp' => 'MRP (INR, reference only)',
            'colours' => 'Available Colours / Designs',
            'sizes' => 'Available Sizes',
            'weight_grams' => 'Weight in grams (use for estimated_weight_grams)',
            'hsn_code' => 'HSN Code (use for hsn_code)',
            'gst_rate' => 'GST Rate (percentage or bps; store in gst_rate_bps e.g. 5% -> 500)',
            'category_slug' => 'Preferred Category Slug',
            'sku' => 'Product SKU (reference only; do not embed unnecessary code clutter in name)',
        ];

        foreach ($optionalMap as $key => $title) {
            $val = trim((string) ($optionalDetails[$key] ?? ''));
            if ($val !== '') {
                $optionalLines[] = "- {$title}: {$val}";
            }
        }

        $optionalBlock = !empty($optionalLines)
            ? implode("\n", $optionalLines)
            : 'None provided.';

        $textPrompt = "Main Product Category: {$label}\n\n"
            . "Supplier Product Description:\n"
            . ($supplierDescription !== '' ? $supplierDescription : '(No text description supplied — rely strictly on visible visual attributes in the uploaded images and leave non-visible details as "".)')
            . "\n\nOptional Admin Details:\n{$optionalBlock}\n";

        if (!empty($imageInputs)) {
            $textPrompt .= "\nUploaded Product Images Count: " . count($imageInputs) . " (Image 1 is the primary product image).\n";
        }

        if ($targetSection !== 'all' && !empty($existingDraft)) {
            $groups = AiProductSchemaRegistry::sectionGroups($category);
            $sectionFields = $groups[$targetSection]['fields'] ?? [];
            $textPrompt .= "\nSection to Regenerate: {$targetSection} (" . implode(', ', $sectionFields) . ")\n";
            $textPrompt .= "Current Edited Draft Context (preserve verified values in untouched fields):\n"
                . json_encode($existingDraft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $parts = [
            [
                'type' => 'input_text',
                'text' => $textPrompt,
            ],
        ];

        foreach ($imageInputs as $img) {
            if (!empty($img['data_url'])) {
                $parts[] = [
                    'type' => 'input_image',
                    'image_url' => $img['data_url'],
                ];
            }
        }

        return $parts;
    }

    /**
     * Extract JSON text cleanly from Responses API output and validate strict schema compliance.
     *
     * @param array<string, mixed> $body
     * @return array<string, string>
     */
    protected function extractAndValidateStructuredJson(string $category, array $body, string $model): array
    {
        if (!empty($body['error']) && is_array($body['error'])) {
            $errMsg = trim((string) ($body['error']['message'] ?? 'Unknown OpenAI API error'));
            Log::warning('OpenAI Responses API payload error field', ['category' => $category, 'model' => $model, 'error' => $errMsg]);
            throw new RuntimeException("OpenAI error: {$errMsg}");
        }

        $status = strtolower((string) ($body['status'] ?? 'completed'));
        if ($status === 'incomplete') {
            $reason = (string) ($body['incomplete_details']['reason'] ?? 'response truncated or timed out');
            Log::warning('OpenAI Responses API returned incomplete status', ['category' => $category, 'model' => $model, 'reason' => $reason]);
            throw new RuntimeException("OpenAI response was incomplete ({$reason}). Nothing was saved — please retry.");
        }

        // Check for model refusals and collect text blocks
        $rawText = '';
        if (isset($body['output_text']) && is_string($body['output_text']) && trim($body['output_text']) !== '') {
            $rawText = trim($body['output_text']);
        }

        if (!empty($body['output']) && is_array($body['output'])) {
            foreach ($body['output'] as $outputItem) {
                if (!is_array($outputItem)) {
                    continue;
                }
                if (($outputItem['status'] ?? '') === 'incomplete') {
                    throw new RuntimeException('OpenAI output item was incomplete. Please try generating again.');
                }
                if (!empty($outputItem['content']) && is_array($outputItem['content'])) {
                    foreach ($outputItem['content'] as $contentBlock) {
                        if (!is_array($contentBlock)) {
                            continue;
                        }
                        if (($contentBlock['type'] ?? '') === 'refusal') {
                            $refusalMsg = trim((string) ($contentBlock['refusal'] ?? 'Model declined this request.'));
                            Log::warning('OpenAI Responses API model refusal', ['category' => $category, 'model' => $model, 'refusal' => $refusalMsg]);
                            throw new RuntimeException("OpenAI declined to generate content: {$refusalMsg}");
                        }
                        if (($contentBlock['type'] ?? '') === 'output_text' && is_string($contentBlock['text'] ?? null) && $rawText === '') {
                            $rawText = trim($contentBlock['text']);
                        }
                    }
                }
            }
        }

        if ($rawText === '') {
            Log::warning('OpenAI Responses API returned empty output text', ['category' => $category, 'model' => $model]);
            throw new RuntimeException('OpenAI returned empty content. Please verify the model configuration or try again.');
        }

        // Strip accidental markdown fences if any non-strict fallback occurred
        $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $rawText) ?? $rawText;

        try {
            $decoded = json_decode($rawText, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            Log::warning('OpenAI Responses API returned invalid JSON', [
                'category' => $category,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('OpenAI returned invalid JSON data. Nothing was saved — please retry.');
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('OpenAI returned unexpected JSON structure.');
        }

        // Verify strict schema keys match expected fields exactly (reject unexpected keys)
        $expectedKeys = AiProductSchemaRegistry::csvHeaders($category);
        $extraKeys = array_diff(array_keys($decoded), $expectedKeys);
        if (!empty($extraKeys)) {
            throw new RuntimeException('OpenAI returned unexpected fields outside the schema (' . implode(', ', $extraKeys) . ').');
        }

        return AiProductSchemaRegistry::validateAndNormalizeProduct($category, $decoded);
    }

    /**
     * Map OpenAI API HTTP failure codes into clear, actionable admin error messages without leaking API keys.
     *
     * @param mixed $errorBody
     */
    protected function handleHttpError(int $status, mixed $errorBody, string $category, string $model): never
    {
        $apiMsg = is_array($errorBody) ? trim((string) ($errorBody['error']['message'] ?? '')) : '';
        $apiCode = is_array($errorBody) ? trim((string) ($errorBody['error']['code'] ?? '')) : '';

        Log::warning('OpenAI Responses API HTTP error', [
            'status' => $status,
            'code' => $apiCode,
            'category' => $category,
            'model' => $model,
            'message' => $apiMsg,
        ]);

        if (in_array($status, [401, 403], true)) {
            throw new RuntimeException('OpenAI authentication failed (invalid or unauthorized API key). Please check OPENAI_API_KEY.');
        }

        if ($status === 429) {
            throw new RuntimeException('OpenAI rate limit or quota reached. Please wait a moment and try again.' . ($apiMsg ? " ({$apiMsg})" : ''));
        }

        if (in_array($status, [400, 404, 422], true)) {
            if (stripos($apiMsg, 'image') !== false) {
                throw new RuntimeException("OpenAI rejected an uploaded image input: {$apiMsg}");
            }
            if (stripos($apiMsg, 'model') !== false || $status === 404) {
                throw new RuntimeException("OpenAI model '{$model}' could not be used: " . ($apiMsg ?: "HTTP {$status}"));
            }
            throw new RuntimeException('Invalid request to OpenAI API: ' . ($apiMsg ?: "HTTP {$status}"));
        }

        if ($status >= 500) {
            throw new RuntimeException("OpenAI service is temporarily unavailable (HTTP {$status}). Please try again shortly.");
        }

        throw new RuntimeException('OpenAI API error: ' . ($apiMsg ?: "HTTP {$status}"));
    }

    /**
     * Preserve explicit optional inputs entered by the admin (HSN, GST, weight, category slug).
     *
     * @param array<string, string> $product
     * @param array<string, mixed> $optionalDetails
     * @return array<string, string>
     */
    protected function applyExplicitOptionalOverrides(string $category, array $product, array $optionalDetails): array
    {
        $optCat = trim((string) ($optionalDetails['category_slug'] ?? ''));
        if ($optCat !== '') {
            $product['category_slug'] = AiProductSchemaRegistry::normalizeSlug($optCat);
        }

        $optHsn = preg_replace('/[^\d]/', '', trim((string) ($optionalDetails['hsn_code'] ?? ''))) ?? '';
        if ($optHsn !== '') {
            $product['hsn_code'] = mb_substr($optHsn, 0, 8);
        }

        $optGstRaw = trim((string) ($optionalDetails['gst_rate'] ?? ''));
        if ($optGstRaw !== '' && is_numeric(str_replace('%', '', $optGstRaw))) {
            $num = (float) str_replace('%', '', $optGstRaw);
            // Convert percentage like "5" or "12" to basis points (500, 1200) unless already bps (>=100)
            $bps = $num > 0 && $num < 100 ? (int) round($num * 100) : (int) round($num);
            $product['gst_rate_bps'] = (string) $bps;
        }

        $optWeight = preg_replace('/[^\d]/', '', trim((string) ($optionalDetails['weight_grams'] ?? ''))) ?? '';
        if ($optWeight !== '') {
            $product['estimated_weight_grams'] = $optWeight;
        }

        $optColours = trim((string) ($optionalDetails['colours'] ?? ''));
        if ($optColours !== '') {
            $targetColKey = $category === AiProductSchemaRegistry::CATEGORY_WOMEN ? 'color_options' : 'design_options';
            if ($product[$targetColKey] === '') {
                $product[$targetColKey] = $optColours;
            }
        }

        $optSizes = trim((string) ($optionalDetails['sizes'] ?? ''));
        if ($optSizes !== '' && $product['size_options'] === '') {
            $product['size_options'] = $optSizes;
        }

        return $product;
    }

    /**
     * When regenerating one section, replace ONLY that section's fields onto the admin's current edited draft.
     *
     * @param array<string, mixed> $existingDraft
     * @param array<string, string> $freshProduct
     * @return array<string, string>
     */
    protected function mergeRegeneratedSection(string $category, array $existingDraft, array $freshProduct, string $targetSection): array
    {
        $groups = AiProductSchemaRegistry::sectionGroups($category);
        if (!isset($groups[$targetSection])) {
            return $freshProduct;
        }

        $merged = AiProductSchemaRegistry::validateAndNormalizeProduct(
            $category,
            array_merge($freshProduct, array_intersect_key($existingDraft, array_flip(AiProductSchemaRegistry::csvHeaders($category))))
        );

        foreach ($groups[$targetSection]['fields'] as $field) {
            if (array_key_exists($field, $freshProduct)) {
                $merged[$field] = $freshProduct[$field];
            }
        }

        return $merged;
    }
}
