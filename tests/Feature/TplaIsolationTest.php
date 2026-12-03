<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TplaIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_shop_tpla_is_blank_and_isolated_from_other_tenants(): void
    {
        $tenantA = Tenant::create([
            'name' => 'Busy Shop A',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $sellerA = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'role' => 'admin',
        ]);

        $productA = Product::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Sample Coffee',
            'category' => 'Drinks',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'sku' => 'COF-001',
            'price' => 10000,
            'cost' => 5000,
            'quantity' => 50,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ]);

        $saleA = Sale::create([
            'tenant_id' => $tenantA->id,
            'user_id' => $sellerA->id,
            'subtotal' => 10000,
            'discount' => 0,
            'tax' => 0,
            'total' => 10000,
            'currency_code' => 'USD',
            'exchange_rate' => 1,
            'amount_paid' => 10000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        SaleItem::create([
            'sale_id' => $saleA->id,
            'product_id' => $productA->id,
            'quantity' => 1,
            'unit_label' => 'pcs',
            'price' => 10000,
            'total' => 10000,
        ]);

        // Brand-new shop B with zero operations
        $tenantB = Tenant::create([
            'name' => 'Brand New Shop B',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $adminB = User::factory()->create([
            'tenant_id' => $tenantB->id,
            'role' => 'admin',
        ]);

        $response = $this->actingAs($adminB)->get(route('reports.index'));
        $response->assertOk();
        $response->assertSee('No trading or operating activity recorded yet.');

        $tplaReport = $response->viewData('tplaReport');
        $this->assertFalse($tplaReport['has_activity']);
        $this->assertEquals(0.0, $tplaReport['gross_sales_revenue']);
        $this->assertEquals(0.0, $tplaReport['cogs_total']);
        $this->assertEquals(0.0, $tplaReport['gross_profit']);
        $this->assertEquals(0.0, $tplaReport['net_profit_after_tax']);

        $this->assertCount(0, $response->viewData('inventorySales'));
        $this->assertCount(0, $response->viewData('staffSalesReport'));

        $csvResponse = $this->actingAs($adminB)->get(route('reports.export', ['report_type' => 'tpla_report']));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Brand New Shop B - Trading, Profit & Loss Account (TPLA)', $csvContent);
        $this->assertStringContainsString('No trading or operating activity recorded yet.', $csvContent);
        $this->assertStringNotContainsString('5,000.00', $csvContent);
    }
}
