<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_product_syncs')) {
            return;
        }

        Schema::create('marketplace_product_syncs', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->string('platform', 32);
            $table->string('external_id', 120)->nullable();
            $table->string('listing_id', 120)->nullable();
            $table->unsignedInteger('matched_skus_count')->default(0);
            $table->json('matched_skus_json')->nullable();
            $table->string('marketplace_status', 32)->default('ACTIVE');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'platform']);
            $table->index(['platform', 'marketplace_status']);
            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_product_syncs');
    }
};
