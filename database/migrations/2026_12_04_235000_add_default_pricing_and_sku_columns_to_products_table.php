<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store base SKU, cost, selling price, MRP, and stock defaults on products
     * so deleting auto-created or existing variants never resets form defaults.
     */
    public function up(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'default_sku')) {
                $table->string('default_sku', 64)->nullable()->after('slug');
            }
            if (!Schema::hasColumn('products', 'default_price_paise')) {
                $table->integer('default_price_paise')->nullable()->after('default_sku');
            }
            if (!Schema::hasColumn('products', 'default_mrp_paise')) {
                $table->integer('default_mrp_paise')->nullable()->after('default_price_paise');
            }
            if (!Schema::hasColumn('products', 'default_cost_paise')) {
                $table->integer('default_cost_paise')->nullable()->after('default_mrp_paise');
            }
            if (!Schema::hasColumn('products', 'default_stock')) {
                $table->integer('default_stock')->nullable()->after('default_cost_paise');
            }
        });

        // Backfill from existing first live variant (or first variant) for existing products
        $products = DB::table('products')->select('id', 'default_sku', 'default_price_paise')->get();
        foreach ($products as $p) {
            if ($p->default_sku !== null && $p->default_price_paise !== null) {
                continue;
            }

            $variant = DB::table('product_variants')
                ->where('product_id', $p->id)
                ->orderByRaw('archived_at IS NOT NULL ASC')
                ->orderBy('position')
                ->orderBy('id')
                ->first();

            if (!$variant) {
                continue;
            }

            $onHand = (int) DB::table('inventory_levels')
                ->where('variant_id', $variant->id)
                ->sum('on_hand');

            DB::table('products')
                ->where('id', $p->id)
                ->update([
                    'default_sku' => $p->default_sku ?? $variant->sku,
                    'default_price_paise' => $p->default_price_paise ?? $variant->price_paise,
                    'default_mrp_paise' => $variant->mrp_paise,
                    'default_cost_paise' => $variant->cost_paise,
                    'default_stock' => $onHand,
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('products', 'default_sku') ? 'default_sku' : null,
                Schema::hasColumn('products', 'default_price_paise') ? 'default_price_paise' : null,
                Schema::hasColumn('products', 'default_mrp_paise') ? 'default_mrp_paise' : null,
                Schema::hasColumn('products', 'default_cost_paise') ? 'default_cost_paise' : null,
                Schema::hasColumn('products', 'default_stock') ? 'default_stock' : null,
            ]);

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
