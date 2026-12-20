<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use InvalidArgumentException;
use RuntimeException;

/**
 * Authoritative registry for Dhansree AI Product Listing Generator schemas,
 * category-specific prompts, CSV header mappings, HTML sanitization, and CSV export.
 */
class AiProductSchemaRegistry
{
    public const CATEGORY_WOMEN = 'women_clothing';
    public const CATEGORY_BEDSHEETS = 'bedsheets';
    public const CATEGORY_JEWELLERY = 'jewellery';

    /** @var array<string, string[]> */
    private static array $headerCache = [];

    /**
     * Normalize category identifier to canonical constant.
     */
    public static function normalizeCategory(?string $category): string
    {
        $val = strtolower(trim((string) $category));

        return match ($val) {
            'women', 'women_clothing', 'women clothing' => self::CATEGORY_WOMEN,
            'bedsheet', 'bedsheets', 'jaipuri bedsheets' => self::CATEGORY_BEDSHEETS,
            'jewellery', 'jewelry', 'artificial jewellery', 'imitation jewellery', 'imitation jewelry' => self::CATEGORY_JEWELLERY,
            default => throw new InvalidArgumentException("Unsupported category '{$category}'. Expected Women Clothing, Bedsheets, or Jewellery."),
        };
    }

    /**
     * Canonical CSV template file path for a category.
     */
    public static function templatePath(string $category): string
    {
        $cat = self::normalizeCategory($category);

        return match ($cat) {
            self::CATEGORY_WOMEN => resource_path('templates/ai_products/women_clothing.csv'),
            self::CATEGORY_BEDSHEETS => resource_path('templates/ai_products/bedsheets.csv'),
            self::CATEGORY_JEWELLERY => resource_path('templates/ai_products/jewellery.csv'),
        };
    }

    /**
     * Read exact ordered header row from the category CSV template file.
     *
     * @return string[]
     */
    public static function csvHeaders(string $category): array
    {
        $cat = self::normalizeCategory($category);
        if (isset(self::$headerCache[$cat])) {
            return self::$headerCache[$cat];
        }

        $path = self::templatePath($cat);
        if (!is_file($path)) {
            throw new RuntimeException("Missing CSV header template file: {$path}");
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException("Unable to read CSV header template file: {$path}");
        }

        try {
            $firstLine = fgets($fh);
            if ($firstLine === false) {
                throw new RuntimeException("Empty CSV header template file: {$path}");
            }
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
            $headers = str_getcsv(trim((string) $firstLine));
            $headers = array_values(array_filter(array_map('trim', $headers), fn(string $h) => $h !== ''));
            if (empty($headers)) {
                throw new RuntimeException("Invalid CSV header row in: {$path}");
            }
            self::$headerCache[$cat] = $headers;
            return $headers;
        } finally {
            fclose($fh);
        }
    }

    /**
     * Human-readable category label.
     */
    public static function categoryLabel(string $category): string
    {
        return match (self::normalizeCategory($category)) {
            self::CATEGORY_WOMEN => 'Women Clothing',
            self::CATEGORY_BEDSHEETS => 'Bedsheets',
            self::CATEGORY_JEWELLERY => 'Imitation Jewellery',
        };
    }

    /**
     * Suggested Dhansree storefront category slugs for the AI prompt.
     *
     * @return array<string, string>
     */
    public static function allowedCategorySlugs(string $category): array
    {
        return match (self::normalizeCategory($category)) {
            self::CATEGORY_WOMEN => [
                'kurta-set' => 'Women Kurta Set',
                'women-two-piece-sets-co-ord' => 'Women Two-Piece Sets (Co-ord)',
                'women-suit-set' => 'Women Suit Set',
                'anarkali-kurta-sets' => 'Anarkali Kurta Sets',
                'women-fashion' => 'Women Fashion (General)',
            ],
            self::CATEGORY_BEDSHEETS => [
                'jaipuri-bedsheets' => 'Jaipuri Bedsheets (General)',
                'sanganeri-bedsheets' => 'Sanganeri Handblock Prints',
                'bagru-bedsheets' => 'Bagru Motif Bedsheets',
                'mughal-bedsheets' => 'Mughal Boota Bedsheets',
                'phoolkali-bedsheets' => 'Phoolkali Floral Bedsheets',
                'super-jumbo-bedsheets' => 'Super Jumbo (120x120) Bedsheets',
                'king-size-bedsheets' => 'King Size (100x108) Bedsheets',
            ],
            self::CATEGORY_JEWELLERY => [
                'jewellery' => 'Artificial Jewellery (General)',
                'kundan-jewellery' => 'Kundan Jewellery',
                'american-diamond-necklace-set' => 'American Diamond Necklace Set',
                'ladies-necklace-set' => 'Ladies Necklace Set',
                'ladies-earrings' => 'Ladies Earrings',
                'ladies-mangalsutra' => 'Ladies Mangalsutra',
                'ladies-necklace' => 'Ladies Necklace',
                'ladies-choker-set' => 'Ladies Choker Set',
                'ladies-bangles' => 'Ladies Bangles',
                'ladies-finger-ring' => 'Ladies Finger Ring',
                'ladies-pendant-set' => 'Ladies Pendant Set',
                'ladies-neck-chain' => 'Ladies Neck Chain',
            ],
        };
    }

