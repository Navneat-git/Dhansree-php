<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use App\Enums\BackorderPolicy;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\InventoryLevel;
use App\Models\InventoryLocation;
use App\Models\MarketplaceProductSync;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductService;
use App\Services\Catalog\ProductVariantService;
use App\Services\Catalog\SlugService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class FlipkartInventorySyncService
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly ProductVariantService $variantService,
        private readonly OpenXmlWorkbookHelper $xmlHelper = new OpenXmlWorkbookHelper(),
    ) {}

    /**
     * Parse a Flipkart Seller Hub active listings export (.xlsx natively, or .xls via LibreOffice when available).
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseFile(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new RuntimeException("File not found: {$filePath}");
        }

        $xlsxPath = $this->ensureXlsxFile($filePath, $cleanupDir);

        try {
            $wb = $this->xmlHelper->open($xlsxPath);
            $chosenSheet = null;
            foreach ($wb['sheets'] as $sheet) {
                $nl = strtolower($sheet['name']);
                if (str_contains($nl, 'dropdown') || str_contains($nl, 'summary') || str_contains($nl, 'instruction') || str_contains($nl, 'help')) {
                    continue;
                }
                $chosenSheet = $sheet;
                break;
            }
            if ($chosenSheet === null && !empty($wb['sheets'])) {
                $chosenSheet = $wb['sheets'][0];
            }
            if ($chosenSheet === null) {
                return [];
            }

            $rowsMap = $this->xmlHelper->readWorksheetRows($wb, $chosenSheet['target']);
            $rawRows = array_values($rowsMap);
            if (empty($rawRows)) {
                return [];
            }

            $headerRow = $rawRows[0];
            $headers = [];
            foreach ($headerRow as $cIdx => $val) {
                if ($val !== null && trim((string) $val) !== '') {
                    $headers[strtolower(trim((string) $val))] = (int) $cIdx;
                }
            }

            $colFor = static function (string ...$candidates) use ($headers): ?int {
                foreach ($candidates as $cand) {
                    $cl = strtolower($cand);
                    if (isset($headers[$cl])) {
                        return $headers[$cl];
                    }
                }
                foreach ($candidates as $cand) {
                    $cl = strtolower($cand);
                    foreach ($headers as $hTxt => $cIdx) {
                        if (str_contains($hTxt, $cl)) {
                            return $cIdx;
                        }
                    }
                }

                return null;
            };

            $cTitle = $colFor('Product Title', 'Title', 'Model Name');
            $cSku = $colFor('Seller SKU Id', 'Seller SKU ID', 'SKU');
            $cSubcat = $colFor('Sub-category', 'Subcategory', 'Vertical');
            $cFsn = $colFor('Flipkart Serial Number', 'FSN');
            $cLid = $colFor('Listing ID');
            $cStatus = $colFor('Listing Status', 'Status');
            $cMrp = $colFor('MRP');
            $cSp = $colFor('Your Selling Price', 'Selling Price');
            $cStock = $colFor('System Stock count', 'Stock');
            $cWeight = $colFor('Package Weight - Weight of the package in Kgs', 'Package Weight', 'Weight');
            $cHsn = $colFor('Harmonized System Nomenclature - HSN', 'HSN');

            if ($cSku === null) {
                throw new RuntimeException('Could not locate Seller SKU Id column in uploaded Flipkart file.');
            }

            $rows = [];
            foreach (array_slice($rawRows, 1) as $rowDict) {
                $skuVal = $rowDict[$cSku] ?? null;
                $titleVal = $cTitle !== null ? ($rowDict[$cTitle] ?? null) : null;
                if ($skuVal === null || trim((string) $skuVal) === '') {
                    continue;
                }
                $skuStr = trim((string) $skuVal);
                $titleStr = trim((string) ($titleVal ?? ''));
                if (
                    in_array(strtolower($skuStr), ['seller sku id', 'seller sku', 'sku', 'your identifier for a product'], true)
                    || in_array(strtolower($titleStr), ['product title', 'title of your product as on flipkart.com'], true)
                ) {
                    continue;
                }

                $statusRaw = $cStatus !== null ? ($rowDict[$cStatus] ?? null) : null;
                $statusStr = trim((string) (($statusRaw !== null && $statusRaw !== '') ? $statusRaw : 'ACTIVE'));
                if (in_array(strtolower($statusStr), ['listing status', 'status of your product'], true)) {
                    continue;
                }

                $rows[] = [
                    'title' => $titleStr,
                    'sku' => $skuStr,
                    'sub_category' => trim((string) ($cSubcat !== null ? ($rowDict[$cSubcat] ?? '') : '')),
                    'fsn' => trim((string) ($cFsn !== null ? ($rowDict[$cFsn] ?? '') : '')),
                    'listing_id' => trim((string) ($cLid !== null ? ($rowDict[$cLid] ?? '') : '')),
                    'listing_status' => $statusStr,
                    'mrp' => $cMrp !== null ? ($rowDict[$cMrp] ?? null) : null,
                    'selling_price' => $cSp !== null ? ($rowDict[$cSp] ?? null) : null,
                    'stock' => $cStock !== null ? ($rowDict[$cStock] ?? null) : null,
                    'weight_kg' => $cWeight !== null ? ($rowDict[$cWeight] ?? null) : null,
                    'hsn' => trim((string) ($cHsn !== null ? ($rowDict[$cHsn] ?? '') : '')),
                ];
            }

            return $rows;
        } finally {
            if ($cleanupDir !== null && is_dir($cleanupDir)) {
                $this->removeDirectory($cleanupDir);
            }
        }
    }

    private function ensureXlsxFile(string $srcPath, ?string &$cleanupDir = null): string
    {
        $cleanupDir = null;
        $ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION));
        $magic = @file_get_contents($srcPath, false, null, 0, 2);
        if (in_array($ext, ['xlsx', 'xlsm'], true) || $magic === 'PK') {
            return $srcPath;
        }

        if (!function_exists('exec')) {
            throw new RuntimeException(
                'Legacy binary .xls files cannot be converted on this hosting environment (exec disabled). Please open the Flipkart file in Excel or Google Sheets, Save As .xlsx, and upload the .xlsx file instead.'
            );
        }

        $sofficeOut = [];
        $sofficeCode = 1;
        @exec('command -v soffice 2>/dev/null', $sofficeOut, $sofficeCode);
        if ($sofficeCode !== 0 || empty($sofficeOut)) {
            throw new RuntimeException(
                'LibreOffice is not installed on this server to convert legacy binary .xls files. Please Save As .xlsx and upload the .xlsx file.'
            );
        }

        $tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fk_sync_' . bin2hex(random_bytes(5));
        $profileDir = $tmpBase . DIRECTORY_SEPARATOR . 'profile';
        if (!@mkdir($profileDir, 0775, true) && !is_dir($profileDir)) {
            throw new RuntimeException('Unable to create temporary directory for .xls conversion.');
        }
        $cleanupDir = $tmpBase;

        $cmd = 'HOME=' . escapeshellarg($tmpBase)
            . ' soffice ' . escapeshellarg('-env:UserInstallation=file://' . $profileDir)
            . ' --headless --convert-to xlsx --outdir ' . escapeshellarg($tmpBase)
            . ' ' . escapeshellarg($srcPath) . ' 2>&1';

        $output = [];
        $returnCode = 0;
        exec($cmd, $output, $returnCode);

        $convertedPath = $tmpBase . DIRECTORY_SEPARATOR . pathinfo($srcPath, PATHINFO_FILENAME) . '.xlsx';
        if ($returnCode !== 0 || !file_exists($convertedPath)) {
            throw new RuntimeException(
                'Unable to convert legacy .xls Flipkart file: ' . Str::limit(implode("\n", $output), 300)
            );
        }

        return $convertedPath;
    }

    private function removeDirectory(string $dir): void
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * Cross-validate parsed Flipkart inventory rows against site variants, update sync flags,
     * and optionally create DRAFT products for genuinely missing Flipkart items.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function syncFromParsedRows(
        array $rows,
        bool $createDrafts = false,
        ?int $adminUserId = null,
        ?Request $request = null,
        bool $clearStaleFlipkartSyncs = true
    ): array {
        $allVariants = ProductVariant::query()
            ->whereNull('archived_at')
            ->with('product.category')
            ->get();

        $variantBySku = [];
        foreach ($allVariants as $variant) {
            $normSku = strtoupper(trim((string) $variant->sku));
            if ($normSku !== '' && $variant->product) {
                $variantBySku[$normSku] = $variant;
            }
        }

        $matchedByProduct = [];
        $fsnPrefixToProduct = [];
        $unmatchedRows = [];

        foreach ($rows as $row) {
            $skuRaw = trim((string) ($row['sku'] ?? ''));
            if ($skuRaw === '') {
                continue;
            }
            $normSku = strtoupper($skuRaw);
            $fsn = trim((string) ($row['fsn'] ?? ''));
            $fsnPrefix = strlen($fsn) >= 8 ? strtoupper(substr($fsn, 0, 8)) : '';

            $matchedVariant = $variantBySku[$normSku] ?? null;
            if ($matchedVariant) {
                $pid = $matchedVariant->product_id;
                $matchedByProduct[$pid]['product'] = $matchedVariant->product;
                $matchedByProduct[$pid]['skus'][] = $skuRaw;
                $matchedByProduct[$pid]['fsn'] ??= $fsn;
                $matchedByProduct[$pid]['listing_id'] ??= trim((string) ($row['listing_id'] ?? ''));
                $matchedByProduct[$pid]['status'] = trim((string) ($row['listing_status'] ?? 'ACTIVE')) ?: 'ACTIVE';
                if ($fsnPrefix !== '') {
                    $fsnPrefixToProduct[$fsnPrefix] = $matchedVariant->product;
                }
            } else {
                $unmatchedRows[] = $row;
            }
        }

        // Separate close typo SKUs that belong to an already-matched parent product via FSN prefix / stem
        $typoMatches = [];
        $genuinelyMissingRows = [];

        foreach ($unmatchedRows as $row) {
            $skuRaw = trim((string) ($row['sku'] ?? ''));
            $fsn = trim((string) ($row['fsn'] ?? ''));
            $fsnPrefix = strlen($fsn) >= 8 ? strtoupper(substr($fsn, 0, 8)) : '';

            $siblingProduct = $fsnPrefix !== '' ? ($fsnPrefixToProduct[$fsnPrefix] ?? null) : null;
            if (!$siblingProduct) {
                $siblingProduct = $this->findStemMatchedProduct($skuRaw, $variantBySku);
            }

            if ($siblingProduct) {
                $typoMatches[] = [
                    'flipkart_sku' => $skuRaw,
                    'fsn' => $fsn,
                    'matched_product_id' => $siblingProduct->id,
                    'matched_product_name' => $siblingProduct->name,
                    'status' => $siblingProduct->status?->value ?? (string) $siblingProduct->status,
                ];
                $pid = $siblingProduct->id;
                $matchedByProduct[$pid]['product'] = $siblingProduct;
                $matchedByProduct[$pid]['skus'][] = $skuRaw . ' (FK SKU mismatch)';
                $matchedByProduct[$pid]['fsn'] ??= $fsn;
                $matchedByProduct[$pid]['listing_id'] ??= trim((string) ($row['listing_id'] ?? ''));
                $matchedByProduct[$pid]['status'] = trim((string) ($row['listing_status'] ?? 'ACTIVE')) ?: 'ACTIVE';
            } else {
                $genuinelyMissingRows[] = $row;
            }
        }

        // Group genuinely missing Flipkart rows by 8-char FSN group prefix (so size variants become 1 product)
        $missingGroups = $this->groupMissingFlipkartRows($genuinelyMissingRows);

        $now = Carbon::now('UTC');
        $createdDrafts = [];

        if ($createDrafts && !empty($missingGroups)) {
            foreach ($missingGroups as &$group) {
                $draftResult = $this->createDraftProductForGroup($group, $adminUserId, $request);
                if ($draftResult !== null) {
                    $group['created_product_id'] = $draftResult['product_id'];
                    $group['created_action'] = $draftResult['action'];
                    $createdDrafts[] = $draftResult;

                    $pid = $draftResult['product_id'];
                    $matchedByProduct[$pid]['product'] = $draftResult['product'];
                    $matchedByProduct[$pid]['skus'] = array_column($group['variants'], 'sku');
                    $matchedByProduct[$pid]['fsn'] = $group['primary_fsn'];
                    $matchedByProduct[$pid]['listing_id'] = $group['primary_listing_id'];
                    $matchedByProduct[$pid]['status'] = 'ACTIVE';
                }
            }
            unset($group);
        }

        // Persist synced status on marketplace_product_syncs
        $syncedIds = array_keys($matchedByProduct);
        if ($clearStaleFlipkartSyncs && !empty($rows)) {
            MarketplaceProductSync::where('platform', 'FLIPKART')
                ->whereNotIn('product_id', $syncedIds ?: [0])
                ->delete();
        }

        foreach ($matchedByProduct as $pid => $info) {
            $uniqueSkus = array_values(array_unique($info['skus'] ?? []));
            MarketplaceProductSync::updateOrCreate(
                ['product_id' => $pid, 'platform' => 'FLIPKART'],
                [
                    'external_id' => $info['fsn'] ?: null,
                    'listing_id' => $info['listing_id'] ?: null,
                    'matched_skus_count' => count($uniqueSkus),
                    'matched_skus_json' => $uniqueSkus,
                    'marketplace_status' => $info['status'] ?: 'ACTIVE',
                    'synced_at' => $now,
                ]
            );
        }

        $matchedSummary = [];
        foreach ($matchedByProduct as $pid => $info) {
            $p = $info['product'];
            $matchedSummary[] = [
                'product_id' => $p->id,
                'name' => $p->name,
                'status' => $p->status?->value ?? (string) $p->status,
                'category_name' => $p->category?->name ?? 'Uncategorized',
                'matched_skus_count' => count(array_unique($info['skus'] ?? [])),
                'fsn' => $info['fsn'] ?? '',
            ];
        }
        usort($matchedSummary, fn($a, $b) => $a['product_id'] <=> $b['product_id']);

        return [
            'total_rows' => count($rows),
            'matched_products' => $matchedSummary,
            'typo_matches' => $typoMatches,
            'unmatched_groups' => $missingGroups,
            'created_drafts' => $createdDrafts,
        ];
    }

    /**
     * Detect exact SKU typos like DSICF-S3-04102601-YWL-XL -> DSICF-S3-04102601-YLW-XL
     * or missing size/color segment like DSGES-S2-11102602-RED / DSICF-S2-19042613-M.
     *
     * @param  array<string, ProductVariant>  $variantBySku
     */
    private function findStemMatchedProduct(string $skuRaw, array $variantBySku): ?Product
    {
        $upper = strtoupper(trim($skuRaw));
        if (!str_starts_with($upper, 'DS')) {
            return null;
        }

        // Check normalized common typo (YWL -> YLW) or exact prefix match with at least 2 hyphenated blocks
        $normalized = str_replace(['-YWL-', '-YWL'], ['-YLW-', '-YLW'], $upper);
        if ($normalized !== $upper && isset($variantBySku[$normalized])) {
            return $variantBySku[$normalized]->product;
        }

        $parts = explode('-', $upper);
        if (count($parts) >= 3) {
            $stem = implode('-', array_slice($parts, 0, 3));
            foreach ($variantBySku as $dbSku => $variant) {
                if (str_starts_with($dbSku, $stem . '-') || $dbSku === $stem) {
                    return $variant->product;
                }
            }
        }

        return null;
    }

    /**
     * Group unmatched Flipkart SKUs by FSN 8-character parent prefix or normalized title+color.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function groupMissingFlipkartRows(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $fsn = trim((string) ($row['fsn'] ?? ''));
            $sku = trim((string) ($row['sku'] ?? ''));
            $subcat = trim((string) ($row['sub_category'] ?? ''));
            $fsnKey = strlen($fsn) >= 8 ? strtoupper(substr($fsn, 0, 8)) : ('SKU:' . strtoupper(preg_replace('/\b(XS|S|M|L|XL|XXL|XXLL|2XL|3XL)\b/i', '', $sku)));

            $size = $this->extractSizeFromSku($sku);
            $color = $this->extractColorFromSkuAndTitle($sku, (string) ($row['title'] ?? ''));
            $mrp = is_numeric($row['mrp'] ?? null) ? (float) $row['mrp'] : 0.0;
            $sp = is_numeric($row['selling_price'] ?? null) ? (float) $row['selling_price'] : $mrp;
            $stock = is_numeric($row['stock'] ?? null) ? max(0, (int) $row['stock']) : 0;
            $weightKg = is_numeric($row['weight_kg'] ?? null) ? (float) $row['weight_kg'] : 0.2;
            $hsn = trim((string) ($row['hsn'] ?? ''));

            if (!isset($groups[$fsnKey])) {
                $cleanTitle = $this->buildHumanProductTitle(
                    (string) ($row['title'] ?? ''),
                    $sku,
                    $subcat,
                    $color
                );
                $groups[$fsnKey] = [
                    'group_key' => $fsnKey,
                    'suggested_name' => $cleanTitle,
                    'sub_category' => $subcat,
                    'color' => $color,
                    'primary_fsn' => $fsn,
                    'primary_listing_id' => trim((string) ($row['listing_id'] ?? '')),
                    'hsn_code' => $hsn !== '' ? $hsn : ($subcat === 'sari' ? '5208' : ($subcat === 'bedsheet' ? '63022190' : '6211')),
                    'weight_grams' => (int) max(50, round($weightKg * 1000)),
                    'variants' => [],
                ];
            }

            $groups[$fsnKey]['variants'][] = [
                'sku' => $sku,
                'size' => $size,
                'color' => $color,
                'fsn' => $fsn,
                'listing_id' => trim((string) ($row['listing_id'] ?? '')),
                'selling_price' => $sp > 0 ? $sp : 699.0,
                'mrp' => max($mrp, $sp > 0 ? $sp : 699.0),
                'stock' => $stock,
                'weight_grams' => (int) max(50, round($weightKg * 1000)),
            ];
        }

        // Order sizes consistently inside each group
        $sizeOrder = ['XS' => 1, 'S' => 2, 'M' => 3, 'L' => 4, 'XL' => 5, 'XXL' => 6, '3XL' => 7, 'Free Size' => 8];
        foreach ($groups as &$g) {
            usort($g['variants'], fn($a, $b) => ($sizeOrder[$a['size']] ?? 99) <=> ($sizeOrder[$b['size']] ?? 99));
        }
        unset($g);

        return array_values($groups);
    }

    private function extractSizeFromSku(string $sku): string
    {
        if (preg_match('/\b(3XL|XXLL|XXL|2XL|XL|XS|S|M|L)\b\s*$/i', trim($sku), $m)) {
            $token = strtoupper($m[1]);
            return match ($token) {
                'XXLL', '2XL' => 'XXL',
                default => $token,
            };
        }
        if (preg_match('/\b36\/4\s*M\b/i', $sku) || preg_match('/\b38\/M\b/i', $sku)) {
            return 'M';
        }
        if (preg_match('/(?:XXLL|XXL|3XL|XL|M|L|S|XS)\s*$/i', str_replace(['-', '_', '/'], ' ', trim($sku)), $m2)) {
            $t = strtoupper($m2[0]);
            return $t === 'XXLL' ? 'XXL' : $t;
        }
        return 'Free Size';
    }

    private function extractColorFromSkuAndTitle(string $sku, string $title): string
    {
        $haystack = strtolower($sku . ' ' . $title);
        $map = [
            'light blue' => 'Light Blue',
            'dark green' => 'Dark Green',
            'off white' => 'Off White',
            'maroon' => 'Maroon',
            'purple' => 'Purple',
            'yellow' => 'Yellow',
            'orange' => 'Orange',
            'peach' => 'Peach',
            'green' => 'Green',
            'white' => 'White',
            'pink' => 'Pink',
            'blue' => 'Blue',
            'red' => 'Red',
            'black' => 'Black',
        ];
        foreach ($map as $needle => $label) {
            if (str_contains($haystack, $needle)) {
                return $label;
            }
        }
        return 'Multicolor';
    }

    private function buildHumanProductTitle(string $rawTitle, string $sku, string $subcat, string $color): string
    {
        $skuClean = preg_replace('/\b(3XL|XXLL|XXL|2XL|XL|XS|S|M|L|36\/4M|01)\b\s*$/i', '', trim($sku));
        $skuClean = trim(preg_replace('/\s+/', ' ', str_replace(['3/4cord', 'co-rd', 'cord', 'cords', 'florel', 'badhni', 'aline'], ['3/4 co-ord', 'co-ord', 'co-ord', 'co-ord', 'floral', 'bandhani', 'a-line'], strtolower((string) $skuClean))));
        $skuTitle = Str::title($skuClean);

        $title = preg_replace('/\s*\(\s*\)\s*$/', '', trim($rawTitle));
        $vendorPrefixes = [
            'Dhanshree Trends', 'Dhansree Trends', 'MAHADEV CREATION',
            'Glamour Empire', 'FABGRAM FASHION', 'hvcreation1',
            'zankhi hosiery', 'kuta and plazzo', 'Granaliza',
        ];
        foreach ($vendorPrefixes as $prefix) {
            $title = preg_replace('/^' . preg_quote($prefix, '/') . '\s+/i', '', (string) $title);
        }
        $title = trim((string) $title);

        if ($subcat === 'sari') {
            return $title !== '' ? $title : 'Peach Striped Handloom Pure Cotton Saree';
        }

        if ($skuTitle !== '') {
            if ($subcat === 'salwar_kurta_dupatta') {
                return "Women's {$skuTitle} 3-Piece Ethnic Kurta Set with Dupatta";
            }
            return "Women's {$skuTitle}";
        }

        return $title !== '' ? $title : "Dhansree {$color} Ethnic Set";
    }

    private function resolveCategoryForGroup(string $subcat, string $sku, string $title): ?Category
    {
        $ctx = strtolower($subcat . ' ' . $sku . ' ' . $title);
        $slugCandidates = match (true) {
            $subcat === 'bedsheet' => ['jaipuri-bedsheets'],
            $subcat === 'apparel_set' || str_contains($ctx, 'cord') || str_contains($ctx, 'co-ord') => ['women-two-piece-sets-co-ord', 'kurta-set'],
            $subcat === 'salwar_kurta_dupatta' => ['women-suit-set', 'anarkali-kurta-sets', 'kurta-set'],
            $subcat === 'ethnic_set' => ['kurta-set', 'women-suit-set'],
            $subcat === 'sari' => ['women-fashion', 'women-suit-set'],
            default => ['women-fashion', 'women-suit-set'],
        };

        foreach ($slugCandidates as $slug) {
            $cat = Category::where('slug', $slug)->first();
            if ($cat) {
                return $cat;
            }
        }

        return Category::first();
    }

    /**
     * Create a DRAFT product (with all variant SKUs + options + stock + attributes) for a missing Flipkart group.
     *
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>|null
     */
    private function createDraftProductForGroup(array $group, ?int $adminUserId, ?Request $request): ?array
    {
        $variants = $group['variants'] ?? [];
        if (empty($variants)) {
            return null;
        }

        // Idempotency guard: if any SKU already exists in DB, return existing product without duplicating
        foreach ($variants as $v) {
            $existing = ProductVariant::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($v['sku']))])
                ->with('product')
                ->first();
            if ($existing && $existing->product) {
                return [
                    'action' => 'existing',
                    'product_id' => $existing->product->id,
                    'name' => $existing->product->name,
                    'skus' => array_column($variants, 'sku'),
                    'fsn' => $group['primary_fsn'],
                    'product' => $existing->product,
                ];
            }
        }

        $first = $variants[0];
        $category = $this->resolveCategoryForGroup(
            (string) ($group['sub_category'] ?? ''),
            (string) $first['sku'],
            (string) $group['suggested_name']
        );

        $product = DB::transaction(function () use ($group, $variants, $first, $category, $adminUserId, $request) {
            $name = Str::limit((string) $group['suggested_name'], 145, '');
            $primarySku = strtoupper(trim((string) $first['sku']));

            $created = $this->productService->create([
                'name' => $name,
                'category_id' => $category?->id,
                'card_shape' => 'PORTRAIT',
                'sku' => $primarySku,
                'price_rupees' => (float) $first['selling_price'],
                'mrp_rupees' => (float) $first['mrp'],
                'weight_grams' => (int) ($group['weight_grams'] ?? 200),
                'initial_stock' => (int) ($first['stock'] ?? 0),
                'hsn_code' => (string) ($group['hsn_code'] ?? '6211'),
                'gst_rate_bps' => ((float) $first['selling_price']) > 1000 ? 1200 : 500,
                'brand' => 'Dhansree',
                'short_description' => "Imported from Flipkart active listing ({$group['primary_fsn']}). Upload product photos and verify specifications before publishing.",
            ], $adminUserId, $request);

            // Sync Color & Size options and wire all Flipkart variant SKUs
            $colorName = (string) ($group['color'] ?: 'Multicolor');
            $sizes = array_values(array_unique(array_column($variants, 'size')));

            $colorOpt = ProductOption::create(['product_id' => $created->id, 'name' => 'Color', 'position' => 0]);
            $colorVal = ProductOptionValue::create(['option_id' => $colorOpt->id, 'value' => Str::limit($colorName, 50, ''), 'position' => 0]);

            $sizeOpt = ProductOption::create(['product_id' => $created->id, 'name' => 'Size', 'position' => 1]);
            $sizeValMap = [];
            foreach ($sizes as $sPos => $sz) {
                $sizeValMap[$sz] = ProductOptionValue::create([
                    'option_id' => $sizeOpt->id,
                    'value' => Str::limit($sz, 50, ''),
                    'position' => $sPos,
                ]);
            }

            $defaultLocation = InventoryLocation::where('is_default', true)->first()
                ?? InventoryLocation::firstOrCreate(
                    ['code' => 'MAIN'],
                    ['name' => 'Main location', 'is_active' => true, 'is_default' => true]
                );

            $primaryVariant = $created->variants()->orderBy('position')->first();

            foreach ($variants as $vPos => $vData) {
                $sz = (string) $vData['size'];
                $sVal = $sizeValMap[$sz];
                $sig = ProductVariantService::signature([$colorVal->id, $sVal->id]);
                $vSku = strtoupper(trim((string) $vData['sku']));

                if ($vPos === 0 && $primaryVariant) {
                    $primaryVariant->update([
                        'option_signature' => $sig,
                        'position' => 0,
                    ]);
                    $variantModel = $primaryVariant;
                } else {
                    $pricePaise = (int) round(((float) $vData['selling_price']) * 100);
                    $mrpPaise = (int) round(max((float) $vData['mrp'], (float) $vData['selling_price']) * 100);
                    $variantModel = ProductVariant::create([
                        'product_id' => $created->id,
                        'sku' => Str::limit($vSku, 64, ''),
                        'price_paise' => $pricePaise,
                        'mrp_paise' => $mrpPaise,
                        'weight_grams' => (int) ($vData['weight_grams'] ?? 200),
                        'option_signature' => $sig,
                        'position' => $vPos,
                        'version' => 0,
                    ]);

                    InventoryItem::firstOrCreate(
                        ['variant_id' => $variantModel->id],
                        ['backorder_policy' => BackorderPolicy::STOP_SALE, 'low_stock_threshold' => null]
                    );
                    InventoryLevel::firstOrCreate(
                        ['variant_id' => $variantModel->id, 'location_id' => $defaultLocation->id],
                        ['on_hand' => max(0, (int) ($vData['stock'] ?? 0)), 'reserved' => 0]
                    );
                }

                $variantModel->optionValues()->sync([
                    $colorVal->id => ['option_id' => $colorOpt->id],
                    $sVal->id => ['option_id' => $sizeOpt->id],
                ]);
            }

            ProductAttribute::insert([
                ['product_id' => $created->id, 'label' => 'Flipkart FSN', 'value' => Str::limit((string) $group['primary_fsn'], 120, ''), 'position' => 0],
                ['product_id' => $created->id, 'label' => 'Color', 'value' => $colorName, 'position' => 1],
                ['product_id' => $created->id, 'label' => 'Country of Origin', 'value' => 'India', 'position' => 2],
            ]);

            return $created->fresh(['category', 'variants']);
        });

        return [
            'action' => 'created',
            'product_id' => $product->id,
            'name' => $product->name,
            'category_name' => $category?->name ?? 'Women Fashion',
            'skus' => array_column($variants, 'sku'),
            'sizes' => array_values(array_unique(array_column($variants, 'size'))),
            'selling_price' => $first['selling_price'],
            'mrp' => $first['mrp'],
            'fsn' => $group['primary_fsn'],
            'product' => $product,
        ];
    }
}
