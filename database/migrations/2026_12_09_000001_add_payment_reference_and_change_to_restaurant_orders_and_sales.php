<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('restaurant_orders')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('restaurant_orders', 'payment_reference')) {
                    $table->string('payment_reference', 120)->nullable()->after('payment_method');
                }
                if (!Schema::hasColumn('restaurant_orders', 'change_amount_ugx')) {
                    $table->decimal('change_amount_ugx', 12, 2)->default(0)->after('paid_amount_ugx');
                }
            });
        }

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (!Schema::hasColumn('sales', 'payment_reference')) {
                    $table->string('payment_reference', 120)->nullable()->after('payment_method');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('restaurant_orders')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('restaurant_orders', 'payment_reference')) {
                    $cols[] = 'payment_reference';
                }
                if (Schema::hasColumn('restaurant_orders', 'change_amount_ugx')) {
                    $cols[] = 'change_amount_ugx';
                }
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (Schema::hasColumn('sales', 'payment_reference')) {
                    $table->dropColumn('payment_reference');
                }
            });
        }
    }
};
