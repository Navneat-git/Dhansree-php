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
 * Integrates with Google Gemini generateContent API (v1beta)
 * using strict Structured Outputs (responseJsonSchema) and multimodal inlineData images.
 */
class GeminiProductListingService
{
    public function __construct(
        private readonly ?AiProductLearningService $learningService = null,
    ) {}

    private function learning(): AiProductLearningService
    {
        return $this->learningService ?? app(AiProductLearningService::class);
    }

    public function configuredModel(): string
    {
        $model = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
        $model = preg_replace('#^models/#', '', $model) ?? $model;

        return $model !== '' ? $model : 'gemini-3.5-flash-lite';
    }

    /**
     * Ordered list of fallback Gemini models used automatically when the primary model
     * encounters transient high-demand (503) or gateway availability errors.
     *
     * @return string[]
     */
    public function configuredFallbackModels(): array
    {
        $raw = (string) config('services.gemini.fallback_models', '');
        $primary = $this->configuredModel();
        $list = [];

        foreach (explode(',', $raw) as $item) {
            $clean = preg_replace('#^models/#', '', trim($item)) ?? '';
            if ($clean !== '' && $clean !== $primary && !in_array($clean, $list, true)) {
                $list[] = $clean;
            }
        }

        return $list;
    }

    public function configuredTimeout(): int
    {
        $timeout = (int) config('services.gemini.timeout', 120);

        return max(15, min($timeout, 300));
    }

    public function baseUrl(): string
    {
        $base = trim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'));

        return rtrim($base !== '' ? $base : 'https://generativelanguage.googleapis.com/v1beta', '/');
    }

    public function generateEndpoint(?string $model = null): string
    {
        $resolvedModel = $model !== null && trim($model) !== ''
            ? preg_replace('#^models/#', '', trim($model))
            : $this->configuredModel();

        return $this->baseUrl() . '/models/' . $resolvedModel . ':generateContent';
    }

    public function hasApiKey(): bool
    {
        return $this->resolveApiKey() !== '';
    }

