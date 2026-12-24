<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\RestaurantOrder;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileMoneyAndOrderTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_money_requires_provider_customer_name_and_transaction_number(): void
    {
        $tenant = Tenant::create([
            'name' => 'Luxe Bistro',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
            'selected_modules' => ['core_pos', 'restaurant'],
        ]);

        $tenant->tenantModules()->createMany([
            ['module_key' => 'core_pos', 'is_enabled' => true, 'price_ugx' => 0],
            ['module_key' => 'restaurant', 'is_enabled' => true, 'price_ugx' => 0],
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

        $order = RestaurantOrder::create([
            'tenant_id' => $tenant->id,
            'server_id' => $cashier->id,
            'status' => 'open',
            'subtotal_ugx' => 20000,
            'tax_ugx' => 0,
            'total_amount_ugx' => 20000,
        ]);

        $this->actingAs($cashier)
            ->postJson("/restaurant/orders/{$order->id}/settle", [
                'payment_method' => 'mobile_money',
                'paid_amount_ugx' => 20000,
                'order_type' => 'takeaway',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mobile_money_provider', 'customer_name', 'payment_reference']);

        $this->actingAs($cashier)
            ->postJson("/restaurant/orders/{$order->id}/settle", [
                'payment_method' => 'mobile_money',
                'mobile_money_provider' => 'Airtel',
                'customer_name' => 'Sarah Namuli',
                'payment_reference' => 'AM261224.1920.Z888',
                'order_type' => 'takeaway',
                'paid_amount_ugx' => 20000,
            ])
            ->assertOk();

        $order->refresh();
        $this->assertSame('Airtel', $order->mobile_money_provider);
        $this->assertSame('Sarah Namuli', $order->customer_name);
        $this->assertSame('AM261224.1920.Z888', $order->payment_reference);
        $this->assertSame('takeaway', $order->order_type);

        $sale = Sale::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('Airtel', $sale->mobile_money_provider);
        $this->assertSame('Sarah Namuli', $sale->customer_name);
        $this->assertSame('AM261224.1920.Z888', $sale->payment_reference);
        $this->assertSame('takeaway', $sale->order_type);
    }

    public function test_dashboard_measures_dine_in_vs_takeaway_and_pos_shows_airtel_till_and_credit(): void
    {
        $tenant = Tenant::create([
            'name' => 'Luxe Cafe',
            'business_type' => 'retail',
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

        Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'order_type' => 'dine_in',
            'subtotal' => 50000,
            'discount' => 0,
            'tax' => 0,
            'total' => 50000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 50000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'order_type' => 'takeaway',
            'subtotal' => 30000,
            'discount' => 0,
            'tax' => 0,
            'total' => 30000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 30000,
            'change_amount' => 0,
            'payment_method' => 'mobile',
            'mobile_money_provider' => 'MTN',
            'payment_reference' => 'MTN-12345',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($admin)
            ->get(route('sales'))
            ->assertOk()
            ->assertSee('Dine-In vs Takeaway Orders')
            ->assertSee('Dine In: 1 (50%)')
            ->assertSee('Takeaway: 1 (50%)');

        $this->actingAs($admin)
            ->get(route('pos'))
            ->assertOk()
            ->assertSee('4432754')
            ->assertSee('*185*9#')
            ->assertSee('POS System by Luxenetworks')
            ->assertSee('Takeaway')
            ->assertSee('Dine In');

        $this->actingAs($admin)
            ->get(route('receipt.simulator'))
            ->assertOk()
            ->assertSee('4432754')
            ->assertSee('*185*9#')
            ->assertSee('POS System by Luxenetworks')
            ->assertSee('sim-order-type', false)
            ->assertSee('sim-mm-provider', false)
            ->assertSee('sim-tx-id', false);
    }
}
