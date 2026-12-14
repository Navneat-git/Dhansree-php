<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('bulk_invoice_items', 'cost_price_paise')) {
            Schema::table('bulk_invoice_items', function (Blueprint $table) {
                $table->unsignedBigInteger('cost_price_paise')->nullable()->after('unit_price_paise');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_invoice_items', 'cost_price_paise')) {
            Schema::table('bulk_invoice_items', function (Blueprint $table) {
                $table->dropColumn('cost_price_paise');
            });
        }
    }
};
