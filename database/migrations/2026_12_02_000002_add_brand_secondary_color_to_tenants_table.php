<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (!Schema::hasColumn('tenants', 'brand_secondary_color')) {
                $table->string('brand_secondary_color', 20)->default('#f59e0b')->after('brand_color');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (Schema::hasColumn('tenants', 'brand_secondary_color')) {
                $table->dropColumn('brand_secondary_color');
            }
        });
    }
};
