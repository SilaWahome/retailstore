<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants') && !Schema::hasColumn('tenants', 'billing_cycle')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->string('billing_cycle', 20)->default('monthly')->after('selected_modules');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'billing_cycle')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('billing_cycle');
            });
        }
    }
};
