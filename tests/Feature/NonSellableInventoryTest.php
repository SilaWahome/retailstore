<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\NonSellableInventoryLog;
use App\Models\NonSellableItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NonSellableInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_sellable_inventory_crud_stock_movements_rbac_tenant_isolation_and_pos_exclusion(): void
    {
        $tenantA = Tenant::create([
            'name' => 'Bistro Alpha',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);
        Currency::create([
            'tenant_id' => $tenantA->id,
            'code' => 'KES',
            'symbol' => 'KSh',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);
        $branchA = Branch::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Main Kitchen',
            'code' => 'MK',
            'is_active' => true,
        ]);

        $managerA = User::factory()->create(['tenant_id' => $tenantA->id, 'role' => 'manager']);
        $cashierA = User::factory()->create(['tenant_id' => $tenantA->id, 'role' => 'cashier']);

        $tenantB = Tenant::create([
            'name' => 'Shop Beta',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);
        $managerB = User::factory()->create(['tenant_id' => $tenantB->id, 'role' => 'admin']);

        // Sellable POS product to confirm strict isolation
        Product::create([
            'tenant_id' => $tenantA->id,
            'branch_id' => $branchA->id,
            'name' => 'Grilled Chicken',
            'sku' => 'FOOD-001',
            'category' => 'Food',
            'cost' => 400,
            'price' => 950,
            'quantity' => 25,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ]);

        // Cashier cannot manage non-sellable inventory
        $this->actingAs($cashierA)
            ->get(route('non_sellable.index'))
            ->assertStatus(403);

        // Manager creates a non-sellable item (Plates)
        $this->actingAs($managerA)
            ->post(route('non_sellable.store'), [
                'name' => 'Ceramic Dinner Plates',
                'category' => 'Plates & Crockery',
                'branch_id' => $branchA->id,
                'item_code' => 'PLT-100',
                'unit' => 'pcs',
                'quantity' => 50,
                'minimum_stock' => 15,
                'unit_cost' => 350,
                'condition_status' => 'good',
                'location_note' => 'Kitchen Shelf A',
                'notes' => 'White 10-inch plates',
            ])
            ->assertRedirect();

        $plate = NonSellableItem::withoutGlobalScopes()->where('name', 'Ceramic Dinner Plates')->first();
        $this->assertNotNull($plate);
        $this->assertSame(50, $plate->quantity);

        // Manager sees the newly created plate in non-sellable inventory (also consumes session flash)
        $this->actingAs($managerA)
            ->get(route('non_sellable.index'))
            ->assertOk()
            ->assertSee('Ceramic Dinner Plates')
            ->assertSee('PLT-100');

        // Non-sellable items must NEVER appear in sellable products table / POS query
        $this->assertNull(Product::withoutGlobalScopes()->where('name', 'Ceramic Dinner Plates')->first());

        $this->actingAs($cashierA)
            ->get(route('pos'))
            ->assertOk()
            ->assertDontSee('Ceramic Dinner Plates')
            ->assertSee('Grilled Chicken');

        // Initial opening log was created
        $this->assertSame(
            1,
            NonSellableInventoryLog::withoutGlobalScopes()
                ->where('non_sellable_item_id', $plate->id)
                ->where('action', 'initial')
                ->where('quantity_change', 50)
                ->count()
        );

        // Restock +20
        $this->actingAs($managerA)
            ->post(route('non_sellable.adjust', $plate), [
                'action' => 'restock',
                'quantity' => 20,
                'notes' => 'Bought 20 extra plates',
            ])
            ->assertRedirect();

        $plate->refresh();
        $this->assertSame(70, $plate->quantity);

        // Breakage -3
        $this->actingAs($managerA)
            ->post(route('non_sellable.adjust', $plate), [
                'action' => 'breakage',
                'quantity' => 3,
                'notes' => '3 chipped during dinner rush',
            ])
            ->assertRedirect();

        $plate->refresh();
        $this->assertSame(67, $plate->quantity);

        // Over-deduction below 0 is rejected cleanly
        $this->actingAs($managerA)
            ->post(route('non_sellable.adjust', $plate), [
                'action' => 'loss',
                'quantity' => 999,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $plate->refresh();
        $this->assertSame(67, $plate->quantity);

        // Tenant B cannot modify Tenant A's item
        $this->actingAs($managerB)
            ->post(route('non_sellable.adjust', $plate), [
                'action' => 'breakage',
                'quantity' => 1,
            ])
            ->assertStatus(403);

        // Manager A can view index and see plates
        $this->actingAs($managerA)
            ->get(route('non_sellable.index'))
            ->assertOk()
            ->assertSee('Ceramic Dinner Plates')
            ->assertSee('PLT-100');
    }
}
