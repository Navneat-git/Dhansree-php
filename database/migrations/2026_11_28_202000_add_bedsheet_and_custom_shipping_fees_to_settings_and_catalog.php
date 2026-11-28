<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add bedsheet shipping settings to store_settings table
        Schema::table('store_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('store_settings', 'bedsheet_shipping_fee_paise')) {
                $table->unsignedInteger('bedsheet_shipping_fee_paise')->default(16000)->after('shipping_flat_rate_paise');
            }
            if (!Schema::hasColumn('store_settings', 'bedsheet_free_shipping_threshold_paise')) {
                $table->unsignedInteger('bedsheet_free_shipping_threshold_paise')->nullable()->after('bedsheet_shipping_fee_paise');
            }
        });

        // 2. Add custom shipping fee to categories table
        Schema::table('categories', function (Blueprint $table) {
            if (!Schema::hasColumn('categories', 'shipping_fee_paise')) {
                $table->unsignedInteger('shipping_fee_paise')->nullable()->after('card_shape');
            }
        });

        // 3. Add custom shipping fee to products table
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'shipping_fee_paise')) {
                $table->unsignedInteger('shipping_fee_paise')->nullable()->after('gst_rate_bps');
            }
        });

        // 4. Set initial bedsheet shipping fee to 160 rupees (16000 paise)
        DB::table('store_settings')->where('id', 1)->update([
            'bedsheet_shipping_fee_paise' => 16000,
        ]);

        // Category 11: Jaipuri Bedsheets
        DB::table('categories')
            ->where('id', 11)
            ->orWhere('slug', 'jaipuri-bedsheets')
            ->update([
                'shipping_fee_paise' => 16000,
            ]);

        // Set on existing bedsheet products
        DB::table('products')
            ->where('category_id', 11)
            ->orWhere('slug', 'like', '%bedsheet%')
            ->update([
                'shipping_fee_paise' => 16000,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            if (Schema::hasColumn('store_settings', 'bedsheet_shipping_fee_paise')) {
                $table->dropColumn('bedsheet_shipping_fee_paise');
            }
            if (Schema::hasColumn('store_settings', 'bedsheet_free_shipping_threshold_paise')) {
                $table->dropColumn('bedsheet_free_shipping_threshold_paise');
            }
        });

        Schema::table('categories', function (Blueprint $table) {
            if (Schema::hasColumn('categories', 'shipping_fee_paise')) {
                $table->dropColumn('shipping_fee_paise');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'shipping_fee_paise')) {
                $table->dropColumn('shipping_fee_paise');
            }
        });
    }
};
