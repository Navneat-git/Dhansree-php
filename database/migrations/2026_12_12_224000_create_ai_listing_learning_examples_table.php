<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ai_listing_learning_examples')) {
            Schema::create('ai_listing_learning_examples', function (Blueprint $table) {
                $table->id();
                $table->string('category', 40);
                $table->integer('admin_user_id')->nullable();
                $table->integer('product_id')->nullable();
                $table->string('product_title', 180)->default('');
                $table->text('supplier_description')->nullable();
                $table->json('optional_context_json')->nullable();
                $table->json('initial_ai_json')->nullable();
                $table->json('approved_output_json');
                $table->json('edited_fields_summary')->nullable();
                $table->boolean('is_pinned')->default(false);
                $table->timestamps(3);

                $table->index(['category', 'is_pinned', 'updated_at'], 'ai_learn_cat_pin_upd_idx');
                $table->index('product_id');
                $table->foreign('admin_user_id')->references('id')->on('admin_users')->onDelete('set null');
                $table->foreign('product_id')->references('id')->on('products')->onDelete('set null');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_listing_learning_examples');
    }
};
