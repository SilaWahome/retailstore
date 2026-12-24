<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (!Schema::hasColumn('sales', 'order_type')) {
                    $table->string('order_type', 20)->default('dine_in')->index();
                }
                if (!Schema::hasColumn('sales', 'mobile_money_provider')) {
                    $table->string('mobile_money_provider', 20)->nullable();
                }
            });
        }

        if (Schema::hasTable('restaurant_orders')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('restaurant_orders', 'order_type')) {
                    $table->string('order_type', 20)->default('dine_in')->index();
                }
                if (!Schema::hasColumn('restaurant_orders', 'customer_name')) {
                    $table->string('customer_name', 120)->nullable();
                }
                if (!Schema::hasColumn('restaurant_orders', 'mobile_money_provider')) {
                    $table->string('mobile_money_provider', 20)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('sales', 'order_type')) {
                    $cols[] = 'order_type';
                }
                if (Schema::hasColumn('sales', 'mobile_money_provider')) {
                    $cols[] = 'mobile_money_provider';
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('restaurant_orders')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('restaurant_orders', 'order_type')) {
                    $cols[] = 'order_type';
                }
                if (Schema::hasColumn('restaurant_orders', 'customer_name')) {
                    $cols[] = 'customer_name';
                }
                if (Schema::hasColumn('restaurant_orders', 'mobile_money_provider')) {
                    $cols[] = 'mobile_money_provider';
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
