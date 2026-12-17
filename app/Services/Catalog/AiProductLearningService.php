<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Models\AiListingLearningExample;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Manages few-shot learning memory for the AI Product Listing Generator.
 * Stores admin-reviewed and edited listings (including before/after diffs) per category
 * so Gemini adapts future titles, descriptions, SEO copy, specs, and FAQs to Dhansree's style.
 */
class AiProductLearningService
{
    /**
     * Save or update an approved listing example from the AI studio.
     *
     * @param array<string, mixed> $approvedProduct
     * @param array<string, mixed>|null $initialAiProduct
     * @param array<string, mixed> $optionalContext
     */
    public function recordApprovedExample(
        string $category,
        array $approvedProduct,
        ?array $initialAiProduct = null,
        ?string $supplierDescription = null,
        array $optionalContext = [],
        ?int $productId = null,
        ?int $adminUserId = null,
        bool $isPinned = false
    ): AiListingLearningExample {
        $cat = AiProductSchemaRegistry::normalizeCategory($category);
        $approved = AiProductSchemaRegistry::validateAndNormalizeProduct($cat, $approvedProduct);

        $normalizedInitial = null;
        if (is_array($initialAiProduct) && !empty($initialAiProduct)) {
            try {
                $normalizedInitial = AiProductSchemaRegistry::validateAndNormalizeProduct($cat, $initialAiProduct);
            } catch (Throwable) {
                $normalizedInitial = null;
            }
        }

        $editsSummary = $this->computeEditsSummary($cat, $normalizedInitial, $approved);
        $cleanSupplier = trim((string) $supplierDescription);

        $payload = [
            'category' => $cat,
            'admin_user_id' => $adminUserId,
            'product_id' => $productId,
            'product_title' => Str::limit($approved['name'] ?: 'Untitled Listing', 180, ''),
            'supplier_description' => $cleanSupplier !== '' ? Str::limit($cleanSupplier, 4000, '') : null,
            'optional_context_json' => !empty($optionalContext) ? $optionalContext : null,
            'initial_ai_json' => $normalizedInitial,
            'approved_output_json' => $approved,
            'edited_fields_summary' => $editsSummary,
        ];

        if ($productId !== null) {
            $existing = AiListingLearningExample::where('product_id', $productId)->first();
            if ($existing) {
                if ($normalizedInitial === null && is_array($existing->initial_ai_json)) {
                    $payload['initial_ai_json'] = $existing->initial_ai_json;
                    $payload['edited_fields_summary'] = $this->computeEditsSummary($cat, $existing->initial_ai_json, $approved);
                }
                $existing->update($payload);
                return $existing->fresh() ?? $existing;
            }
        }

        $payload['is_pinned'] = $isPinned;

        return AiListingLearningExample::create($payload);
    }

    /**
     * If a catalog product created via AI Generator is later edited in Admin Products Edit,
     * sync those refined edits back into the Gemini learning memory automatically.
     */
    public function syncFromUpdatedProduct(Product $product): void
    {
        try {
            if (!Schema::hasTable('ai_listing_learning_examples')) {
                return;
            }

            $example = AiListingLearningExample::where('product_id', $product->id)->first();
            if (!$example || !is_array($example->approved_output_json)) {
                return;
            }

            $cat = AiProductSchemaRegistry::normalizeCategory($example->category);
            $merged = $example->approved_output_json;
            $merged['name'] = (string) ($product->name ?? $merged['name'] ?? '');
            $merged['slug'] = (string) ($product->slug ?? $merged['slug'] ?? '');
            $merged['brand'] = (string) ($product->brand ?? $merged['brand'] ?? 'Dhansree');
            $merged['card_shape'] = strtoupper((string) ($product->card_shape?->value ?? $product->card_shape ?? $merged['card_shape'] ?? 'PORTRAIT'));
            $merged['hsn_code'] = (string) ($product->hsn_code ?? $merged['hsn_code'] ?? '');
            $merged['gst_rate_bps'] = $product->gst_rate_bps !== null ? (string) $product->gst_rate_bps : '';
            $merged['short_description'] = (string) ($product->short_description ?? $merged['short_description'] ?? '');
            $merged['description'] = (string) ($product->description ?? $merged['description'] ?? '');
            $merged['seo_title'] = (string) ($product->seo_title ?? $merged['seo_title'] ?? '');
            $merged['seo_description'] = (string) ($product->seo_description ?? $merged['seo_description'] ?? '');

            $normalized = AiProductSchemaRegistry::validateAndNormalizeProduct($cat, $merged);
            $editsSummary = $this->computeEditsSummary($cat, $example->initial_ai_json, $normalized);

            $example->update([
                'product_title' => Str::limit($normalized['name'] ?: $example->product_title, 180, ''),
                'approved_output_json' => $normalized,
                'edited_fields_summary' => $editsSummary,
            ]);
        } catch (Throwable) {
            // Non-blocking learning hook: never disrupt catalog product updates
        }
    }

