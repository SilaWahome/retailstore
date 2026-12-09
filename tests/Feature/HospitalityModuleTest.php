<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuRecipe;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HospitalityModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscription_plans_are_seeded_with_ugx_tiers(): void
    {
        $this->assertDatabaseHas('subscription_plans', ['slug' => 'retail-basic', 'price_ugx' => 25000]);
        $this->assertDatabaseHas('subscription_plans', ['slug' => 'restaurant-only', 'price_ugx' => 100000]);
        $this->assertDatabaseHas('subscription_plans', ['slug' => 'hotel-starter', 'price_ugx' => 170000, 'room_limit' => 15]);
        $this->assertDatabaseHas('subscription_plans', ['slug' => 'hotel-pro', 'price_ugx' => 250000, 'room_limit' => null]);
    }

    public function test_registration_assigns_business_type_and_plan(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();

        $response = $this->post('/register', [
            'shop_name' => 'Serena Test Hotel',
            'business_name' => 'Serena Ltd',
            'business_type' => 'hotel',
            'plan_id' => $hotelPro->id,
            'name' => 'Alice Admin',
            'email' => 'alice@serena.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'country_code' => 'UG',
            'currency_code' => 'UGX',
            'currency_symbol' => 'UGX',
        ]);

        $response->assertRedirect('/');
        $tenant = Tenant::where('name', 'Serena Test Hotel')->firstOrFail();
        $this->assertSame('hotel', $tenant->business_type);
        $this->assertSame($hotelPro->id, $tenant->current_plan_id);
        $this->assertTrue($tenant->canAccess('charge_to_room'));
    }

    public function test_role_routing_and_access_isolation(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Luxe Resort',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        $kitchen = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Chef Bob',
            'email' => 'chef@luxe.test',
            'password' => 'password',
            'role' => 'kitchen',
        ]);

        $receptionist = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grace Frontdesk',
            'email' => 'grace@luxe.test',
            'password' => 'password',
            'role' => 'receptionist',
        ]);

        $this->actingAs($kitchen)->get('/')->assertRedirect(route('restaurant.kds'));
        $this->actingAs($kitchen)->get('/restaurant/kds')->assertOk();
        $this->actingAs($kitchen)->get('/hotel/rooms')->assertForbidden();

        $this->actingAs($receptionist)->get('/')->assertRedirect(route('hotel.rooms'));
        $this->actingAs($receptionist)->get('/hotel/rooms')->assertOk();
        $this->actingAs($receptionist)->get('/restaurant/kds')->assertForbidden();
    }

    public function test_restaurant_fire_order_deducts_bom_and_hotel_charge_to_room_posts_to_folio(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Grand Hotel',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Manager',
            'email' => 'mgr@grand.test',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->actingAs($admin);

        // Setup Restaurant
        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Main Dining']);
        $table = DiningTable::create(['tenant_id' => $tenant->id, 'area_id' => $area->id, 'table_number' => 'T-01', 'seating_capacity' => 4]);
        $burger = MenuItem::create(['tenant_id' => $tenant->id, 'name' => 'Beef Burger', 'price_ugx' => 25000, 'station' => 'kitchen']);
        $beef = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Ground Beef', 'unit' => 'g', 'stock_qty' => 1000]);
        MenuRecipe::create(['tenant_id' => $tenant->id, 'menu_item_id' => $burger->id, 'ingredient_id' => $beef->id, 'quantity_required' => 150]);

        // Fire 2 burgers
        $fireRes = $this->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'items' => [
                ['menu_item_id' => $burger->id, 'quantity' => 2, 'seat_number' => 1, 'special_notes' => 'No onions'],
            ],
        ]);
        $fireRes->assertOk();
        $orderId = $fireRes->json('order.id');

        $this->assertEquals(700, (float) $beef->fresh()->stock_qty);
        $this->assertEquals('occupied', $table->fresh()->status);
        $this->assertDatabaseHas('kitchen_tickets', ['order_id' => $orderId, 'station' => 'kitchen', 'status' => 'pending']);

        // Setup Hotel Room & Check-In
        $roomType = RoomType::create(['tenant_id' => $tenant->id, 'name' => 'Deluxe', 'base_price_ugx' => 150000, 'capacity' => 2]);
        $room = Room::create(['tenant_id' => $tenant->id, 'room_type_id' => $roomType->id, 'room_number' => '204']);

        $this->post('/hotel/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'John Okello',
            'guest_phone' => '0772000000',
            'check_in_date' => '2026-11-14',
            'check_out_date' => '2026-11-16',
            'check_in_now' => true,
        ])->assertRedirect();

        $booking = Booking::where('room_id', $room->id)->firstOrFail();
        $this->assertEquals(300000, (float) $booking->folio->total_charges_ugx);

        // Post Restaurant Order to Room 204
        $chargeRes = $this->postJson('/hotel/charge-to-room', [
            'order_id' => $orderId,
            'room_id' => $room->id,
        ]);
        $chargeRes->assertOk();
        $this->assertEquals(350000, (float) $booking->folio->fresh()->total_charges_ugx);
        $this->assertEquals('available', $table->fresh()->status);
    }

    public function test_hotel_starter_enforces_15_room_limit(): void
    {
        $starter = SubscriptionPlan::where('slug', 'hotel-starter')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Starter Inn',
            'business_type' => 'hotel',
            'current_plan_id' => $starter->id,
            'subscription_status' => 'active',
        ]);
        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'email' => 'owner@starter.test',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $this->actingAs($admin);

        $rt = RoomType::create(['tenant_id' => $tenant->id, 'name' => 'Standard', 'base_price_ugx' => 80000, 'capacity' => 2]);
        for ($i = 1; $i <= 15; $i++) {
            Room::create(['tenant_id' => $tenant->id, 'room_type_id' => $rt->id, 'room_number' => "10{$i}"]);
        }

        $res = $this->post('/hotel/rooms', [
            'room_type_id' => $rt->id,
            'room_number' => '116',
        ]);
        $res->assertSessionHasErrors('room_limit');
        $this->assertEquals(15, Room::count());
    }

    public function test_kitchen_priced_addons_with_quantities_kot_and_sale_settlement(): void
    {
        $restaurantPlan = SubscriptionPlan::where('slug', 'restaurant-only')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Pizza House',
            'country_code' => 'UG',
            'business_type' => 'restaurant',
            'current_plan_id' => $restaurantPlan->id,
            'subscription_status' => 'active',
        ]);

        \App\Models\Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'USh',
            'exchange_rate' => 1.0,
            'is_base' => true,
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Chef Admin',
            'email' => 'chef@pizzahouse.test',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $this->actingAs($admin);

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Main Dining']);
        $table = DiningTable::create(['tenant_id' => $tenant->id, 'area_id' => $area->id, 'table_number' => 'P1']);

        // 1. Create Pizza Add-ons group with Extra Cheese @ 3000, add Olives @ 2000, update Extra Cheese -> 3500
        $this->post('/restaurant/modifier-groups', [
            'name' => 'Pizza Add-ons',
            'min_selections' => 0,
            'max_selections' => 10,
            'options' => [
                ['name' => 'Extra Cheese', 'extra_price' => 3000],
            ],
        ])->assertRedirect();

        $group = \App\Models\MenuModifierGroup::where('tenant_id', $tenant->id)->firstOrFail();
        $extraCheese = \App\Models\MenuModifier::where('group_id', $group->id)->where('name', 'Extra Cheese')->firstOrFail();

        $this->postJson("/restaurant/modifier-groups/{$group->id}/options", [
            'name' => 'Olives',
            'extra_price' => 2000,
        ])->assertOk();

        $this->patchJson("/restaurant/modifiers/{$extraCheese->id}", [
            'extra_price' => 3500,
        ])->assertOk();
        $this->assertEquals(3500.0, (float) $extraCheese->fresh()->extra_price);

        $pizza = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Margherita Pizza',
            'price_ugx' => 25000,
            'station' => 'kitchen',
        ]);

        // Link modifier group to existing Pizza item
        $this->patchJson("/restaurant/menu-items/{$pizza->id}/modifier-groups", [
            'modifier_group_ids' => [$group->id],
        ])->assertOk();
        $this->assertTrue($pizza->fresh()->modifierGroups->contains('id', $group->id));

        // 2. Fire 1x Pizza with 2x Extra Cheese (7000) + 1x Custom Extra Sauce (1500) = 33,500 & assign waitress
        $fireRes = $this->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Sarah Waitress',
            'items' => [
                [
                    'menu_item_id' => $pizza->id,
                    'quantity' => 1,
                    'seat_number' => 1,
                    'modifiers' => [
                        ['id' => $extraCheese->id, 'name' => 'Extra Cheese', 'quantity' => 2],
                        ['id' => null, 'name' => 'Extra Sauce', 'extra_price' => 1500, 'quantity' => 1],
                    ],
                ],
            ],
        ]);
        $fireRes->assertOk();
        $orderId = $fireRes->json('order.id');
        $this->assertSame('Sarah Waitress', $fireRes->json('order.served_by_name'));

        $orderItem = \App\Models\RestaurantOrderItem::where('order_id', $orderId)->firstOrFail();
        $this->assertEquals(8500.0, (float) $orderItem->modifiers_total);
        $this->assertEquals(33500.0, (float) $fireRes->json('order.subtotal_ugx'));

        $ticket = \App\Models\KitchenTicket::where('order_id', $orderId)->firstOrFail();
        $this->assertSame('Sarah Waitress', $ticket->served_by_name);

        $ticketItem = \App\Models\KitchenTicketItem::where('order_item_id', $orderItem->id)->firstOrFail();
        $this->assertStringContainsString('2x Extra Cheese', (string) $ticketItem->modifiers_summary);
        $this->assertStringContainsString('1x Extra Sauce', (string) $ticketItem->modifiers_summary);

        // 3. Settle order & confirm Sale + SaleItem reflect Pizza + add-ons total and waitress attribution
        $this->postJson("/restaurant/orders/{$orderId}/settle", [
            'payment_method' => 'cash',
            'paid_amount_ugx' => 33500,
            'release_table' => true,
        ])->assertOk();

        $sale = \App\Models\Sale::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertEquals(33500.0, (float) $sale->total);
        $this->assertSame('Sarah Waitress', $sale->served_by_name);

        $saleItem = \App\Models\SaleItem::where('sale_id', $sale->id)->firstOrFail();
        $this->assertEquals(1.0, (float) $saleItem->quantity);
        $this->assertEquals(33500.0, (float) $saleItem->price);
        $this->assertEquals(33500.0, (float) $saleItem->total);
    }

    public function test_manager_can_transfer_and_delete_table_from_3d_layout_with_open_order_protection(): void
    {
        $restaurantPlan = SubscriptionPlan::where('slug', 'restaurant-only')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Terrace Bistro',
            'country_code' => 'UG',
            'business_type' => 'restaurant',
            'current_plan_id' => $restaurantPlan->id,
            'subscription_status' => 'active',
        ]);
        $otherTenant = Tenant::create([
            'name' => 'Other Bistro',
            'country_code' => 'UG',
            'business_type' => 'restaurant',
            'current_plan_id' => $restaurantPlan->id,
            'subscription_status' => 'active',
        ]);

        $manager = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Floor Manager',
            'email' => 'manager@terrace.test',
            'password' => 'password',
            'role' => 'manager',
        ]);
        $cashier = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Desk Cashier',
            'email' => 'cashier@terrace.test',
            'password' => 'password',
            'role' => 'cashier',
        ]);

        $areaMain = DiningArea::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Hall',
            'width_m' => 14,
            'length_m' => 10,
        ]);
        $areaTerrace = DiningArea::create([
            'tenant_id' => $tenant->id,
            'name' => 'Garden Terrace',
            'width_m' => 8,
            'length_m' => 6,
        ]);
        $foreignArea = DiningArea::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign Lounge',
            'width_m' => 10,
            'length_m' => 10,
        ]);

        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $areaMain->id,
            'table_number' => 'T12',
            'seating_capacity' => 4,
            'status' => 'available',
        ]);

        // Cashier cannot transfer or delete tables
        $this->actingAs($cashier)
            ->patchJson("/restaurant/tables/{$table->id}/transfer-area", [
                'target_area_id' => $areaTerrace->id,
            ])
            ->assertStatus(403);

        $this->actingAs($cashier)
            ->deleteJson("/restaurant/tables/{$table->id}")
            ->assertStatus(403);

        // Manager cannot transfer table into another tenant's area
        $this->actingAs($manager)
            ->patchJson("/restaurant/tables/{$table->id}/transfer-area", [
                'target_area_id' => $foreignArea->id,
            ])
            ->assertStatus(404);

        // Manager transfers table from Main Hall to Garden Terrace
        $transferRes = $this->actingAs($manager)
            ->patchJson("/restaurant/tables/{$table->id}/transfer-area", [
                'target_area_id' => $areaTerrace->id,
            ])
            ->assertOk()
            ->assertJsonPath('transferred', true)
            ->assertJsonPath('target_area_id', $areaTerrace->id);

        $table->refresh();
        $this->assertSame($areaTerrace->id, $table->area_id);
        $this->assertLessThanOrEqual($areaTerrace->width_m, $table->pos_x);
        $this->assertLessThanOrEqual($areaTerrace->length_m, $table->pos_z);

        // Attach active open order -> delete must be blocked with 422
        $openOrder = \App\Models\RestaurantOrder::create([
            'tenant_id' => $tenant->id,
            'table_id' => $table->id,
            'server_id' => $manager->id,
            'served_by_name' => 'Grace',
            'status' => 'open',
            'subtotal_ugx' => 10000,
            'tax_ugx' => 0,
            'total_amount_ugx' => 10000,
        ]);
        $table->update([
            'status' => 'occupied',
            'current_order_id' => $openOrder->id,
        ]);

        $this->actingAs($manager)
            ->deleteJson("/restaurant/tables/{$table->id}")
            ->assertStatus(422);

        $this->assertNotNull(DiningTable::find($table->id));

        // Mark order paid & free table -> delete succeeds
        $openOrder->update(['status' => 'paid']);
        $table->update([
            'status' => 'available',
            'current_order_id' => null,
        ]);

        $this->actingAs($manager)
            ->deleteJson("/restaurant/tables/{$table->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertNull(DiningTable::find($table->id));
    }

    public function test_restaurant_settle_tracks_cash_change_and_mobile_money_transaction_id(): void
    {
        $restaurantPlan = SubscriptionPlan::where('slug', 'restaurant-only')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Safari Grill & Hotel',
            'country_code' => 'UG',
            'business_type' => 'hotel',
            'current_plan_id' => $restaurantPlan->id,
            'subscription_status' => 'active',
        ]);

        \App\Models\Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX',
            'exchange_rate' => 1.0,
            'is_base' => true,
        ]);

        $manager = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Bar Manager',
            'email' => 'bar@safarigrill.test',
            'password' => 'password',
            'role' => 'manager',
        ]);
        $this->actingAs($manager);

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Poolside']);
        $tableA = DiningTable::create(['tenant_id' => $tenant->id, 'area_id' => $area->id, 'table_number' => 'P1']);
        $tableB = DiningTable::create(['tenant_id' => $tenant->id, 'area_id' => $area->id, 'table_number' => 'P2']);

        $burger = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grilled Burger',
            'price_ugx' => 18000,
            'station' => 'kitchen',
        ]);

        // 1. Cash order with 50,000 offered against 18,000 total -> 32,000 change
        $fireCash = $this->postJson('/restaurant/orders/fire', [
            'table_id' => $tableA->id,
            'served_by_name' => 'Brenda',
            'direct_only' => true,
            'items' => [
                ['menu_item_id' => $burger->id, 'quantity' => 1, 'seat_number' => 1, 'modifiers' => []],
            ],
        ])->assertOk();
        $cashOrderId = $fireCash->json('order.id');

        $settleCash = $this->postJson("/restaurant/orders/{$cashOrderId}/settle", [
            'payment_method' => 'cash',
            'paid_amount_ugx' => 50000,
            'release_table' => true,
        ])->assertOk();

        $settleCash->assertJsonPath('order.status', 'paid');
        $this->assertEquals(50000.0, (float) $settleCash->json('order.paid_amount_ugx'));
        $this->assertEquals(32000.0, (float) $settleCash->json('order.change_amount_ugx'));

        $cashSale = \App\Models\Sale::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertEquals(50000.0, (float) $cashSale->amount_paid);
        $this->assertEquals(32000.0, (float) $cashSale->change_amount);

        // 2. Mobile money order with Transaction ID
        $fireMomo = $this->postJson('/restaurant/orders/fire', [
            'table_id' => $tableB->id,
            'served_by_name' => 'Brenda',
            'direct_only' => true,
            'items' => [
                ['menu_item_id' => $burger->id, 'quantity' => 2, 'seat_number' => 1, 'modifiers' => []],
            ],
        ])->assertOk();
        $momoOrderId = $fireMomo->json('order.id');

        $settleMomo = $this->postJson("/restaurant/orders/{$momoOrderId}/settle", [
            'payment_method' => 'mobile_money',
            'paid_amount_ugx' => 36000,
            'payment_reference' => 'MP261209.1125.B99812',
            'release_table' => true,
        ])->assertOk();

        $this->assertSame('MP261209.1125.B99812', $settleMomo->json('order.payment_reference'));
        $momoSale = \App\Models\Sale::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame('mobile_money', $momoSale->payment_method);
        $this->assertSame('MP261209.1125.B99812', $momoSale->payment_reference);
    }
}

