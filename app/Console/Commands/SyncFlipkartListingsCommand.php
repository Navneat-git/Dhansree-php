<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Marketplace\FlipkartInventorySyncService;
use Illuminate\Console\Command;

class SyncFlipkartListingsCommand extends Command
{
    protected $signature = 'marketplace:sync-flipkart
                            {file : Path to Flipkart Seller Hub active listings .xls or .xlsx file}
                            {--create-drafts : Create DRAFT products for genuinely missing Flipkart SKUs}';

    protected $description = 'Cross-validate Flipkart active listings export by SKU against catalog, mark uploaded products, and optionally create DRAFT listings for missing products.';

    public function handle(FlipkartInventorySyncService $syncService): int
    {
        $file = (string) $this->argument('file');
        if (!file_exists($file)) {
            $this->error("File not found: {$file}");
            return self::FAILURE;
        }

        $rows = $syncService->parseFile($file);
        $result = $syncService->syncFromParsedRows(
            $rows,
            createDrafts: (bool) $this->option('create-drafts')
        );

        $this->info('Parsed Flipkart rows: ' . $result['total_rows']);
        $this->info('Matched catalog products marked on Flipkart: ' . count($result['matched_products']));
        $this->info('Typo / sibling SKUs matched to existing products: ' . count($result['typo_matches']));
        $this->info('Missing product groups detected: ' . count($result['unmatched_groups']));

        if ($this->option('create-drafts')) {
            $this->info('Draft listings created/resolved: ' . count($result['created_drafts']));
        }

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
