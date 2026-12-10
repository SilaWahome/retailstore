<?php

namespace Tests\Feature;

use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\KitchenTicket;
use App\Models\MenuItem;
use App\Models\MenuRecipe;
use App\Models\RestaurantOrder;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantOrderItemModifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_restaurant_and_hotel_pos_order_items_can_be_changed_or_removed_with_bom_restoration(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Palm Terrace Hotel',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'manager',
            'name' => 'Sam Manager',
        ]);

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Terrace']);
        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $area->id,
            'table_number' => 'T-07',
            'seating_capacity' => 4,
        ]);

        $beef = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Beef', 'unit' => 'g', 'stock_qty' => 1000]);
        $chicken = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Chicken', 'unit' => 'g', 'stock_qty' => 1000]);

        $burger = MenuItem::create(['tenant_id' => $tenant->id, 'name' => 'Beef Burger', 'price_ugx' => 25000, 'station' => 'kitchen']);
        $grill = MenuItem::create(['tenant_id' => $tenant->id, 'name' => 'Grilled Chicken', 'price_ugx' => 30000, 'station' => 'kitchen']);

        MenuRecipe::create(['tenant_id' => $tenant->id, 'menu_item_id' => $burger->id, 'ingredient_id' => $beef->id, 'quantity_required' => 200]);
        MenuRecipe::create(['tenant_id' => $tenant->id, 'menu_item_id' => $grill->id, 'ingredient_id' => $chicken->id, 'quantity_required' => 250]);

        // Fire 2 Beef Burgers -> Beef drops 1000 -> 600, total = 50,000
        $fireRes = $this->actingAs($manager)->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Fortunate',
            'items' => [
                ['menu_item_id' => $burger->id, 'quantity' => 2],
            ],
        ])->assertOk();

        $orderId = $fireRes->json('order.id');
        $orderItemId = $fireRes->json('order.items.0.id');
        $this->assertEquals(600.0, (float) $beef->fresh()->stock_qty);
        $this->assertEquals(50000.0, (float) $fireRes->json('order.total_amount_ugx'));

        // Change item to 1x Grilled Chicken -> Beef restored to 1000, Chicken drops to 750, total = 30,000
        $patchRes = $this->actingAs($manager)->patchJson("/restaurant/orders/{$orderId}/items/{$orderItemId}", [
            'menu_item_id' => $grill->id,
            'quantity' => 1,
            'special_notes' => 'Extra spicy',
        ])->assertOk();

        $this->assertEquals(1000.0, (float) $beef->fresh()->stock_qty);
        $this->assertEquals(750.0, (float) $chicken->fresh()->stock_qty);
        $this->assertEquals(30000.0, (float) $patchRes->json('order.total_amount_ugx'));
        $this->assertSame('Grilled Chicken', $patchRes->json('order.items.0.item_name'));
        $this->assertDatabaseHas('kitchen_ticket_items', [
            'order_item_id' => $orderItemId,
            'item_name' => 'Grilled Chicken',
            'quantity' => 1,
        ]);

        // Remove the last remaining item -> Chicken restored to 1000, order closed/cancelled, table available
        $delRes = $this->actingAs($manager)->deleteJson("/restaurant/orders/{$orderId}/items/{$orderItemId}")
            ->assertOk()
            ->assertJsonPath('order_closed', true);

        $this->assertEquals(1000.0, (float) $chicken->fresh()->stock_qty);
        $this->assertSame('cancelled', RestaurantOrder::findOrFail($orderId)->status);
        $this->assertSame('available', $table->fresh()->status);
        $this->assertNull($table->fresh()->current_order_id);
        $this->assertSame(0, KitchenTicket::where('order_id', $orderId)->count());
    }

    public function test_settled_orders_cannot_have_items_changed_or_removed(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Lock Bistro',
            'business_type' => 'restaurant',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        $manager = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'manager']);
        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Main']);
        $table = DiningTable::create(['tenant_id' => $tenant->id, 'area_id' => $area->id, 'table_number' => 'T-1', 'seating_capacity' => 2]);
        $dish = MenuItem::create(['tenant_id' => $tenant->id, 'name' => 'Pasta', 'price_ugx' => 20000, 'station' => 'kitchen']);

        $fireRes = $this->actingAs($manager)->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Martha',
            'items' => [['menu_item_id' => $dish->id, 'quantity' => 1]],
        ])->assertOk();

        $orderId = $fireRes->json('order.id');
        $orderItemId = $fireRes->json('order.items.0.id');

        $this->actingAs($manager)->postJson("/restaurant/orders/{$orderId}/settle", [
            'payment_method' => 'cash',
            'paid_amount_ugx' => 20000,
        ])->assertOk();

        $this->actingAs($manager)->patchJson("/restaurant/orders/{$orderId}/items/{$orderItemId}", [
            'menu_item_id' => $dish->id,
            'quantity' => 2,
        ])->assertStatus(422);

        $this->actingAs($manager)->deleteJson("/restaurant/orders/{$orderId}/items/{$orderItemId}")
            ->assertStatus(422);
    }
}
