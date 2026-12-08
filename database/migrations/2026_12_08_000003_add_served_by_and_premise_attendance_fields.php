<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('restaurant_orders') && !Schema::hasColumn('restaurant_orders', 'served_by_name')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                $table->string('served_by_name', 150)->nullable()->after('server_id');
            });
        }

        if (Schema::hasTable('kitchen_tickets') && !Schema::hasColumn('kitchen_tickets', 'served_by_name')) {
            Schema::table('kitchen_tickets', function (Blueprint $table) {
                $table->string('served_by_name', 150)->nullable()->after('server_id');
            });
        }

        if (Schema::hasTable('sales') && !Schema::hasColumn('sales', 'served_by_name')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->string('served_by_name', 150)->nullable()->after('user_id');
            });
        }

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (Schema::hasColumn('attendances', 'check_in')) {
                    $table->time('check_in')->nullable()->change();
                }
                if (!Schema::hasColumn('attendances', 'premise_verified_at')) {
                    $table->timestamp('premise_verified_at')->nullable()->after('shift_started_at');
                }
                if (!Schema::hasColumn('attendances', 'premise_branch_id')) {
                    $table->unsignedBigInteger('premise_branch_id')->nullable()->index()->after('branch_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('restaurant_orders') && Schema::hasColumn('restaurant_orders', 'served_by_name')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                $table->dropColumn('served_by_name');
            });
        }

        if (Schema::hasTable('kitchen_tickets') && Schema::hasColumn('kitchen_tickets', 'served_by_name')) {
            Schema::table('kitchen_tickets', function (Blueprint $table) {
                $table->dropColumn('served_by_name');
            });
        }

        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'served_by_name')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('served_by_name');
            });
        }

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (Schema::hasColumn('attendances', 'premise_verified_at')) {
                    $table->dropColumn('premise_verified_at');
                }
                if (Schema::hasColumn('attendances', 'premise_branch_id')) {
                    $table->dropColumn('premise_branch_id');
                }
            });
        }
    }
};