    /**
     * Generate or section-regenerate structured Dhansree product listing fields via Gemini.
     *
     * @param array<string, mixed> $optionalDetails
     * @param array<int, array{mime: string, data_url: string, base64?: string, label?: string}> $imageInputs
     * @param array<string, mixed> $existingDraft
     * @return array{category: string, model: string, learned_examples_count: int, product: array<string, string>}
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
            throw new RuntimeException('Gemini API key is not configured. Please set GEMINI_API_KEY in the server environment.');
        }

        $supplierDescription = trim($supplierDescription);
        if ($supplierDescription === '' && empty($imageInputs)) {
            throw new InvalidArgumentException('Please provide supplier product details or upload at least one product image.');
        }

        $timeout = $this->configuredTimeout();
        $candidateModels = array_merge([$this->configuredModel()], $this->configuredFallbackModels());

        $learnedExamples = $this->learning()->examplesForPrompt($cat);
        $learningContext = $this->learning()->buildLearningContextBlock($cat);

        $systemPrompt = AiProductSchemaRegistry::buildSystemPrompt($cat, $targetSection);
        $userParts = $this->buildUserParts(
            $cat,
            $supplierDescription,
            $optionalDetails,
            $imageInputs,
            $targetSection,
            $existingDraft,
            $learningContext
        );

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemPrompt],
                ],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $userParts,
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.25,
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => AiProductSchemaRegistry::buildStrictJsonSchema($cat),
            ],
        ];

        $usedModel = $candidateModels[0];
        $body = null;
        $lastTransientException = null;

        foreach ($candidateModels as $index => $model) {
            $usedModel = $model;
            $endpoint = $this->generateEndpoint($model);

            try {
                $body = $this->requestModel($endpoint, $apiKey, $payload, $timeout, $cat, $model);
                $lastTransientException = null;
                break;
            } catch (RuntimeException $e) {
                $isLastModel = $index === count($candidateModels) - 1;
                if (!$isLastModel && $this->isTransientRetryableMessage($e->getMessage())) {
                    Log::info('Gemini primary/current model unavailable; trying next fallback model', [
                        'failed_model' => $model,
                        'next_model' => $candidateModels[$index + 1],
                        'reason' => $e->getMessage(),
                    ]);
                    $lastTransientException = $e;
                    continue;
                }
                throw $e;
            }
        }

        if ($lastTransientException !== null || !is_array($body)) {
            throw $lastTransientException ?? new RuntimeException('Gemini failed to return a valid response.');
        }

        $parsed = $this->extractAndValidateStructuredJson($cat, $body, $usedModel);
        $parsed = AiProductSchemaRegistry::applyExplicitOptionalOverrides($cat, $parsed, $optionalDetails);

        if ($targetSection !== 'all' && !empty($existingDraft)) {
            $parsed = AiProductSchemaRegistry::mergeRegeneratedSection($cat, $existingDraft, $parsed, $targetSection);
        }

        return [
            'category' => $cat,
            'model' => $usedModel,
            'learned_examples_count' => $learnedExamples->count(),
            'product' => $parsed,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    protected function requestModel(
        string $endpoint,
        string $apiKey,
        array $payload,
        int $timeout,
        string $cat,
        string $model
    ): array {
        $httpOptions = [];
        if (defined('CURL_IPRESOLVE_V4') && defined('CURLOPT_IPRESOLVE')) {
            // Avoid IPv6 handshake hangs observed against generativelanguage.googleapis.com on Lightsail
            $httpOptions['curl'] = [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4];
        }

        try {
            $request = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->connectTimeout(15);

            if (!empty($httpOptions)) {
                $request = $request->withOptions($httpOptions);
            }

            $response = $request->post($endpoint, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Gemini API network timeout or connection error', [
                'category' => $cat,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Unable to reach Gemini right now (network timeout or connection error). Please try again in a moment.');
        } catch (\Throwable $e) {
            Log::error('Gemini API unexpected HTTP failure', [
                'category' => $cat,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Failed while communicating with Gemini API. Please try again.');
        }

        if (!$response->successful()) {
            $this->handleHttpError($response->status(), $response->json(), $cat, $model);
        }

        $body = $response->json();
        if (!is_array($body)) {
            Log::warning('Gemini API returned non-JSON payload', [
                'category' => $cat,
                'model' => $model,
                'status' => $response->status(),
            ]);
            throw new RuntimeException('Gemini returned an unreadable response format. Please retry.');
        }

        return $body;
    }

    protected function isTransientRetryableMessage(string $message): bool
    {
        return str_contains($message, 'HTTP 503')
            || str_contains($message, 'temporary high demand')
            || str_contains($message, 'temporarily unavailable')
            || str_contains($message, 'network timeout');
    }

    protected function resolveApiKey(): string
    {
        $envKey = trim((string) config('services.gemini.api_key', ''));
        if ($envKey !== '') {
            return $envKey;
        }

        $videoKey = trim((string) config('video_studio.google_video.api_key', ''));
        if ($videoKey !== '') {
            return $videoKey;
        }

        try {
            return trim((string) SocialSetting::get('gemini_api_key', ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Build Gemini contents[0].parts array combining text prompt + base64 inlineData images.
     *
     * @param array<string, mixed> $optionalDetails
     * @param array<int, array{mime: string, data_url: string, base64?: string, label?: string}> $imageInputs
     * @param array<string, mixed> $existingDraft
     * @return array<int, array<string, mixed>>
     */
    protected function buildUserParts(
        string $category,
        string $supplierDescription,
        array $optionalDetails,
        array $imageInputs,
        string $targetSection,
        array $existingDraft,
        string $learningContext = ''
    ): array {
        $textPrompt = AiProductSchemaRegistry::buildUserPromptText(
            $category,
            $supplierDescription,
            $optionalDetails,
            count($imageInputs),
            $targetSection,
            $existingDraft,
            $learningContext
        );

        $parts = [
            ['text' => $textPrompt],
        ];

        foreach ($imageInputs as $img) {
            $mime = trim((string) ($img['mime'] ?? 'image/jpeg'));
            $base64 = trim((string) ($img['base64'] ?? ''));

            if ($base64 === '' && !empty($img['data_url'])) {
                if (preg_match('#^data:([^;]+);base64,(.+)$#s', (string) $img['data_url'], $m)) {
                    $mime = $m[1];
                    $base64 = trim($m[2]);
                }
            }

            if ($base64 !== '') {
                $parts[] = [
                    'inlineData' => [
                        'mimeType' => $mime !== '' ? $mime : 'image/jpeg',
                        'data' => $base64,
                    ],
                ];
            }
        }

        return $parts;
    }

