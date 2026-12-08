<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_retail_admin_and_manager_can_repeatedly_edit_processed_receipts_without_duplication_and_cashier_is_blocked(): void
    {
        $tenant = Tenant::create([
            'name' => 'Retail Edit Mart',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'KES',
            'symbol' => 'KSh',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Counter',
            'code' => 'MAIN',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'admin']);
        $manager = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'manager']);
        $cashier = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'cashier']);

        $sugar = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Sugar 1kg',
            'sku' => 'SUG-1',
            'category' => 'Groceries',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'cost' => 120,
            'price' => 200,
            'quantity' => 10,
            'low_stock_threshold' => 2,
            'is_active' => true,
        ]);

        // 1. Initial checkout: 4 units -> stock drops to 6
        $checkoutRes = $this->actingAs($admin)
            ->postJson(route('pos.checkout'), [
                'customer_name' => 'Alice Buyer',
                'discount' => 0,
                'tax_rate' => 0,
                'payment_method' => 'cash',
                'currency_code' => 'KES',
                'amount_paid' => 1000,
                'cart' => json_encode([['product_id' => $sugar->id, 'qty' => 4, 'price' => 200]]),
            ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $saleId = $checkoutRes->json('sale.id');
        $this->assertNotNull($saleId);
        $this->assertSame(6.0, (float) $sugar->fresh()->quantity);

        // 2. Cashier is forbidden from editing processed receipts
        $this->actingAs($cashier)
            ->get(route('pos', ['edit_sale' => $saleId]))
            ->assertStatus(403);

        $this->actingAs($cashier)
            ->postJson(route('pos.checkout'), [
                'editing_sale_id' => $saleId,
                'payment_method' => 'cash',
                'currency_code' => 'KES',
                'amount_paid' => 1000,
                'cart' => json_encode([['product_id' => $sugar->id, 'qty' => 2, 'price' => 200]]),
            ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(403);

        // 3. Manager opens /pos?edit_sale={id} and updates qty 4 -> 7 (only 3 extra deducted, using restored 10 total stock)
        $this->actingAs($manager)
            ->get(route('pos', ['edit_sale' => $saleId]))
            ->assertOk()
            ->assertSee('Editing Sale #' . $saleId)
            ->assertSee('setPosEditMode');

        $this->actingAs($manager)
            ->postJson(route('pos.checkout'), [
                'editing_sale_id' => $saleId,
                'customer_name' => 'Alice Updated',
                'discount' => 0,
                'tax_rate' => 0,
                'payment_method' => 'card',
                'currency_code' => 'KES',
                'amount_paid' => 1400,
                'cart' => json_encode([['product_id' => $sugar->id, 'qty' => 7, 'price' => 200]]),
            ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sale.id', $saleId)
            ->assertJsonPath('updated_products.' . $sugar->id, 3);

        $this->assertSame(1, Sale::count());
        $this->assertSame(3.0, (float) $sugar->fresh()->quantity);
        $this->assertSame('Alice Updated', Sale::find($saleId)->customer_name);

        // 4. Edit the SAME receipt a second time (7 -> 2 units -> stock returns to 8)
        $this->actingAs($admin)
            ->postJson(route('pos.checkout'), [
                'editing_sale_id' => $saleId,
                'customer_name' => 'Alice Final',
                'discount' => 0,
                'tax_rate' => 0,
                'payment_method' => 'cash',
                'currency_code' => 'KES',
                'amount_paid' => 500,
                'cart' => json_encode([['product_id' => $sugar->id, 'qty' => 2, 'price' => 200]]),
            ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sale.id', $saleId)
            ->assertJsonPath('updated_products.' . $sugar->id, 8);

        $this->assertSame(1, Sale::count());
        $this->assertSame(8.0, (float) $sugar->fresh()->quantity);
        $this->assertSame(400.0, (float) Sale::find($saleId)->total);
    }

    public function test_restaurant_admin_can_open_pos_edit_mode_and_update_zero_stock_menu_receipt(): void
    {
        $tenant = Tenant::create([
            'name' => 'Luxe Bistro',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Kitchen',
            'code' => 'MK',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'admin']);

        // Synchronized hospitality menu item with 0 tracked product stock (made to order)
        $pizza = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Margherita Pizza',
            'sku' => 'MENU-PIZZA',
            'category' => 'Food',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'cost' => 0,
            'price' => 25000,
            'quantity' => 0,
            'low_stock_threshold' => 0,
            'is_active' => true,
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'customer_name' => 'Table T1',
            'subtotal' => 28000,
            'discount' => 0,
            'tax' => 0,
            'total' => 28000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 30000,
            'change_amount' => 2000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $sale->items()->create([
            'product_id' => $pizza->id,
            'quantity' => 1,
            'unit_label' => 'pcs',
            'portion_label' => '1x Extra Cheese',
            'price' => 28000,
            'total' => 28000,
        ]);

        // Visiting /pos without edit_sale redirects restaurant users to /restaurant/tables
        $this->actingAs($admin)
            ->get(route('pos'))
            ->assertRedirect(route('restaurant.tables'));

        // Visiting /pos?edit_sale={id} renders POS edit screen instead of redirecting away
        $this->actingAs($admin)
            ->get(route('pos', ['edit_sale' => $sale->id]))
            ->assertOk()
            ->assertSee('Editing Sale #' . $sale->id);

        // Editing the receipt increases qty 1 -> 2 and preserves custom add-on price 28000 even with 0 stock
        $this->actingAs($admin)
            ->postJson(route('pos.checkout'), [
                'editing_sale_id' => $sale->id,
                'customer_name' => 'Table T1 Amended',
                'discount' => 0,
                'tax_rate' => 0,
                'payment_method' => 'cash',
                'currency_code' => 'UGX',
                'amount_paid' => 60000,
                'cart' => json_encode([['product_id' => $pizza->id, 'qty' => 2, 'price' => 28000]]),
            ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sale.id', $sale->id);

        $sale->refresh();
        $this->assertSame(56000.0, (float) $sale->total);
        $this->assertSame('Table T1 Amended', $sale->customer_name);
        $this->assertSame(0.0, (float) $pizza->fresh()->quantity);
    }
}