    /**
     * Fetch top learned examples (pinned first, then most recently updated) for prompt injection.
     *
     * @return Collection<int, AiListingLearningExample>
     */
    public function examplesForPrompt(string $category, int $limit = 4): Collection
    {
        try {
            if (!Schema::hasTable('ai_listing_learning_examples')) {
                return collect();
            }

            $cat = AiProductSchemaRegistry::normalizeCategory($category);

            return AiListingLearningExample::forCategory($cat)
                ->limit(max(1, min($limit, 6)))
                ->get();
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * Build compact, high-signal few-shot prompt guidance from the admin's saved/edited listings.
     */
    public function buildLearningContextBlock(string $category, int $limit = 4): string
    {
        $examples = $this->examplesForPrompt($category, $limit);
        if ($examples->isEmpty()) {
            return '';
        }

        $label = AiProductSchemaRegistry::categoryLabel($category);
        $blocks = [];

        foreach ($examples->values() as $idx => $example) {
            $num = $idx + 1;
            $approved = is_array($example->approved_output_json) ? $example->approved_output_json : [];
            $nonEmptyApproved = array_filter(
                $approved,
                static fn($v) => is_string($v) && trim($v) !== ''
            );

            // Keep prompt compact by trimming very verbose HTML only if excessive
            if (isset($nonEmptyApproved['description'])) {
                $nonEmptyApproved['description'] = Str::limit($nonEmptyApproved['description'], 1200, '...');
            }

            $lines = ["--- Learned Example {$num}" . ($example->is_pinned ? ' (Pinned Reference)' : '') . ' ---'];
            if (!empty($example->supplier_description)) {
                $lines[] = 'Supplier Input: ' . Str::limit((string) $example->supplier_description, 350, '...');
            }

            $summary = is_array($example->edited_fields_summary) ? $example->edited_fields_summary : [];
            $editedFields = $summary['edited_fields'] ?? [];
            if (!empty($editedFields) && is_array($editedFields)) {
                $lines[] = 'Admin Explicitly Edited Fields: ' . implode(', ', $editedFields);
            }
            if (!empty($summary['title_correction'])) {
                $lines[] = 'Admin Title Preference Correction: ' . $summary['title_correction'];
            }
            if (!empty($summary['description_changed'])) {
                $lines[] = 'Admin Updated Description Style/Formatting: Follow the approved description structure, tone, and <strong>/<ul> style below.';
            }

            $lines[] = 'Admin Approved Output: ' . json_encode($nonEmptyApproved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $blocks[] = implode("\n", $lines);
        }

        return "\n\nADMIN STYLE & LEARNING MEMORY ({$label} — {$examples->count()} past reviewed example(s)):\n"
            . "Follow the admin's preferred title phrasing, description formatting (paragraphs, <strong> labels, <ul><li> bullets), SEO style, and FAQ phrasing demonstrated below.\n"
            . "CRITICAL SAFETY RULE: Learn ONLY style, structure, tone, and field conventions from these past examples — NEVER copy fabric, sizes, dimensions, colors, HSN, GST, or weights from past examples onto the current product unless present in the current supplier input or uploaded images.\n\n"
            . implode("\n\n", $blocks);
    }

    /**
     * @return array{women_clothing: int, bedsheets: int, jewellery: int}
     */
    public function countsByCategory(): array
    {
        try {
            if (!Schema::hasTable('ai_listing_learning_examples')) {
                return ['women_clothing' => 0, 'bedsheets' => 0, 'jewellery' => 0];
            }

            return [
                'women_clothing' => AiListingLearningExample::where('category', AiProductSchemaRegistry::CATEGORY_WOMEN)->count(),
                'bedsheets' => AiListingLearningExample::where('category', AiProductSchemaRegistry::CATEGORY_BEDSHEETS)->count(),
                'jewellery' => AiListingLearningExample::where('category', AiProductSchemaRegistry::CATEGORY_JEWELLERY)->count(),
            ];
        } catch (Throwable) {
            return ['women_clothing' => 0, 'bedsheets' => 0, 'jewellery' => 0];
        }
    }

    /**
     * Serialized learned examples for the Admin studio management panel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listExamplesForAdmin(?string $category = null, int $limit = 25): array
    {
        try {
            if (!Schema::hasTable('ai_listing_learning_examples')) {
                return [];
            }

            $query = AiListingLearningExample::query()
                ->orderByDesc('is_pinned')
                ->orderByDesc('updated_at')
                ->orderByDesc('id');

            if ($category !== null && trim($category) !== '') {
                $query->where('category', AiProductSchemaRegistry::normalizeCategory($category));
            }

            return $query->limit($limit)->get()->map(function (AiListingLearningExample $item) {
                $summary = is_array($item->edited_fields_summary) ? $item->edited_fields_summary : [];

                return [
                    'id' => $item->id,
                    'category' => $item->category,
                    'category_label' => AiProductSchemaRegistry::categoryLabel($item->category),
                    'product_id' => $item->product_id,
                    'product_title' => $item->product_title,
                    'supplier_snippet' => Str::limit((string) ($item->supplier_description ?? ''), 120),
                    'edited_fields' => array_values((array) ($summary['edited_fields'] ?? [])),
                    'is_pinned' => (bool) $item->is_pinned,
                    'updated_at_human' => $item->updated_at?->diffForHumans() ?? 'just now',
                    'approved_output' => is_array($item->approved_output_json) ? $item->approved_output_json : [],
                ];
            })->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Compute a compact structured diff highlighting what the admin customized vs initial AI output.
     *
     * @param array<string, string>|null $initial
     * @param array<string, string> $approved
     * @return array<string, mixed>
     */
    private function computeEditsSummary(string $category, ?array $initial, array $approved): array
    {
        if ($initial === null) {
            return [
                'edited_fields' => [],
                'title_correction' => null,
                'description_changed' => false,
            ];
        }

        $editedFields = [];
        foreach (AiProductSchemaRegistry::csvHeaders($category) as $field) {
            $before = trim((string) ($initial[$field] ?? ''));
            $after = trim((string) ($approved[$field] ?? ''));
            if ($before !== $after) {
                $editedFields[] = $field;
            }
        }

        $titleCorrection = null;
        $beforeName = trim((string) ($initial['name'] ?? ''));
        $afterName = trim((string) ($approved['name'] ?? ''));
        if ($beforeName !== '' && $afterName !== '' && $beforeName !== $afterName) {
            $titleCorrection = '"' . Str::limit($beforeName, 90) . '" -> "' . Str::limit($afterName, 90) . '"';
        }

        return [
            'edited_fields' => $editedFields,
            'title_correction' => $titleCorrection,
            'description_changed' => in_array('description', $editedFields, true),
        ];
    }
}
