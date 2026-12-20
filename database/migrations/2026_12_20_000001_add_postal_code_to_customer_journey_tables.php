<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('visitor_sessions') && !Schema::hasColumn('visitor_sessions', 'postal_code')) {
            Schema::table('visitor_sessions', function (Blueprint $table) {
                $table->string('postal_code', 20)->nullable()->index()->after('city');
            });
        }

        if (Schema::hasTable('tracked_visitors') && !Schema::hasColumn('tracked_visitors', 'postal_code')) {
            Schema::table('tracked_visitors', function (Blueprint $table) {
                $table->string('postal_code', 20)->nullable()->index()->after('city');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('visitor_sessions') && Schema::hasColumn('visitor_sessions', 'postal_code')) {
            Schema::table('visitor_sessions', function (Blueprint $table) {
                $table->dropColumn('postal_code');
            });
        }

        if (Schema::hasTable('tracked_visitors') && Schema::hasColumn('tracked_visitors', 'postal_code')) {
            Schema::table('tracked_visitors', function (Blueprint $table) {
                $table->dropColumn('postal_code');
            });
        }
    }
};
