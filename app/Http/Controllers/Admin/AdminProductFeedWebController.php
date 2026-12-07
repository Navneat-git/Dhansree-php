<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Feeds\ProductFeedService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AdminProductFeedWebController extends Controller
{
    public function __construct(
        private readonly ProductFeedService $feedService
    ) {}

    /**
     * Display product feeds management screen.
     */
    public function index(): View
    {
        $status = $this->feedService->getFeedStatus();

        $activeProductsCount = Product::where('status', \App\Enums\ProductStatus::ACTIVE)->count();
        $activeVariants = ProductVariant::with('product')
            ->whereNull('archived_at')
            ->whereHas('product', fn($q) => $q->where('status', \App\Enums\ProductStatus::ACTIVE))
            ->get();
        $activeVariantsCount = $activeVariants->count();

        $store = \App\Models\StoreSettings::current();
        $eligibleAutoDiscountsCount = 0;
        $withCostCount = 0;

        foreach ($activeVariants as $v) {
            $costRupees = ($v->cost_paise !== null && $v->cost_paise > 0) ? ($v->cost_paise / 100) : 0.0;
            if ($costRupees > 0) {
                $withCostCount++;
                $calc = $store->calculateDiscountedPrice($v->price_rupees, $v->mrp_rupees);
                $res = $store->computeGoogleAutomatedPricing((float) $costRupees, (float) ($calc['discounted_price'] ?? $v->price_rupees));
                if ($res['cogs'] !== null && $res['min_price'] !== null) {
                    $eligibleAutoDiscountsCount++;
                }
            }
        }

        $missingCostProductsCount = Product::where('status', \App\Enums\ProductStatus::ACTIVE)
            ->whereHas('variants', fn($vq) => $vq->whereNull('archived_at')->where(fn($cq) => $cq->whereNull('cost_paise')->orWhere('cost_paise', '<=', 0)))
            ->count();

        $autoDiscountStats = [
            'enabled' => (bool) ($store->google_automated_discounts_enabled ?? true),
            'merchant_id_set' => !empty($store->google_merchant_id),
            'public_key_set' => !empty($store->google_automated_discounts_public_key),
            'eligible_variants' => $eligibleAutoDiscountsCount,
            'with_cost_variants' => $withCostCount,
            'total_variants' => $activeVariantsCount,
            'coverage_pct' => $activeVariantsCount > 0 ? round(($eligibleAutoDiscountsCount / $activeVariantsCount) * 100, 1) : 0,
            'missing_cost_products' => $missingCostProductsCount,
            'shipping_addon_rupees' => round(($store->google_min_shipping_addon_paise ?? 8000) / 100, 0),
            'min_margin_multiplier' => (float) ($store->google_min_margin_multiplier ?? 1.30),
            'min_profit_rupees' => round(($store->google_min_profit_paise ?? 20000) / 100, 0),
        ];

        return view('admin.feeds.index', [
            'meta' => $status['meta'],
            'google' => $status['google'],
            'publicDirectoryWritable' => $status['public_directory_writable'] ?? true,
            'activeProductsCount' => $activeProductsCount,
            'activeVariantsCount' => $activeVariantsCount,
            'autoDiscountStats' => $autoDiscountStats,
        ]);
    }

    /**
     * Generate or regenerate feed files.
     */
    public function generate(Request $request): RedirectResponse
    {
        $type = $request->input('type', 'all');

        try {
            if ($type === 'meta') {
                $metaContent = $this->feedService->generateMetaCatalogCsv(save: false);
                $result = $this->feedService->saveFeed(
                    ProductFeedService::META_FILENAME,
                    $metaContent,
                    ['meta-catalog.csv']
                );
                $wrotePublic = $result['wrote_to_public'] ?? true;
                $message = $wrotePublic
                    ? 'Meta Catalog Feed (meta_catalog.csv) generated and placed in the public folder.'
                    : 'Meta Catalog Feed generated and saved to application storage. Feed is live at /feeds/meta_catalog.csv. (Optional: run "chmod -R 777 public/feeds" on server for direct public static caching).';
            } elseif ($type === 'google') {
                $googleContent = $this->feedService->generateGoogleMerchantCsv(save: false);
                $result = $this->feedService->saveFeed(
                    ProductFeedService::GOOGLE_FILENAME,
                    $googleContent,
                    ['google-merchant.csv']
                );
                $wrotePublic = $result['wrote_to_public'] ?? true;
                $message = $wrotePublic
                    ? 'Google Merchant Center Feed (google_merchant.csv) generated and placed in the public folder.'
                    : 'Google Merchant Center Feed generated and saved to application storage. Feed is live at /feeds/google_merchant.csv. (Optional: run "chmod -R 777 public/feeds" on server for direct public static caching).';
            } else {
                $results = $this->feedService->generateAllFeeds();
                $wrotePublic = ($results['meta']['wrote_to_public'] ?? true) && ($results['google']['wrote_to_public'] ?? true);
                $message = $wrotePublic
                    ? 'Both Meta Business and Google Merchant Center feeds generated and placed in the public folder.'
                    : 'Both Meta Business and Google Merchant Center feeds generated and saved to application storage. Feeds are live at /feeds/meta_catalog.csv and /feeds/google_merchant.csv. (Optional: run "chmod -R 777 public/feeds" on server for direct public static caching).';
            }

            return redirect()->route('admin.feeds.index')->with('success', $message);
        } catch (Throwable $e) {
            return redirect()->route('admin.feeds.index')->with('error', 'Feed generation failed: ' . $e->getMessage());
        }
    }

    /**
     * Download CSV feed file directly.
     */
    public function download(string $type): BinaryFileResponse|\Illuminate\Http\Response|RedirectResponse
    {
        $filename = ($type === 'google')
            ? ProductFeedService::GOOGLE_FILENAME
            : ProductFeedService::META_FILENAME;

        $path = $this->feedService->resolveFeedFilePath($filename);

        if (!$path || !file_exists($path)) {
            if ($type === 'google') {
                $this->feedService->generateGoogleMerchantCsv();
            } else {
                $this->feedService->generateMetaCatalogCsv();
            }
            $path = $this->feedService->resolveFeedFilePath($filename);
        }

        if ($path && file_exists($path) && is_readable($path)) {
            return response()->download($path, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        // Stream generated in-memory fallback
        $content = ($type === 'google')
            ? $this->feedService->generateGoogleMerchantCsv(save: false)
            : $this->feedService->generateMetaCatalogCsv(save: false);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
