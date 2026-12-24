<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants') && !Schema::hasColumn('tenants', 'mobile_app_config')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->json('mobile_app_config')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'mobile_app_config')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('mobile_app_config');
            });
        }
    }
};
