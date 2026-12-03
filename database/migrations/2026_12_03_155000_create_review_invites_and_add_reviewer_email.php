<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('review_invites')) {
            Schema::create('review_invites', function (Blueprint $table) {
                $table->id();
                $table->string('token', 24)->unique();
                $table->integer('product_id');
                $table->string('customer_name', 100)->nullable();
                $table->string('customer_email', 191)->nullable();
                $table->string('customer_phone', 30)->nullable();
                $table->string('variant_label', 120)->nullable();
                $table->integer('created_by_admin_user_id')->nullable();
                $table->unsignedInteger('submission_count')->default(0);
                $table->timestamp('last_submitted_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps(3);

                $table->index('product_id');
                $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
                $table->foreign('created_by_admin_user_id')->references('id')->on('admin_users')->onDelete('set null');
            });
        }

        if (Schema::hasTable('reviews')) {
            Schema::table('reviews', function (Blueprint $table) {
                if (!Schema::hasColumn('reviews', 'reviewer_email')) {
                    $table->string('reviewer_email', 191)->nullable()->after('reviewer_name');
                }
                if (!Schema::hasColumn('reviews', 'review_invite_id')) {
                    $table->unsignedBigInteger('review_invite_id')->nullable()->after('order_item_id');
                    $table->index('review_invite_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('reviews')) {
            Schema::table('reviews', function (Blueprint $table) {
                if (Schema::hasColumn('reviews', 'review_invite_id')) {
                    $table->dropIndex(['review_invite_id']);
                    $table->dropColumn('review_invite_id');
                }
                if (Schema::hasColumn('reviews', 'reviewer_email')) {
                    $table->dropColumn('reviewer_email');
                }
            });
        }

        Schema::dropIfExists('review_invites');
    }
};
