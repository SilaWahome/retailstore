<?php

namespace Tests\Feature;

use App\Http\Controllers\RestaurantController;
use App\Models\Currency;
use App\Models\InHouseBatch;
use App\Models\Ingredient;
use App\Models\InventoryLog;
use App\Models\MenuItem;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InHouseProductBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_in_house_product_and_log_batch_from_raw_ingredient(): void
    {
        $tenant = Tenant::create([
            'name' => 'Safari Hotel',
            'business_type' => 'hotel',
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

        $rawGroundnuts = Ingredient::create([
            'tenant_id' => $tenant->id,
            'name' => 'Raw Groundnuts',
            'unit' => 'kg',
            'stock_qty' => 10,
            'cost_per_unit' => 5000,
        ]);

        $this->actingAs($admin)
            ->post(route('products.store'), [
                'name' => 'Roasted Groundnuts 100g Pack',
                'category' => 'Snacks & Pastry',
                'sold_by' => 'pack',
                'base_unit' => 'pack',
                'price' => 3000,
                'cost' => 1000,
                'quantity' => 0,
                'low_stock_threshold' => 10,
                'is_in_house' => 1,
            ])
            ->assertRedirect(route('products.index'));

        $product = Product::where('tenant_id', $tenant->id)
            ->where('name', 'Roasted Groundnuts 100g Pack')
            ->firstOrFail();

        $this->assertTrue($product->is_in_house);

        $this->actingAs($admin)
            ->post(route('products.in-house-batch'), [
                'product_id' => $product->id,
                'ingredient_id' => $rawGroundnuts->id,
                'raw_qty_used' => 5,
                'produced_qty' => 45,
                'unit_cost' => 800,
                'notes' => 'Morning roast batch',
            ])
            ->assertRedirect(route('products.index'));

        $product->refresh();
        $rawGroundnuts->refresh();

        $this->assertEquals(45.0, (float) $product->quantity);
        $this->assertEquals(800.0, (float) $product->cost);
        $this->assertEquals(5.0, (float) $rawGroundnuts->stock_qty);

        $this->assertDatabaseHas('in_house_batches', [
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'ingredient_id' => $rawGroundnuts->id,
            'raw_qty_used' => 5,
            'produced_qty' => 45,
        ]);

        $this->assertDatabaseHas('inventory_logs', [
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'type' => 'in_house_prep',
        ]);

        $this->actingAs($admin)
            ->get(route('products.index'))
            ->assertOk()
            ->assertSee('In-House', false)
            ->assertSee('Morning roast batch');
    }

    public function test_selling_in_house_product_via_restaurant_pos_deducts_prepared_stock(): void
    {
        $tenant = Tenant::create([
            'name' => 'Lodge POS',
            'business_type' => 'hotel',
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX ',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
        ]);

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Roasted Groundnuts 100g',
            'category' => 'Snacks & Pastry',
            'sold_by' => 'pack',
            'base_unit' => 'pack',
            'sku' => 'INHOUSE-GNUT-1',
            'price' => 3000,
            'cost' => 800,
            'quantity' => 20,
            'low_stock_threshold' => 5,
            'is_active' => true,
            'is_in_house' => true,
        ]);

        $menuItem = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Roasted Groundnuts 100g',
            'price_ugx' => 3000,
            'station' => 'bar',
            'is_available' => true,
        ]);

        $order = RestaurantOrder::create([
            'tenant_id' => $tenant->id,
            'server_id' => $cashier->id,
            'status' => 'open',
            'subtotal_ugx' => 9000,
            'tax_ugx' => 0,
            'total_amount_ugx' => 9000,
        ]);

        RestaurantOrderItem::create([
            'order_id' => $order->id,
            'menu_item_id' => $menuItem->id,
            'item_name' => $menuItem->name,
            'unit_price' => 3000,
            'quantity' => 3,
            'line_total' => 9000,
        ]);

        $this->actingAs($cashier);
        app(RestaurantController::class)->recordOrderAsSale($order, 'cash', 10000);

        $product->refresh();
        $this->assertEquals(17.0, (float) $product->quantity);
        $this->assertDatabaseHas('inventory_logs', [
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'type' => 'sale',
        ]);
    }

    public function test_admin_can_create_non_edible_in_house_product_and_bulk_mark_many_products(): void
    {
        $tenant = Tenant::create([
            'name' => 'Amenities Hotel',
            'business_type' => 'hotel',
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

        $this->actingAs($admin)
            ->post(route('products.store'), [
                'name' => 'Hotel Herbal Soap Bar',
                'category' => 'Toiletries',
                'sold_by' => 'unit',
                'base_unit' => 'pcs',
                'price' => 5000,
                'cost' => 1500,
                'quantity' => 30,
                'low_stock_threshold' => 5,
                'is_in_house' => 1,
                'is_edible' => 0,
            ])
            ->assertRedirect(route('products.index'));

        $soap = Product::where('tenant_id', $tenant->id)
            ->where('name', 'Hotel Herbal Soap Bar')
            ->firstOrFail();

        $this->assertTrue($soap->is_in_house);
        $this->assertFalse($soap->is_edible);

        $lotion = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Hotel Body Lotion',
            'category' => 'Toiletries',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'sku' => 'LOTION-1',
            'price' => 8000,
            'cost' => 2500,
            'quantity' => 15,
            'low_stock_threshold' => 3,
            'is_active' => true,
        ]);

        $towel = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Branded Hand Towel',
            'category' => 'Amenities',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'sku' => 'TOWEL-1',
            'price' => 12000,
            'cost' => 4000,
            'quantity' => 10,
            'low_stock_threshold' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('products.bulk-in-house'), [
                'product_ids' => [$lotion->id, $towel->id],
                'action' => 'mark_in_house_non_edible',
            ])
            ->assertRedirect(route('products.index'));

        $lotion->refresh();
        $towel->refresh();
        $this->assertTrue($lotion->is_in_house);
        $this->assertFalse($lotion->is_edible);
        $this->assertTrue($towel->is_in_house);
        $this->assertFalse($towel->is_edible);

        $this->actingAs($admin)
            ->get(route('products.index'))
            ->assertOk()
            ->assertSee('Non-Edible')
            ->assertSee('id="bulk-in-house-form"', false);
    }
}