    /**
     * Field groups matching the editable Admin Preview & Section Regeneration UI.
     *
     * @return array<string, array{title: string, fields: string[]}>
     */
    public static function sectionGroups(string $category): array
    {
        $cat = self::normalizeCategory($category);

        if ($cat === self::CATEGORY_WOMEN) {
            return [
                'basic' => [
                    'title' => '1. Basic Product Information',
                    'fields' => ['name', 'slug', 'category_slug', 'brand', 'card_shape', 'hsn_code', 'gst_rate_bps', 'estimated_weight_grams'],
                ],
                'description' => [
                    'title' => '2. Product Description',
                    'fields' => ['short_description', 'description'],
                ],
                'seo' => [
                    'title' => '3. SEO Information',
                    'fields' => ['seo_title', 'seo_description'],
                ],
                'options' => [
                    'title' => '4. Product Options',
                    'fields' => ['color_options', 'size_options'],
                ],
                'specs' => [
                    'title' => '5. Product Specifications',
                    'fields' => [
                        'spec_fabric', 'spec_style', 'spec_pattern', 'spec_neckline',
                        'spec_sleeves', 'spec_bottom_type', 'spec_dupatta', 'spec_color',
                        'spec_occasion', 'spec_wash_care', 'spec_country_of_origin',
                    ],
                ],
                'faqs' => [
                    'title' => '6. FAQs',
                    'fields' => ['faq_1_question', 'faq_1_answer', 'faq_2_question', 'faq_2_answer', 'faq_3_question', 'faq_3_answer'],
                ],
            ];
        }

        if ($cat === self::CATEGORY_JEWELLERY) {
            return [
                'basic' => [
                    'title' => '1. Basic Product Information',
                    'fields' => ['name', 'slug', 'category_slug', 'brand', 'card_shape', 'hsn_code', 'gst_rate_bps', 'estimated_weight_grams'],
                ],
                'description' => [
                    'title' => '2. Product Description',
                    'fields' => ['short_description', 'description'],
                ],
                'seo' => [
                    'title' => '3. SEO Information',
                    'fields' => ['seo_title', 'seo_description'],
                ],
                'options' => [
                    'title' => '4. Product Options',
                    'fields' => ['color_options', 'size_options'],
                ],
                'specs' => [
                    'title' => '5. Jewellery Specifications',
                    'fields' => [
                        'spec_jewellery_type', 'spec_base_metal', 'spec_plating', 'spec_stone_type',
                        'spec_closure_type', 'spec_color', 'spec_occasion', 'spec_ideal_for',
                        'spec_care_instructions', 'spec_country_of_origin',
                    ],
                ],
                'faqs' => [
                    'title' => '6. FAQs',
                    'fields' => ['faq_1_question', 'faq_1_answer', 'faq_2_question', 'faq_2_answer', 'faq_3_question', 'faq_3_answer'],
                ],
            ];
        }

        return [
            'basic' => [
                'title' => '1. Basic Product Information',
                'fields' => ['name', 'slug', 'category_slug', 'brand', 'card_shape', 'hsn_code', 'gst_rate_bps', 'estimated_weight_grams'],
            ],
            'description' => [
                'title' => '2. Product Description',
                'fields' => ['short_description', 'description'],
            ],
            'seo' => [
                'title' => '3. SEO Information',
                'fields' => ['seo_title', 'seo_description'],
            ],
            'options' => [
                'title' => '4. Product Options',
                'fields' => ['design_options', 'size_options'],
            ],
            'specs' => [
                'title' => '5. Product Specifications',
                'fields' => [
                    'spec_fabric', 'spec_craft_print', 'spec_bedsheet_size', 'spec_bedsheet_type',
                    'spec_pillow_covers', 'spec_set_includes', 'spec_usage', 'spec_wash_care',
                    'spec_country_of_origin',
                ],
            ],
            'faqs' => [
                'title' => '6. FAQs',
                'fields' => ['faq_1_question', 'faq_1_answer', 'faq_2_question', 'faq_2_answer', 'faq_3_question', 'faq_3_answer'],
            ],
        ];
    }

