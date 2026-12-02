<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            // Allow admin-added/imported genuine customer reviews without an online order_item_id
            $table->integer('customer_id')->nullable()->change();
            $table->integer('order_id')->nullable()->change();
            $table->integer('order_item_id')->nullable()->change();

            if (!Schema::hasColumn('reviews', 'reviewer_name')) {
                $table->string('reviewer_name', 100)->nullable()->after('customer_id');
            }
            if (!Schema::hasColumn('reviews', 'variant_label')) {
                $table->string('variant_label', 120)->nullable()->after('order_item_id');
            }
            if (!Schema::hasColumn('reviews', 'is_verified_purchase')) {
                $table->boolean('is_verified_purchase')->default(true)->after('body');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            if (Schema::hasColumn('reviews', 'is_verified_purchase')) {
                $table->dropColumn('is_verified_purchase');
            }
            if (Schema::hasColumn('reviews', 'variant_label')) {
                $table->dropColumn('variant_label');
            }
            if (Schema::hasColumn('reviews', 'reviewer_name')) {
                $table->dropColumn('reviewer_name');
            }
        });
    }
};
