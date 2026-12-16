<?php

use App\Models\RestaurantOrder;
use App\Models\Sale;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales') && !Schema::hasColumn('sales', 'receipt_number')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->string('receipt_number', 48)->nullable()->index()->after('id');
            });
        }

        if (Schema::hasTable('restaurant_orders') && !Schema::hasColumn('restaurant_orders', 'receipt_number')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                $table->string('receipt_number', 48)->nullable()->index()->after('id');
            });
        }

        $tenants = Tenant::all()->keyBy('id');

        if (Schema::hasTable('sales')) {
            Sale::withoutGlobalScopes()->withTrashed()->whereNull('receipt_number')->orderBy('id')->chunk(200, function ($rows) use ($tenants) {
                foreach ($rows as $sale) {
                    $tenant = $tenants->get($sale->tenant_id);
                    $at = $sale->created_at ? Carbon::parse($sale->created_at) : now();
                    $sale->updateQuietly([
                        'receipt_number' => Sale::formatReceiptNumber($tenant, (int) $sale->id, $at),
                    ]);
                }
            });
        }

        if (Schema::hasTable('restaurant_orders')) {
            RestaurantOrder::withoutGlobalScopes()->whereNull('receipt_number')->orderBy('id')->chunk(200, function ($rows) use ($tenants) {
                foreach ($rows as $order) {
                    $tenant = $tenants->get($order->tenant_id);
                    $at = $order->created_at ? Carbon::parse($order->created_at) : now();
                    $order->updateQuietly([
                        'receipt_number' => Sale::formatReceiptNumber($tenant, (int) $order->id, $at),
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('restaurant_orders') && Schema::hasColumn('restaurant_orders', 'receipt_number')) {
            Schema::table('restaurant_orders', function (Blueprint $table) {
                $table->dropColumn('receipt_number');
            });
        }

        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'receipt_number')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('receipt_number');
            });
        }
    }
};
