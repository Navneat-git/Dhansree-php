<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('store_settings')) {
            return;
        }

        Schema::table('store_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('store_settings', 'google_automated_discounts_enabled')) {
                $table->boolean('google_automated_discounts_enabled')->default(true)->after('google_ads_id');
            }
            if (!Schema::hasColumn('store_settings', 'google_merchant_id')) {
                $table->string('google_merchant_id', 32)->nullable()->after('google_automated_discounts_enabled');
            }
            if (!Schema::hasColumn('store_settings', 'google_automated_discounts_public_key')) {
                $table->text('google_automated_discounts_public_key')->nullable()->after('google_merchant_id');
            }
            if (!Schema::hasColumn('store_settings', 'google_min_shipping_addon_paise')) {
                $table->integer('google_min_shipping_addon_paise')->default(8000)->after('google_automated_discounts_public_key');
            }
            if (!Schema::hasColumn('store_settings', 'google_min_margin_multiplier')) {
                $table->decimal('google_min_margin_multiplier', 5, 2)->default(1.30)->after('google_min_shipping_addon_paise');
            }
            if (!Schema::hasColumn('store_settings', 'google_min_profit_paise')) {
                $table->integer('google_min_profit_paise')->default(20000)->after('google_min_margin_multiplier');
            }
            if (!Schema::hasColumn('store_settings', 'google_max_extra_discount_pct')) {
                $table->decimal('google_max_extra_discount_pct', 5, 2)->nullable()->after('google_min_profit_paise');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('store_settings')) {
            return;
        }

        $cols = [
            'google_max_extra_discount_pct',
            'google_min_profit_paise',
            'google_min_margin_multiplier',
            'google_min_shipping_addon_paise',
            'google_automated_discounts_public_key',
            'google_merchant_id',
            'google_automated_discounts_enabled',
        ];

        Schema::table('store_settings', function (Blueprint $table) use ($cols) {
            foreach ($cols as $col) {
                if (Schema::hasColumn('store_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
