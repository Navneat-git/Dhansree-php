<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('store_settings', 'bedsheet_sizes')) {
                $table->text('bedsheet_sizes')->nullable()->after('bedsheet_free_shipping_threshold_paise');
            }
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            if (Schema::hasColumn('store_settings', 'bedsheet_sizes')) {
                $table->dropColumn('bedsheet_sizes');
            }
        });
    }
};
