<?php

declare(strict_types=1);

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Services\Storefront\CatalogBrowsingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deactivate all Home Essentials & Smart Living products so only apparel/textiles remain active.
     */
    public function up(): void
    {
        if (!Schema::hasTable('categories') || !Schema::hasTable('products')) {
            return;
        }

        $smartSlugs = CatalogBrowsingService::SMART_LIVING_SLUGS;
        $excludedSlugs = array_merge(
            CatalogBrowsingService::WOMEN_FASHION_SLUGS,
            CatalogBrowsingService::BEDSHEET_SLUGS
        );

        // Collect all root & matching Smart Living / Home Essentials category IDs
        $categoryIds = Category::whereIn('slug', $smartSlugs)
            ->whereNotIn('slug', $excludedSlugs)
            ->pluck('id')
            ->all();

        // Walk down descendant categories (e.g. home-essentials / kitchen-essentials under home-and-lifestyle)
        $frontier = $categoryIds;
        while (!empty($frontier)) {
            $childIds = Category::whereIn('parent_id', $frontier)
                ->whereNotIn('slug', $excludedSlugs)
                ->whereNotIn('id', $categoryIds)
                ->pluck('id')
                ->all();

            if (empty($childIds)) {
                break;
            }

            $categoryIds = array_values(array_unique(array_merge($categoryIds, $childIds)));
            $frontier = $childIds;
        }

        if (empty($categoryIds)) {
            return;
        }

        // Hide these categories from storefront navigation
        Category::whereIn('id', $categoryIds)->update([
            'is_visible' => false,
        ]);

        // Deactivate (archive) all non-archived products in these categories
        $productIds = Product::whereIn('category_id', $categoryIds)
            ->where('status', '!=', ProductStatus::ARCHIVED->value)
            ->pluck('id')
            ->all();

        if (!empty($productIds)) {
            Product::whereIn('id', $productIds)->update([
                'status' => ProductStatus::ARCHIVED->value,
                'archived_at' => Carbon::now('UTC'),
                'version' => DB::raw('version + 1'),
            ]);
        }

        if (Schema::hasTable('store_settings') && Schema::hasColumn('store_settings', 'smart_living_promo_product_id') && !empty($productIds)) {
            DB::table('store_settings')
                ->whereIn('smart_living_promo_product_id', $productIds)
                ->update(['smart_living_promo_product_id' => null]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentional one-way catalog deactivation; individual products can be restored from Admin > Products > Archived.
    }
};
