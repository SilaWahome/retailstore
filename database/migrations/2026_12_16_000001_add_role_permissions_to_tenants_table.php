<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants') && !Schema::hasColumn('tenants', 'role_permissions')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->json('role_permissions')->nullable()->after('tax_rate');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'role_permissions')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('role_permissions');
            });
        }
    }
};
