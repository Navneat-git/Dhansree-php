<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Product;
use App\Models\SeoRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Target retained category: "Women Two-Piece Sets(Co-ord)" (slug: women-two-piece-sets-co-ord)
        $targetCategory = Category::where('slug', 'women-two-piece-sets-co-ord')->first();
        if (!$targetCategory) {
            $targetCategory = Category::find(7);
        }

        // 2. Duplicate category to merge: "Women Two-Piece Sets Co-ords" (slug: women-two-piece-sets-co-ords)
        $dupCategory = Category::where('slug', 'women-two-piece-sets-co-ords')->first();
        if (!$dupCategory) {
            $dupCategory = Category::find(6);
        }

        if ($targetCategory && $dupCategory && $targetCategory->id !== $dupCategory->id) {
            // Reassign any products under duplicate category to target category
            Product::where('category_id', $dupCategory->id)->update([
                'category_id' => $targetCategory->id,
            ]);

            // Reassign any child categories if any
            Category::where('parent_id', $dupCategory->id)->update([
                'parent_id' => $targetCategory->id,
            ]);

            // Remove collection_categories associations for duplicate category (target is already present)
            if (DB::getSchemaBuilder()->hasTable('collection_categories')) {
                DB::table('collection_categories')->where('category_id', $dupCategory->id)->delete();
            }

            // Remove any size_charts associations for duplicate category
            if (DB::getSchemaBuilder()->hasTable('size_charts')) {
                DB::table('size_charts')->where('category_id', $dupCategory->id)->delete();
            }

            // Add permanent 301 redirects for SEO integrity
            if (DB::getSchemaBuilder()->hasTable('seo_redirects')) {
                $redirectPaths = [
                    '/women-two-piece-sets-co-ords',
                    '/category/women-two-piece-sets-co-ords',
                ];

                foreach ($redirectPaths as $src) {
                    SeoRedirect::updateOrCreate(
                        ['source_path' => $src],
                        [
                            'destination_path' => '/women-two-piece-sets-co-ord',
                            'status_code' => 301,
                            'origin' => \App\Enums\SeoRedirectOrigin::AUTOMATIC,
                            'is_active' => true,
                        ]
                    );
                }
            }

            // Delete the duplicate category
            $dupCategory->delete();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way data merge to maintain category consistency
    }
};
