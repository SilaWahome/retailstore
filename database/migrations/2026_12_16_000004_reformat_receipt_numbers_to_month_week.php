<?php

use App\Models\RestaurantOrder;
use App\Models\Sale;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tenants = Tenant::all()->keyBy('id');

        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'receipt_number')) {
            Sale::withoutGlobalScopes()->withTrashed()->orderBy('id')->chunk(200, function ($rows) use ($tenants) {
                foreach ($rows as $sale) {
                    $tenant = $tenants->get($sale->tenant_id);
                    $at = $sale->created_at ? Carbon::parse($sale->created_at) : now();
                    $sale->updateQuietly([
                        'receipt_number' => Sale::formatReceiptNumber($tenant, (int) $sale->id, $at),
                    ]);
                }
            });
        }

        if (Schema::hasTable('restaurant_orders') && Schema::hasColumn('restaurant_orders', 'receipt_number')) {
            RestaurantOrder::withoutGlobalScopes()->orderBy('id')->chunk(200, function ($rows) use ($tenants) {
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
        // Non-destructive reformat
    }
};
