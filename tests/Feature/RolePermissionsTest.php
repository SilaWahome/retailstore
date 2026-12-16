<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\EmployeePayrollProfile;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function seedStoreWithRoles(): array
    {
        $tenant = Tenant::create([
            'name' => 'RBAC Retail Store',
            'business_type' => 'retail',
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
            'name' => 'Main',
            'code' => 'MN',
            'is_active' => true,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Store Owner',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'name' => 'Ops Manager',
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Front Cashier',
        ]);

        return compact('tenant', 'branch', 'owner', 'manager', 'cashier');
    }

    public function test_default_manager_is_restricted_from_owner_financials_payroll_and_deletions(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'owner' => $owner, 'manager' => $manager, 'cashier' => $cashier] = $this->seedStoreWithRoles();

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $cashier->id,
            'branch_id' => $branch->id,
            'pay_type' => 'salaried',
            'base_salary' => 380000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => true,
        ]);

        $expense = Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $owner->id,
            'category' => 'utilities',
            'description' => 'Power Bill',
            'amount' => 25000,
            'expense_date' => now()->toDateString(),
        ]);

        // Manager cannot view Payroll, Balance Sheet, TPLA export, or delete expenses by default
        $this->actingAs($manager)->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('reports.export-balance-sheet'))->assertForbidden();
        $this->actingAs($manager)->get(route('reports.export', ['report_type' => 'tpla']))->assertForbidden();
        $this->actingAs($manager)->delete(route('expenses.destroy', $expense))->assertForbidden();

        // Manager CAN view operational reports & staff profile (without salary figure)
        $this->actingAs($manager)->get(route('reports.index'))->assertOk()
            ->assertDontSee('menu-balance_sheet_report');

        $this->actingAs($manager)->get(route('users.show', $cashier))
            ->assertOk()
            ->assertSee('Front Cashier')
            ->assertDontSee('380,000.00');

        // Owner CAN access Balance Sheet, Payroll, and staff salary details
        $this->actingAs($owner)->get(route('payroll.index'))->assertOk();
        $this->actingAs($owner)->get(route('reports.export-balance-sheet'))->assertOk();
        $this->actingAs($owner)->get(route('users.show', $cashier))
            ->assertOk()
            ->assertSee('380,000.00');

        // Owner can grant Manager payroll & financial statement access via Settings
        $this->actingAs($owner)->post(route('settings.role-permissions.update'), [
            'manager_view_operational_reports' => 1,
            'manager_manage_inventory' => 1,
            'manager_manage_users' => 1,
            'manager_view_financial_statements' => 1,
            'manager_view_payroll' => 1,
        ])->assertRedirect(route('settings.index'));

        $this->actingAs($manager->fresh())->get(route('payroll.index'))->assertOk();
        $this->actingAs($manager->fresh())->get(route('reports.export-balance-sheet'))->assertOk();
    }

    public function test_cashier_cannot_edit_paid_receipts_or_apply_unauthorized_discounts(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'owner' => $owner, 'cashier' => $cashier] = $this->seedStoreWithRoles();

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Water Bottle',
            'sku' => 'WB-01',
            'category' => 'Drinks',
            'cost' => 500,
            'price' => 10000,
            'quantity' => 50,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'currency_code' => 'UGX',
            'subtotal' => 10000,
            'tax' => 0,
            'total' => 10000,
            'amount_paid' => 10000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // Cashier cannot open edit_sale or submit editing_sale_id
        $this->actingAs($cashier)->get('/pos?edit_sale=' . $sale->id)->assertForbidden();
        $this->actingAs($cashier)->postJson(route('pos.checkout'), [
            'editing_sale_id' => $sale->id,
            'tax_rate' => 0,
            'payment_method' => 'cash',
            'currency_code' => 'UGX',
            'amount_paid' => 10000,
            'cart' => json_encode([['product_id' => $product->id, 'qty' => 1, 'price' => 10000]]),
        ])->assertForbidden();

        // Cashier cannot apply discount when apply_discounts=false
        $resNoDisc = $this->actingAs($cashier)->postJson(route('pos.checkout'), [
            'tax_rate' => 0,
            'discount' => 1000,
            'payment_method' => 'cash',
            'currency_code' => 'UGX',
            'amount_paid' => 9000,
            'cart' => json_encode([['product_id' => $product->id, 'qty' => 1, 'price' => 10000]]),
        ]);
        $this->assertTrue(in_array($resNoDisc->status(), [400, 422, 500], true));

        // Owner enables cashier discounts up to 10%
        $this->actingAs($owner)->post(route('settings.role-permissions.update'), [
            'cashier_apply_discounts' => 1,
            'cashier_max_discount_pct' => 10,
        ])->assertRedirect(route('settings.index'));

        // 10% (1000 on 10000) succeeds
        $this->actingAs($cashier->fresh())->postJson(route('pos.checkout'), [
            'tax_rate' => 0,
            'discount' => 1000,
            'payment_method' => 'cash',
            'currency_code' => 'UGX',
            'amount_paid' => 9000,
            'cart' => json_encode([['product_id' => $product->id, 'qty' => 1, 'price' => 10000]]),
        ])->assertOk();

        // 20% (2000 on 10000) is blocked
        $resTooHigh = $this->actingAs($cashier->fresh())->postJson(route('pos.checkout'), [
            'tax_rate' => 0,
            'discount' => 2000,
            'payment_method' => 'cash',
            'currency_code' => 'UGX',
            'amount_paid' => 8000,
            'cart' => json_encode([['product_id' => $product->id, 'qty' => 1, 'price' => 10000]]),
        ]);
        $this->assertTrue(in_array($resTooHigh->status(), [400, 422, 500], true));
    }
}
