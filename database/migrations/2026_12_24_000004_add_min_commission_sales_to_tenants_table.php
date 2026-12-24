<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants') && !Schema::hasColumn('tenants', 'min_commission_sales')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->decimal('min_commission_sales', 12, 2)->default(300000.00);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'min_commission_sales')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('min_commission_sales');
            });
        }
    }
};