    /**
     * Extract structured JSON cleanly from Gemini response and validate strict schema compliance.
     *
     * @param array<string, mixed> $body
     * @return array<string, string>
     */
    protected function extractAndValidateStructuredJson(string $category, array $body, string $model): array
    {
        if (!empty($body['error']) && is_array($body['error'])) {
            $errMsg = trim((string) ($body['error']['message'] ?? 'Unknown Gemini API error'));
            Log::warning('Gemini API payload error field', ['category' => $category, 'model' => $model, 'error' => $errMsg]);
            throw new RuntimeException("Gemini error: {$errMsg}");
        }

        $blockReason = trim((string) ($body['promptFeedback']['blockReason'] ?? ''));
        if ($blockReason !== '') {
            Log::warning('Gemini API prompt blocked', ['category' => $category, 'model' => $model, 'reason' => $blockReason]);
            throw new RuntimeException("Gemini declined to process this request ({$blockReason}).");
        }

        $candidate = $body['candidates'][0] ?? null;
        if (!is_array($candidate)) {
            Log::warning('Gemini API returned zero candidates', ['category' => $category, 'model' => $model]);
            throw new RuntimeException('Gemini returned no generated candidates. Nothing was saved — please retry.');
        }

        $finishReason = strtoupper(trim((string) ($candidate['finishReason'] ?? 'STOP')));
        if ($finishReason === 'MAX_TOKENS') {
            Log::warning('Gemini API response truncated due to MAX_TOKENS', ['category' => $category, 'model' => $model]);
            throw new RuntimeException('Gemini response was incomplete (token limit reached). Nothing was saved — please retry.');
        }

        if (in_array($finishReason, ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY'], true)) {
            Log::warning('Gemini API candidate refused', ['category' => $category, 'model' => $model, 'finishReason' => $finishReason]);
            throw new RuntimeException("Gemini declined to generate content ({$finishReason}). Please adjust images or description and retry.");
        }

        if ($finishReason !== '' && $finishReason !== 'STOP') {
            Log::warning('Gemini API unexpected finishReason', ['category' => $category, 'model' => $model, 'finishReason' => $finishReason]);
            throw new RuntimeException("Gemini response was incomplete ({$finishReason}). Nothing was saved — please retry.");
        }

        $rawText = '';
        $parts = $candidate['content']['parts'] ?? [];
        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (!is_array($part) || !empty($part['thought'])) {
                    continue;
                }
                if (isset($part['text']) && is_string($part['text'])) {
                    $rawText .= $part['text'];
                }
            }
        }

        $rawText = trim($rawText);
        if ($rawText === '') {
            Log::warning('Gemini API returned empty text content', ['category' => $category, 'model' => $model]);
            throw new RuntimeException('Gemini returned empty content. Please verify the model configuration or try again.');
        }

        $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $rawText) ?? $rawText;

        try {
            $decoded = json_decode($rawText, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            Log::warning('Gemini API returned invalid JSON', [
                'category' => $category,
                'model' => $model,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('Gemini returned invalid JSON data. Nothing was saved — please retry.');
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Gemini returned unexpected JSON structure.');
        }

        $expectedKeys = AiProductSchemaRegistry::csvHeaders($category);
        $extraKeys = array_diff(array_keys($decoded), $expectedKeys);
        if (!empty($extraKeys)) {
            throw new RuntimeException('Gemini returned unexpected fields outside the schema (' . implode(', ', $extraKeys) . ').');
        }

        return AiProductSchemaRegistry::validateAndNormalizeProduct($category, $decoded);
    }

    /**
     * Map Gemini API HTTP failure codes into clear, actionable admin messages without leaking API keys.
     *
     * @param mixed $errorBody
     */
    protected function handleHttpError(int $status, mixed $errorBody, string $category, string $model): never
    {
        $apiMsg = is_array($errorBody) ? trim((string) ($errorBody['error']['message'] ?? '')) : '';
        $apiStatus = is_array($errorBody) ? trim((string) ($errorBody['error']['status'] ?? '')) : '';

        Log::warning('Gemini API HTTP error', [
            'status' => $status,
            'api_status' => $apiStatus,
            'category' => $category,
            'model' => $model,
            'message' => $apiMsg,
        ]);

        if (in_array($status, [401, 403], true) || stripos($apiMsg, 'API key') !== false) {
            throw new RuntimeException('Gemini authentication failed (invalid or unauthorized API key). Please check GEMINI_API_KEY.');
        }

        if ($status === 429 || $apiStatus === 'RESOURCE_EXHAUSTED') {
            throw new RuntimeException('Gemini rate limit or free-tier quota reached. Please wait a moment and try again.' . ($apiMsg ? " ({$apiMsg})" : ''));
        }

        if (in_array($status, [400, 404, 422], true)) {
            if (stripos($apiMsg, 'image') !== false || stripos($apiMsg, 'inlineData') !== false) {
                throw new RuntimeException("Gemini rejected an uploaded image input: {$apiMsg}");
            }
            if (stripos($apiMsg, 'model') !== false || $status === 404) {
                throw new RuntimeException("Gemini model '{$model}' could not be used: " . ($apiMsg ?: "HTTP {$status}"));
            }
            throw new RuntimeException('Invalid request to Gemini API: ' . ($apiMsg ?: "HTTP {$status}"));
        }

        if ($status === 503 || $apiStatus === 'UNAVAILABLE') {
            throw new RuntimeException('Gemini is experiencing temporary high demand (HTTP 503). Please wait a few seconds and retry.');
        }

        if ($status >= 500) {
            throw new RuntimeException("Gemini service is temporarily unavailable (HTTP {$status}). Please try again shortly.");
        }

        throw new RuntimeException('Gemini API error: ' . ($apiMsg ?: "HTTP {$status}"));
    }
}
