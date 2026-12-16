<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'opening_time')) {
                    $table->string('opening_time', 10)->nullable()->after('tax_rate');
                }
                if (!Schema::hasColumn('tenants', 'closing_time')) {
                    $table->string('closing_time', 10)->nullable()->after('opening_time');
                }
                if (!Schema::hasColumn('tenants', 'off_day')) {
                    $table->string('off_day', 20)->nullable()->after('closing_time');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                foreach (['off_day', 'closing_time', 'opening_time'] as $col) {
                    if (Schema::hasColumn('tenants', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