    /**
     * Build strict JSON Schema for OpenAI Responses API (`text.format.schema`).
     * Every field is a string and all category fields are required with additionalProperties=false.
     *
     * @return array<string, mixed>
     */
    public static function buildStrictJsonSchema(string $category): array
    {
        $headers = self::csvHeaders($category);
        $descriptions = self::fieldDescriptions($category);

        $properties = [];
        foreach ($headers as $field) {
            $properties[$field] = [
                'type' => 'string',
                'description' => $descriptions[$field] ?? "Value for {$field}. Return empty string \"\" if unavailable.",
            ];
        }

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => $headers,
            'properties' => $properties,
        ];
    }

    /**
     * Build combined strict JSON Schema containing BOTH:
     * - `product`: the canonical 31-field (Women) / 29-field (Bedsheets) Dhansree CSV schema
     * - `marketplace`: additional Meesho, Flipkart, and Amazon fields generated in the same call
     *
     * @return array<string, mixed>
     */
    public static function buildCombinedStrictJsonSchema(string $category): array
    {
        $mktDefs = self::marketplaceFieldDefinitions($category);
        $mktKeys = array_keys($mktDefs);
        $mktProps = [];
        foreach ($mktDefs as $key => $meta) {
            $mktProps[$key] = [
                'type' => 'string',
                'description' => $meta['description'],
            ];
        }

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['product', 'marketplace'],
            'properties' => [
                'product' => self::buildStrictJsonSchema($category),
                'marketplace' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => $mktKeys,
                    'properties' => $mktProps,
                ],
            ],
        ];
    }

    /**
     * Category-specific system instructions enforcing Dhansree anti-hallucination & formatting rules.
     */
    public static function buildSystemPrompt(string $category, string $targetSection = 'all'): string
    {
        $cat = self::normalizeCategory($category);
        $label = self::categoryLabel($cat);
        $slugList = [];
        foreach (self::allowedCategorySlugs($cat) as $slug => $title) {
            $slugList[] = "{$slug} ({$title})";
        }
        $allowedSlugsStr = implode(', ', $slugList);

        $categorySpecificRules = match ($cat) {
            self::CATEGORY_WOMEN => "- Focus on women ethnic apparel details visible in images or supplied in notes (garment pieces such as kurta/top, bottom/pant/salwar/palazzo, dupatta if visible/mentioned, neckline, sleeve length, print/embroidery pattern, silhouette/style, occasion).\n"
                . "- Populate color_options (comma-separated colors) and size_options (comma-separated sizes) strictly from supplied details or visible single color; if sizes are not provided, leave size_options as empty string \"\".\n"
                . "- Use card_shape as \"PORTRAIT\" unless supplier notes specify square.\n"
                . "- In the 'marketplace' object, populate Meesho/Flipkart/Amazon helpers from verified/visible details: marketplace_generic_name (\"Kurti With Dupatta & Bottomwear\" or \"Kurta Set\"), package_contents, net_quantity (e.g. \"Single\"), ideal_for (\"Women\"), kurta_length, stitch_type, sleeve_styling, ornamentation, set_type, bottom_fabric, dupatta_fabric, bottom_color, dupatta_color, amazon_sleeve_length (\"Sleeveless\" / \"Short Sleeve\" / \"Half Sleeve\" / \"3/4 Sleeve\" / \"Bracelet Sleeve\" / \"Long Sleeve\"), amazon_sleeve_type (\"Cuff Sleeve\" / \"Bell Sleeve\" / \"Puff Sleeve\" / \"Balloon Sleeve\" / \"Cap Sleeve\" / \"Cold Shoulder Sleeve\" / \"Flutter Sleeve\" / \"Gathered Sleeve\"), amazon_neck_style (\"Crew Neck\" / \"V Neck\" / \"Boat Neck\" / \"Notch Neck\" / \"Keyhole Neck\" / \"Square Neck\" / \"Sweetheart Neck\" / \"Scoop Neck\" / \"High Neck\" / \"U Neck\"), amazon_embellishment_feature (\"Mirror Work\" / \"Sequin\" / \"Lace\" / \"Bead\" / \"Tassel\" / \"Piping\" / \"Rhinestone\" / \"Glitter\"), amazon_number_of_packs (\"1\"), amazon_chest_size (ONLY if stated in supplier text, else \"\"), marketplace_keywords (5 '::' separated keywords), marketplace_key_features (3-5 '::' separated factual highlights).",
            self::CATEGORY_JEWELLERY => "- CRITICAL: Dhansree sells IMITATION / ARTIFICIAL / FASHION JEWELLERY ONLY — NEVER claim solid gold (18K/22K/24K hallmarked gold), pure silver, or real mined diamonds. Describe as imitation/artificial jewellery with gold-toned, rhodium, or rose-gold plating on brass/copper alloy with Kundan, American Diamond (CZ), pearl, or meenakari stones.\n"
                . "- Choose the most specific jewellery category_slug from the allowed list (e.g. kundan-jewellery, american-diamond-necklace-set, ladies-necklace-set, ladies-earrings, ladies-mangalsutra, ladies-necklace, ladies-choker-set, ladies-bangles, ladies-finger-ring, ladies-pendant-set, ladies-neck-chain).\n"
                . "- If hsn_code or gst_rate_bps are not provided in notes, use \"7117\" for hsn_code (imitation jewellery) and \"300\" for gst_rate_bps (3% GST), or leave estimated_weight_grams empty \"\" if not supplied.\n"
                . "- Populate color_options (e.g. visible finish/stone color like \"Gold, Pearl White\" or \"Silver, Ruby Pink\") and size_options ONLY if applicable (e.g. \"2.4, 2.6, 2.8\" for bangles, \"Adjustable\" for rings, or \"Free Size\" for necklaces/earrings).\n"
                . "- In the 'marketplace' object, populate marketplace_generic_name (e.g. \"Artificial Necklace Set\", \"Kundan Choker Set\", \"Ladies Earrings\"), package_contents (e.g. \"1 Necklace, 1 Pair of Earrings\"), net_quantity (e.g. \"1 Set\" or \"1 Pair\"), ideal_for (\"Women\"), jewellery_base_material (\"Brass\" / \"Alloy\"), jewellery_plating, jewellery_stone_type, jewellery_clasp_type, jewellery_trend_look (\"Bridal\" / \"Festive\" / \"Contemporary\" / \"Daily Wear\"), marketplace_keywords (5-7 '::' separated keywords), marketplace_key_features (3-5 '::' separated factual highlights).",
            default => "- Focus on bedding details supplied in notes or visible in images (print motifs/design style, visible design count/names, bedsheet dimensions if provided, pillow cover count/size if provided).\n"
                . "- Populate design_options (comma-separated designs/variants if supplied or multiple designs visible) and size_options strictly from supplied info; leave unavailable fields as empty string \"\".\n"
                . "- Use card_shape as \"PORTRAIT\" unless supplier notes specify square.\n"
                . "- In the 'marketplace' object, populate Meesho/Flipkart/Amazon helpers from verified/visible details: marketplace_generic_name (\"Bedsheets\"), package_contents, net_quantity (e.g. \"1\"), ideal_for (\"Adult\"), bedsheet_variation (King/Queen/Double/Single), bedsheet_dimensions_inches, bedsheet_length, bedsheet_width, thread_count (ONLY if stated, else \"\"), ideal_season, quality, secondary_color, marketplace_keywords (5 '::' separated keywords), marketplace_key_features (3-5 '::' separated factual highlights).",
        };

        $sectionNote = $targetSection !== 'all'
            ? "\nREGENERATION MODE:\nYou are regenerating the '{$targetSection}' section based on the supplier notes, images, and the current product draft context provided by the admin. Return ALL schema fields accurately; preserve existing verified values in untouched sections unless improving consistency, and refresh the '{$targetSection}' fields freshly."
            : '';

        return <<<PROMPT
You are an expert Indian ecommerce merchandising copywriter for Dhansree (brand name: "Dhansree").
Generate structured {$label} product listing data strictly adhering to the JSON schema (both `product` and `marketplace` objects).

MANDATORY FACTUAL ACCURACY RULES:
1. Use ONLY facts explicitly supplied by the admin (supplier description / optional details) or reliably visible in the uploaded product images.
2. NEVER invent product measurements, dimensions, thread count, fabric composition, embroidery/work type, sizes, weight, or package contents.
3. NEVER assume or guess estimated_weight_grams, hsn_code, gst_rate_bps, thread_count, or country_of_origin. If not supplied by the admin, return "" (empty string).
4. NEVER invent washing instructions (spec_wash_care). Return "" unless explicitly provided.
5. NEVER invent shipping speed, free delivery, Cash on Delivery (COD), or return/exchange policies anywhere in descriptions, SEO fields, or FAQs.
6. AVOID unsupported marketing claims such as "handmade", "handcrafted", "pure cotton", "100% cotton", "colour-fast", "breathable", or "Jaipuri handblock" UNLESS explicitly stated in the supplier description or optional fields.
7. NEVER include the ™ trademark symbol inside product names, descriptions, SEO fields, specs, marketplace fields, or FAQs.
8. NEVER use LaTeX math syntax ($...$). Write normal measurements like "3.5 meter" or "100 x 108 inches".
9. Correct supplier spelling, capitalization, and grammar cleanly into natural, persuasive Indian ecommerce English.
10. Return ALL fields in the strict JSON schema as strings. Any unknown or unavailable field MUST be "" (empty string), NEVER "N/A", "Unknown", "null", or "0" for missing numbers.

FIELD FORMATTING RULES:
- brand: Always "Dhansree" (unless explicitly overridden in optional details).
- name: Clear, customer-friendly product title without price/SKU clutter (max 150 chars).
- slug: Lowercase ASCII URL slug using hyphens only (a-z, 0-9, -), max 100 chars.
- category_slug: Choose the closest matching slug from: {$allowedSlugsStr}. Leave "" only if impossible to determine.
- card_shape: "PORTRAIT" or "SQUARE" (default "PORTRAIT").
- short_description: Crisp 1-2 sentence summary (max 300 chars).
- description: Customer-friendly overview paragraph followed by clean HTML bullet points using ONLY <p>, <ul>, <li>, <strong>, <br> tags (no headings/styles/scripts/links). Do NOT mention shipping, COD, returns, or invented fabric claims.
- seo_title: Natural search title up to 65 chars (max 120 chars), including brand "Dhansree" where helpful.
- seo_description: Natural meta description around 140-160 chars (max 320 chars) with zero unverified claims.
- faq_1..3: Generate 3 practical customer questions and factual answers strictly grounded ONLY in verified facts (e.g., visible styling/design, included pieces stated, occasion styling, general fit/care if stated). Leave FAQ pair "" if fewer verified facts exist rather than inventing fabric/wash/shipping claims.

CATEGORY-SPECIFIC GUIDANCE ({$label}):
{$categorySpecificRules}{$sectionNote}
PROMPT;
    }

    /**
     * Build the provider-agnostic user prompt text for full or section-specific listing generation.
     *
     * @param array<string, mixed> $optionalDetails
     * @param array<string, mixed> $existingDraft
     */
    public static function buildUserPromptText(
        string $category,
        string $supplierDescription,
        array $optionalDetails = [],
        int $imageCount = 0,
        string $targetSection = 'all',
        array $existingDraft = [],
        string $learningContext = ''
    ): string {
        $label = self::categoryLabel($category);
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

        if ($imageCount > 0) {
            $textPrompt .= "\nUploaded Product Images Count: {$imageCount} (Image 1 is the primary product image).\n";
        }

        if ($learningContext !== '') {
            $textPrompt .= $learningContext . "\n";
        }

        if ($targetSection !== 'all' && !empty($existingDraft)) {
            $groups = self::sectionGroups($category);
            $sectionFields = $targetSection === 'marketplace'
                ? array_keys(self::marketplaceFieldDefinitions($category))
                : ($groups[$targetSection]['fields'] ?? []);
            $textPrompt .= "\nSection to Regenerate: {$targetSection} (" . implode(', ', $sectionFields) . ")\n";
            $textPrompt .= "Current Edited Draft Context (preserve verified values in untouched fields):\n"
                . json_encode($existingDraft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $textPrompt;
    }

    /**
     * Validate and normalize combined `{ "product": {...}, "marketplace": {...} }` AI payload,
     * while staying 100% compatible with flat legacy product-only payloads.
     *
     * @param array<string, mixed> $decoded
     * @return array{product: array<string, string>, marketplace: array<string, string>}
     */
    public static function validateCombinedPayload(string $category, array $decoded, string $providerName = 'AI'): array
    {
        if (isset($decoded['product']) && is_array($decoded['product'])) {
            $productRaw = $decoded['product'];
            $marketplaceRaw = is_array($decoded['marketplace'] ?? null) ? $decoded['marketplace'] : [];
        } else {
            $productRaw = $decoded;
            $marketplaceRaw = [];
        }

        $expectedKeys = self::csvHeaders($category);
        $extraKeys = array_diff(array_keys($productRaw), $expectedKeys);
        if (!empty($extraKeys)) {
            throw new RuntimeException("{$providerName} returned unexpected fields outside the schema (" . implode(', ', $extraKeys) . ').');
        }

        return [
            'product' => self::validateAndNormalizeProduct($category, $productRaw),
            'marketplace' => self::validateAndNormalizeMarketplaceFields($category, $marketplaceRaw),
        ];
    }

    /**
     * Preserve explicit optional inputs entered by the admin (HSN, GST, weight, category slug, colours, sizes).
     *
     * @param array<string, string> $product
     * @param array<string, mixed> $optionalDetails
     * @return array<string, string>
     */
    public static function applyExplicitOptionalOverrides(string $category, array $product, array $optionalDetails): array
    {
        $cat = self::normalizeCategory($category);

        $optCat = trim((string) ($optionalDetails['category_slug'] ?? ''));
        if ($optCat !== '') {
            $product['category_slug'] = self::normalizeSlug($optCat);
        }

        $optHsn = preg_replace('/[^\d]/', '', trim((string) ($optionalDetails['hsn_code'] ?? ''))) ?? '';
        if ($optHsn !== '') {
            $product['hsn_code'] = mb_substr($optHsn, 0, 8);
        }

        $optGstRaw = trim((string) ($optionalDetails['gst_rate'] ?? ''));
        if ($optGstRaw !== '' && is_numeric(str_replace('%', '', $optGstRaw))) {
            $num = (float) str_replace('%', '', $optGstRaw);
            $bps = $num > 0 && $num < 100 ? (int) round($num * 100) : (int) round($num);
            $product['gst_rate_bps'] = (string) $bps;
        }

        $optWeight = preg_replace('/[^\d]/', '', trim((string) ($optionalDetails['weight_grams'] ?? ''))) ?? '';
        if ($optWeight !== '') {
            $product['estimated_weight_grams'] = $optWeight;
        }

        $optColours = trim((string) ($optionalDetails['colours'] ?? ''));
        if ($optColours !== '') {
            $targetColKey = $cat === self::CATEGORY_BEDSHEETS ? 'design_options' : 'color_options';
            if (($product[$targetColKey] ?? '') === '') {
                $product[$targetColKey] = $optColours;
            }
        }

        $optSizes = trim((string) ($optionalDetails['sizes'] ?? ''));
        if ($optSizes !== '' && ($product['size_options'] ?? '') === '') {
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
    public static function mergeRegeneratedSection(string $category, array $existingDraft, array $freshProduct, string $targetSection): array
    {
        if ($targetSection === 'marketplace') {
            return self::validateAndNormalizeProduct(
                $category,
                array_merge($freshProduct, array_intersect_key($existingDraft, array_flip(self::csvHeaders($category))))
            );
        }

        $groups = self::sectionGroups($category);
        if (!isset($groups[$targetSection])) {
            return $freshProduct;
        }

        $merged = self::validateAndNormalizeProduct(
            $category,
            array_merge($freshProduct, array_intersect_key($existingDraft, array_flip(self::csvHeaders($category))))
        );

        foreach ($groups[$targetSection]['fields'] as $field) {
            if (array_key_exists($field, $freshProduct)) {
                $merged[$field] = $freshProduct[$field];
            }
        }

        return $merged;
    }

    /**
     * Validate and normalize an AI-generated or edited product array against the strict category schema.
     * Ensures exact ordered keys, strict strings, sanitized HTML description, and preserves empty numerics.
     *
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    public static function validateAndNormalizeProduct(string $category, array $raw): array
    {
        $headers = self::csvHeaders($category);

        // Reject unexpected extra keys when validating raw AI responses cleanly
        $normalized = [];
        foreach ($headers as $key) {
            if (!array_key_exists($key, $raw)) {
                throw new InvalidArgumentException("Missing required field '{$key}' for " . self::categoryLabel($category) . '.');
            }

            $val = $raw[$key];
            if (is_array($val) || is_object($val)) {
                throw new InvalidArgumentException("Field '{$key}' must be a string.");
            }
            $strVal = trim((string) ($val ?? ''));

            if (in_array(strtolower($strVal), ['n/a', 'na', 'null', 'none', 'unknown', 'not specified'], true)) {
                $strVal = '';
            }

            $normalized[$key] = $strVal;
        }

        // Normalize specific fields
        $normalized['brand'] = $normalized['brand'] !== '' ? mb_substr(str_replace('™', '', $normalized['brand']), 0, 80) : 'Dhansree';
        $normalized['name'] = mb_substr(str_replace('™', '', $normalized['name']), 0, 150);
        $normalized['slug'] = self::normalizeSlug($normalized['slug'] !== '' ? $normalized['slug'] : $normalized['name']);
        $normalized['card_shape'] = strtoupper($normalized['card_shape']) === 'SQUARE' ? 'SQUARE' : 'PORTRAIT';
        $normalized['short_description'] = mb_substr(str_replace('™', '', strip_tags($normalized['short_description'])), 0, 300);
        $normalized['description'] = self::sanitizeDescriptionHtml(str_replace('™', '', $normalized['description']));
        $normalized['seo_title'] = mb_substr(str_replace('™', '', strip_tags($normalized['seo_title'])), 0, 120);
        $normalized['seo_description'] = mb_substr(str_replace('™', '', strip_tags($normalized['seo_description'])), 0, 320);

        // Preserve empty numeric strings strictly (do NOT convert "" into "0")
        foreach (['hsn_code', 'gst_rate_bps', 'estimated_weight_grams'] as $numField) {
            if ($normalized[$numField] !== '') {
                $digits = preg_replace('/[^\d]/', '', $normalized[$numField]) ?? '';
                $normalized[$numField] = $digits;
            }
        }
        $normalized['hsn_code'] = mb_substr($normalized['hsn_code'], 0, 8);

        return $normalized;
    }

    /**
     * Sanitize description HTML keeping only safe structural formatting tags
     * (<p>, <br>, <ul>, <ol>, <li>, <strong>, <b>, <em>, <i>) with zero attributes.
     */
    public static function sanitizeDescriptionHtml(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        // Remove script/style/iframe/svg/object blocks completely before strip_tags
        $cleaned = preg_replace('#<(script|style|iframe|object|embed|svg|form)\b[^>]*>.*?</\1>#is', '', $trimmed) ?? $trimmed;
        $cleaned = strip_tags($cleaned, '<p><br><ul><ol><li><strong><b><em><i>');

        // Strip any attributes remaining on allowed tags
        $cleaned = preg_replace('/<(\/?(?:p|br|ul|ol|li|strong|b|em|i))\b[^>]*>/i', '<$1>', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/<(p|br|ul|ol|li|strong|b|em|i)>/i', '<$1>', $cleaned) ?? $cleaned;

        // Remove empty tags / excess whitespace
        $cleaned = preg_replace("/\r\n|\r/", "\n", $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    /**
     * Convert sanitized HTML description into clean readable text with bullet markers
     * compatible with Dhansree's existing textarea editor and nl2br(e(...)) PDP display.
     */
    public static function descriptionForStoreDatabase(string $description): string
    {
        $sanitized = self::sanitizeDescriptionHtml($description);
        if ($sanitized === '') {
            return '';
        }

        $text = preg_replace('#<br\s*/?>#i', "\n", $sanitized) ?? $sanitized;
        $text = preg_replace('#</p>#i', "\n\n", $text) ?? $text;
        $text = preg_replace('#<li[^>]*>#i', '• ', $text) ?? $text;
        $text = preg_replace('#</li>#i', "\n", $text) ?? $text;
        $text = preg_replace('#</(?:ul|ol)>#i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Render product description safely for storefront PDP:
     * - If formatted HTML tags (<p>, <strong>, <b>, <em>, <i>, <ul>, <ol>, <li>, <br>) are present,
     *   sanitize strictly and render rich formatting (bold/bullets).
     * - Otherwise escape legacy plain text and preserve line breaks with nl2br(e(...)).
     */
    public static function renderSafeDescriptionForStorefront(?string $description): string
    {
        $raw = trim((string) ($description ?? ''));
        if ($raw === '') {
            return '';
        }

        if (preg_match('#</?(?:p|br|ul|ol|li|strong|b|em|i)\b[^>]*>#i', $raw) === 1) {
            return self::sanitizeDescriptionHtml($raw);
        }

        return nl2br(e($raw));
    }

    /**
     * Build strict UTF-8 CSV matching the canonical template header order and preventing formula injection.
     *
     * @param array<string, mixed> $productData
     */
    public static function buildCsvExport(string $category, array $productData): string
    {
        $cat = self::normalizeCategory($category);
        $headers = self::csvHeaders($cat);
        $normalized = self::validateAndNormalizeProduct($cat, $productData);

        $row = [];
        $numericFields = ['gst_rate_bps', 'estimated_weight_grams'];

        foreach ($headers as $column) {
            $cell = $normalized[$column] ?? '';
            if (in_array($column, $numericFields, true)) {
                // Keep empty numeric fields strictly empty (never "0")
                $row[] = $cell === '' ? '' : $cell;
            } else {
                $row[] = self::escapeCsvFormula($cell);
            }
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Failed to allocate temporary memory stream for CSV export.');
        }

        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers);
        fputcsv($stream, $row);
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv !== false ? $csv : '';
    }

    /**
     * Map `spec_*` columns into human-readable specification labels for ProductAttribute rows.
     *
     * @return array<string, string>
     */
    public static function specLabelMap(string $category): array
    {
        return match (self::normalizeCategory($category)) {
            self::CATEGORY_WOMEN => [
                'spec_fabric' => 'Fabric',
                'spec_style' => 'Style',
                'spec_pattern' => 'Pattern',
                'spec_neckline' => 'Neckline',
                'spec_sleeves' => 'Sleeves',
                'spec_bottom_type' => 'Bottom Type',
                'spec_dupatta' => 'Dupatta',
                'spec_color' => 'Color',
                'spec_occasion' => 'Occasion',
                'spec_wash_care' => 'Wash Care',
                'spec_country_of_origin' => 'Country of Origin',
            ],
            self::CATEGORY_JEWELLERY => [
                'spec_jewellery_type' => 'Jewellery Type',
                'spec_base_metal' => 'Base Material',
                'spec_plating' => 'Plating / Finish',
                'spec_stone_type' => 'Stone / Craft Work',
                'spec_closure_type' => 'Closure / Clasp',
                'spec_color' => 'Color',
                'spec_occasion' => 'Occasion',
                'spec_ideal_for' => 'Ideal For',
                'spec_care_instructions' => 'Jewellery Care',
                'spec_country_of_origin' => 'Country of Origin',
            ],
            default => [
                'spec_fabric' => 'Fabric',
                'spec_craft_print' => 'Craft / Print',
                'spec_bedsheet_size' => 'Bedsheet Size',
                'spec_bedsheet_type' => 'Bedsheet Type',
                'spec_pillow_covers' => 'Pillow Covers',
                'spec_set_includes' => 'Set Includes',
                'spec_usage' => 'Usage',
                'spec_wash_care' => 'Wash Care',
                'spec_country_of_origin' => 'Country of Origin',
            ],
        };
    }

    /**
     * Marketplace-specific enrichment fields required by Meesho, Flipkart & Amazon
     * generated alongside the canonical Dhansree CSV listing fields.
     *
     * @return array<string, array{label: string, attr_label: string, description: string}>
     */
    public static function marketplaceFieldDefinitions(string $category): array
    {
        $cat = self::normalizeCategory($category);

        $common = [
            'marketplace_generic_name' => [
                'label' => 'Generic Name (Meesho/Amazon)',
                'attr_label' => 'Generic Name',
                'description' => match ($cat) {
                    self::CATEGORY_WOMEN => 'Generic product type for Meesho/Amazon (e.g. "Kurti With Dupatta & Bottomwear" or "Kurta Set").',
                    self::CATEGORY_JEWELLERY => 'Generic imitation jewellery type (e.g. "Artificial Necklace Set", "Kundan Choker Set", "Ladies Earrings", "Artificial Mangalsutra").',
                    default => 'Generic product type for Meesho/Amazon (e.g. "Bedsheets").',
                },
            ],
            'package_contents' => [
                'label' => 'Package Contents (Meesho/Flipkart/Amazon)',
                'attr_label' => 'Package Contents',
                'description' => 'Exact items included ONLY from verified facts (e.g. "1 Kurta, 1 Salwar, 1 Dupatta", "1 Necklace, 1 Pair of Earrings", or "1 Double Bedsheet, 2 Pillow Covers"), else "".',
            ],
            'net_quantity' => [
                'label' => 'Net Quantity (N)',
                'attr_label' => 'Net Quantity',
                'description' => match ($cat) {
                    self::CATEGORY_WOMEN => 'Meesho Net Quantity ("Single", "Pack of 2", etc.), else "".',
                    self::CATEGORY_JEWELLERY => 'Net Quantity (e.g. "1 Set", "1 Pair", "1 Piece"), else "".',
                    default => 'Meesho Bedsheets Net Quantity ("1", "2", etc.), else "".',
                },
            ],
            'ideal_for' => [
                'label' => 'Ideal For / Department',
                'attr_label' => 'Ideal For',
                'description' => $cat === self::CATEGORY_BEDSHEETS ? 'Target audience ("Adult", "Kids", or "Baby").' : 'Target audience ("Women").',
            ],
            'marketplace_keywords' => [
                'label' => 'Search Keywords (Flipkart/Amazon)',
                'attr_label' => 'Search Keywords',
                'description' => '5-7 relevant search keywords separated by "::" based ONLY on verified facts (no unverified claims).',
            ],
            'marketplace_key_features' => [
                'label' => 'Key Features / Bullet Points (Flipkart/Amazon)',
                'attr_label' => 'Key Features',
                'description' => '3-5 concise bullet features separated by "::" grounded ONLY in verified facts.',
            ],
        ];

        if ($cat === self::CATEGORY_JEWELLERY) {
            return array_merge($common, [
                'jewellery_base_material' => [
                    'label' => 'Base Material (Meesho/Amazon)',
                    'attr_label' => 'Base Material',
                    'description' => 'Imitation base material if stated or clearly visible (e.g. "Brass", "Alloy", "Copper Alloy"), else "Alloy".',
                ],
                'jewellery_plating' => [
                    'label' => 'Plating / Finish (Meesho/Amazon)',
                    'attr_label' => 'Plating',
                    'description' => 'Finish visible or stated (e.g. "Gold Plated", "Rose Gold Plated", "Rhodium Plated", "Oxidised Silver", "Antique Gold"), else "".',
                ],
                'jewellery_stone_type' => [
                    'label' => 'Stone / Embellishment (Meesho/Amazon)',
                    'attr_label' => 'Stone Type',
                    'description' => 'Imitation stones/craft (e.g. "Kundan", "American Diamond", "Cubic Zirconia", "Faux Pearl", "Meenakari", "No Gemstone"), else "".',
                ],
                'jewellery_clasp_type' => [
                    'label' => 'Closure / Clasp Type (Meesho/Amazon)',
                    'attr_label' => 'Closure Type',
                    'description' => 'Clasp/closure if visible or stated (e.g. "Drawstring", "Hook", "Push Back", "Lobster Claw", "Adjustable", "Slip-On"), else "".',
                ],
                'jewellery_trend_look' => [
                    'label' => 'Style / Look (Meesho/Flipkart)',
                    'attr_label' => 'Jewellery Look',
                    'description' => 'Design style (e.g. "Bridal", "Traditional Kundan", "Party Wear AD", "Temple", "Minimalist Daily Wear").',
                ],
            ]);
        }

        if ($cat === self::CATEGORY_WOMEN) {
            return array_merge($common, [
                'kurta_length' => [
                    'label' => 'Kurta Length (Meesho)',
                    'attr_label' => 'Kurta Length',
                    'description' => 'One of "Above Knee", "Knee length", "Calf Length", "Ankle Length" if clearly visible or stated, else "".',
                ],
                'stitch_type' => [
                    'label' => 'Stitch Type (Meesho)',
                    'attr_label' => 'Stitch Type',
                    'description' => 'One of "Stitched", "Semi-Stitched", "Unstitched" if clearly visible or stated, else "".',
                ],
                'sleeve_styling' => [
                    'label' => 'Sleeve Styling (Meesho)',
                    'attr_label' => 'Sleeve Styling',
                    'description' => 'Sleeve cut (e.g. "Regular", "Bell", "Puff", "Flared", "Sleeveless") if visible, else "".',
                ],
                'ornamentation' => [
                    'label' => 'Ornamentation / Work (Meesho/Flipkart)',
                    'attr_label' => 'Ornamentation',
                    'description' => 'Work style if visible or stated (e.g. "Embroidered", "Pintucks", "Lace border", "Mirror Work", "Gotta Work", "Not Applicable"), else "".',
                ],
                'set_type' => [
                    'label' => 'Set Type (Meesho)',
                    'attr_label' => 'Set Type',
                    'description' => 'One of "Kurta with Dupatta and Bottomwear", "Kurta with Bottomwear", "Kurta with Dupatta" if clear, else "".',
                ],
                'bottom_fabric' => [
                    'label' => 'Bottomwear Fabric (Meesho)',
                    'attr_label' => 'Bottom Fabric',
                    'description' => 'Bottom fabric ONLY if explicitly stated/confirmed, else "".',
                ],
                'dupatta_fabric' => [
                    'label' => 'Dupatta Fabric (Meesho)',
                    'attr_label' => 'Dupatta Fabric',
                    'description' => '"No Dupatta" if clearly a 2-piece set without dupatta, or stated dupatta fabric, else "".',
                ],
                'bottom_color' => [
                    'label' => 'Bottomwear Color (Meesho)',
                    'attr_label' => 'Bottom Color',
                    'description' => 'Visible color of bottom wear, else "".',
                ],
                'dupatta_color' => [
                    'label' => 'Dupatta Color (Meesho)',
                    'attr_label' => 'Dupatta Color',
                    'description' => 'Visible color of dupatta (or "No Dupatta" if none), else "".',
                ],
                'amazon_sleeve_length' => [
                    'label' => 'Sleeve Length Description (Amazon)',
                    'attr_label' => 'Sleeve Length Description',
                    'description' => 'Amazon exact value: one of "Sleeveless", "Short Sleeve", "Half Sleeve", "3/4 Sleeve", "Bracelet Sleeve", "Long Sleeve" if visible/stated, else "".',
                ],
                'amazon_sleeve_type' => [
                    'label' => 'Sleeve Type (Amazon)',
                    'attr_label' => 'Sleeve Type',
                    'description' => 'Amazon exact value: one of "Cuff Sleeve", "Bell Sleeve", "Balloon Sleeve", "Puff Sleeve", "Cap Sleeve", "Cold Shoulder Sleeve", "Flutter Sleeve", "Gathered Sleeve", "Bishop Sleeve", "Ruffle Sleeve" if visible, else "".',
                ],
                'amazon_neck_style' => [
                    'label' => 'Neck Style (Amazon)',
                    'attr_label' => 'Neck Style',
                    'description' => 'Amazon exact value: one of "Crew Neck", "V Neck", "Boat Neck", "Notch Neck", "Keyhole Neck", "Square Neck", "Sweetheart Neck", "Scoop Neck", "High Neck", "U Neck", "Asymmetric Neck", "Leaf Neck", "Scallop Neck" if visible/stated, else "".',
                ],
                'amazon_embellishment_feature' => [
                    'label' => 'Embellishment Feature (Amazon)',
                    'attr_label' => 'Embellishment Feature',
                    'description' => 'Amazon exact value(s): "Mirror Work", "Sequin", "Lace", "Bead", "Tassel", "Piping", "Rhinestone", "Glitter", "Fringe", "Bow" if visible/stated, else "".',
                ],
                'amazon_number_of_packs' => [
                    'label' => 'Number of Packs (Amazon)',
                    'attr_label' => 'Number of Packs',
                    'description' => 'Numeric pack count ("1" for single kurta/suit set unless multi-pack stated).',
                ],
                'amazon_chest_size' => [
                    'label' => 'Chest Size in Inches (Amazon)',
                    'attr_label' => 'Chest Size',
                    'description' => 'Numeric chest size in inches (e.g. "38") ONLY if explicitly provided in supplier notes, else "".',
                ],
            ]);
        }

        return array_merge($common, [
            'bedsheet_variation' => [
                'label' => 'Bedsheet Variation (Meesho)',
                'attr_label' => 'Bedsheet Variation',
                'description' => 'One of "Single", "Double", "Queen", "King", "Crib" ONLY if size is supplied, else "".',
            ],
            'bedsheet_dimensions_inches' => [
                'label' => 'Dimensions in Inches (Meesho)',
                'attr_label' => 'Dimensions (Inches)',
                'description' => 'Dimensions format like "108*108-(King)", "100*90-(Queen)", "90*100-(Double)", or "Others" ONLY if supplied, else "".',
            ],
            'bedsheet_length' => [
                'label' => 'Bedsheet Length in Inches (Meesho)',
                'attr_label' => 'Bedsheet Length',
                'description' => 'Numeric length in inches ONLY if supplied, else "".',
            ],
            'bedsheet_width' => [
                'label' => 'Bedsheet Width in Inches (Meesho)',
                'attr_label' => 'Bedsheet Width',
                'description' => 'Numeric width in inches ONLY if supplied, else "".',
            ],
            'thread_count' => [
                'label' => 'Thread Count (Meesho/Amazon)',
                'attr_label' => 'Thread Count',
                'description' => 'Numeric thread count ONLY if explicitly supplied, else "".',
            ],
            'ideal_season' => [
                'label' => 'Ideal Season (Meesho)',
                'attr_label' => 'Ideal Season',
                'description' => 'One of "Summer", "AC Room", "Mild Winter", "Heavy Winter" if stated or clearly suited, else "".',
            ],
            'quality' => [
                'label' => 'Quality (Meesho)',
                'attr_label' => 'Quality',
                'description' => 'One of "Fine", "Regular", "Superfine", "Coarse" ONLY if explicitly stated, else "".',
            ],
            'secondary_color' => [
                'label' => 'Secondary Color (Meesho)',
                'attr_label' => 'Secondary Color',
                'description' => 'Visible secondary motif/border color on bedsheet, else "".',
            ],
        ]);
    }

    /**
     * @return array{title: string, fields: string[], labels: array<string, string>}
     */
    public static function marketplaceSectionConfig(string $category): array
    {
        $defs = self::marketplaceFieldDefinitions($category);
        $labels = [];
        foreach ($defs as $key => $meta) {
            $labels[$key] = $meta['label'];
        }

        return [
            'title' => '7. Marketplace Fields (Meesho, Flipkart & Amazon)',
            'fields' => array_keys($defs),
            'labels' => $labels,
        ];
    }

    /**
     * Validate and normalize marketplace enrichment fields cleanly as strings.
     *
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    public static function validateAndNormalizeMarketplaceFields(string $category, array $raw = []): array
    {
        $defs = self::marketplaceFieldDefinitions($category);
        $normalized = [];

        foreach (array_keys($defs) as $key) {
            $val = $raw[$key] ?? '';
            if (is_array($val) || is_object($val)) {
                $val = '';
            }
            $str = trim(str_replace('™', '', strip_tags((string) $val)));
            if (in_array(strtolower($str), ['n/a', 'na', 'null', 'none', 'unknown', 'not specified'], true)) {
                $str = '';
            }
            $normalized[$key] = mb_substr($str, 0, 500);
        }

        foreach (['bedsheet_length', 'bedsheet_width', 'thread_count'] as $numField) {
            if (isset($normalized[$numField]) && $normalized[$numField] !== '') {
                $normalized[$numField] = preg_replace('/[^\d.]/', '', $normalized[$numField]) ?? '';
            }
        }

        return $normalized;
    }

    /**
     * Map marketplace field keys -> ProductAttribute labels saved on Draft products.
     *
     * @return array<string, string>
     */
    public static function marketplaceAttributeLabelMap(string $category): array
    {
        $map = [];
        foreach (self::marketplaceFieldDefinitions($category) as $key => $meta) {
            $map[$key] = $meta['attr_label'];
        }

        return $map;
    }

    /**
     * Prevent spreadsheet CSV formula injection (OWASP CSV Injection mitigation).
     */
    public static function escapeCsvFormula(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    public static function normalizeSlug(string $value): string
    {
        $slug = SlugService::slugify($value);

        return mb_substr($slug, 0, 100);
    }

    /**
     * Concise schema field descriptions passed into OpenAI Strict JSON Schema.
     *
     * @return array<string, string>
     */
    private static function fieldDescriptions(string $category): array
    {
        $common = [
            'name' => 'Customer-friendly product title (max 150 chars, no ™ symbol).',
            'slug' => 'Lowercase URL slug using hyphens only (max 100 chars).',
            'category_slug' => 'Best matching Dhansree category slug from the allowed list.',
            'brand' => 'Brand name ("Dhansree").',
            'card_shape' => '"PORTRAIT" or "SQUARE".',
            'hsn_code' => $category === self::CATEGORY_JEWELLERY ? 'HSN code ("7117" for imitation jewellery unless another HSN is supplied).' : 'HSN code ONLY if supplied by admin, else empty string "".',
            'gst_rate_bps' => $category === self::CATEGORY_JEWELLERY ? 'GST rate in basis points ("300" for 3% imitation jewellery unless supplied).' : 'GST rate in basis points (e.g. "500" for 5%) ONLY if supplied by admin, else "".',
            'estimated_weight_grams' => 'Weight in grams ONLY if supplied by admin, else "".',
            'short_description' => 'Concise 1-2 sentence highlight summary (max 300 chars).',
            'description' => 'Detailed customer-friendly description with safe HTML (<p>, <ul>, <li>, <strong>, <br>) using only verified details.',
            'seo_title' => 'Natural SEO meta title (max 70 chars recommended, 120 max).',
            'seo_description' => 'Natural SEO meta description (140-160 chars recommended, 320 max).',
            'size_options' => 'Comma-separated sizes ONLY if provided, else "".',
            'spec_country_of_origin' => 'Country/origin ONLY if explicitly provided, else "India".',
            'faq_1_question' => 'First helpful product question.',
            'faq_1_answer' => 'Factual answer using only verified facts.',
            'faq_2_question' => 'Second helpful product question.',
            'faq_2_answer' => 'Factual answer using only verified facts.',
            'faq_3_question' => 'Third helpful product question.',
            'faq_3_answer' => 'Factual answer using only verified facts.',
        ];

        if ($category === self::CATEGORY_WOMEN) {
            return array_merge($common, [
                'color_options' => 'Comma-separated available colors, else "".',
                'spec_fabric' => 'Fabric composition ONLY if provided or reliably confirmed, else "".',
                'spec_wash_care' => 'Washing instructions ONLY if provided, else "".',
                'spec_style' => 'Outfit silhouette / style (e.g. Straight Kurta Set, Anarkali Set).',
                'spec_pattern' => 'Print, embroidery, or motif pattern visible or stated.',
                'spec_neckline' => 'Neckline style if visible or stated, else "".',
                'spec_sleeves' => 'Sleeve style/length if visible or stated, else "".',
                'spec_bottom_type' => 'Bottom wear style if visible or stated, else "".',
                'spec_dupatta' => 'Dupatta details if visible or stated, else "".',
                'spec_color' => 'Primary product color.',
                'spec_occasion' => 'Suitable occasions based on outfit styling.',
            ]);
        }

        if ($category === self::CATEGORY_JEWELLERY) {
            return array_merge($common, [
                'color_options' => 'Comma-separated visible finish/stone color options (e.g. "Gold, Pearl White"), else "".',
                'spec_jewellery_type' => 'Imitation jewellery type (e.g. Kundan Choker Set, AD Necklace Set, Jhumka Earrings, Mangalsutra, Bangles).',
                'spec_base_metal' => 'Base material (e.g. Brass Alloy, Copper Alloy, German Silver; never claim pure gold).',
                'spec_plating' => 'Surface finish (e.g. 24K Matte Gold Plated, Rose Gold Plated, Rhodium Silver Plated, Oxidised).',
                'spec_stone_type' => 'Faux stones or craft work (e.g. Kundan, American Diamond, Faux Pearl, Meenakari).',
                'spec_closure_type' => 'Closure or clasp type (e.g. Drawstring Dori, Push Back, S-Hook, Adjustable Ring, Slip-On).',
                'spec_color' => 'Primary finish and stone color combination.',
                'spec_occasion' => 'Recommended occasions (e.g. Wedding, Festive, Bridal, Party Wear, Daily Elegance).',
                'spec_ideal_for' => 'Target wearer ("Women & Girls").',
                'spec_care_instructions' => 'Practical care (e.g. Wipe with soft dry cloth, keep away from water/perfume, store in zip pouch).',
            ]);
        }

        return array_merge($common, [
            'design_options' => 'Comma-separated design/color variant names if supplied or visible, else "".',
            'spec_fabric' => 'Fabric composition ONLY if provided or reliably confirmed, else "".',
            'spec_wash_care' => 'Washing instructions ONLY if provided, else "".',
            'spec_craft_print' => 'Print style or motif details visible or supplied, else "".',
            'spec_bedsheet_size' => 'Bedsheet dimensions ONLY if supplied, else "".',
            'spec_bedsheet_type' => 'Bedsheet type (e.g. Flat Bedsheet) ONLY if supplied or visible, else "".',
            'spec_pillow_covers' => 'Pillow cover count/dimensions ONLY if supplied, else "".',
            'spec_set_includes' => 'Included items ONLY if supplied, else "".',
            'spec_usage' => 'Suggested bedroom usage based on supplied product details.',
        ]);
    }
}
