<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('store_settings', 'meta_capi_access_token')) {
                $table->text('meta_capi_access_token')->nullable()->after('ads_meta_pixel_id');
            }
            if (!Schema::hasColumn('store_settings', 'meta_test_event_code')) {
                $table->string('meta_test_event_code', 64)->nullable()->after('meta_capi_access_token');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'meta_purchase_sent_at')) {
                $table->timestamp('meta_purchase_sent_at')->nullable()->after('invoice_issued_at');
            }
            if (!Schema::hasColumn('orders', 'meta_purchase_browser_tracked_at')) {
                $table->timestamp('meta_purchase_browser_tracked_at')->nullable()->after('meta_purchase_sent_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('store_settings', 'meta_capi_access_token') ? 'meta_capi_access_token' : null,
                Schema::hasColumn('store_settings', 'meta_test_event_code') ? 'meta_test_event_code' : null,
            ]));
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('orders', 'meta_purchase_sent_at') ? 'meta_purchase_sent_at' : null,
                Schema::hasColumn('orders', 'meta_purchase_browser_tracked_at') ? 'meta_purchase_browser_tracked_at' : null,
            ]));
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
