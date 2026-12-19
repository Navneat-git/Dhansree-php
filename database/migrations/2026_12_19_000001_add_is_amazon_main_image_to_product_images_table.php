<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_images') && !Schema::hasColumn('product_images', 'is_amazon_main_image')) {
            Schema::table('product_images', function (Blueprint $table) {
                $table->boolean('is_amazon_main_image')->default(false)->after('is_actual_product_image');
                $table->index(['product_id', 'is_amazon_main_image'], 'product_images_prod_amazon_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_images') && Schema::hasColumn('product_images', 'is_amazon_main_image')) {
            Schema::table('product_images', function (Blueprint $table) {
                $table->dropIndex('product_images_prod_amazon_idx');
                $table->dropColumn('is_amazon_main_image');
            });
        }
    }
};
