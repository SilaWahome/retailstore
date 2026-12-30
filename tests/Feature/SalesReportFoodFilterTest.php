<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportFoodFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_report_shows_food_sold_column_and_filters_by_food_item(): void
    {
        $tenant = Tenant::create([
            'name' => 'Food Filter Cafe',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX ',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $goat = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Pan Fried Goat Combo',
            'category' => 'Food',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'sku' => 'FOOD-GOAT-1',
            'price' => 35000,
            'cost' => 15000,
            'quantity' => 50,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ]);

        $pizza = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Chicken Pizza Slice',
            'category' => 'Food',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'sku' => 'FOOD-PIZZA-1',
            'price' => 12000,
            'cost' => 5000,
            'quantity' => 50,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ]);

        $saleGoat = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'customer_name' => 'Goat Buyer',
            'subtotal' => 70000,
            'discount' => 0,
            'tax' => 0,
            'total' => 70000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 70000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        SaleItem::create([
            'sale_id' => $saleGoat->id,
            'product_id' => $goat->id,
            'quantity' => 2,
            'price' => 35000,
            'total' => 70000,
        ]);

        $salePizza = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'customer_name' => 'Pizza Buyer',
            'subtotal' => 12000,
            'discount' => 0,
            'tax' => 0,
            'total' => 12000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 12000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        SaleItem::create([
            'sale_id' => $salePizza->id,
            'product_id' => $pizza->id,
            'quantity' => 1,
            'price' => 12000,
            'total' => 12000,
        ]);

        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Food / Items Sold')
            ->assertSee('id="product_id"', false)
            ->assertSee('Goat Buyer')
            ->assertSee('Pizza Buyer')
            ->assertSee('2x')
            ->assertSee('Pan Fried Goat Combo')
            ->assertSee('Chicken Pizza Slice');

        $this->actingAs($admin)
            ->get(route('reports.index', ['product_id' => $goat->id]))
            ->assertOk()
            ->assertSee('Goat Buyer')
            ->assertDontSee('Pizza Buyer');
    }
}
