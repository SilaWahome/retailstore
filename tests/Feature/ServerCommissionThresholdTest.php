<?php

namespace Tests\Feature;

use App\Models\EmployeePayrollProfile;
use App\Models\PayrollRunItem;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PayrollCalculatorService;
use App\Support\ServerAttribution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerCommissionThresholdTest extends TestCase
{
    use RefreshDatabase;

    public function test_servers_only_earn_commission_after_reaching_editable_threshold(): void
    {
        $tenant = Tenant::create([
            'name' => 'Threshold Grill',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
        ]);

        $this->assertSame(300000.0, $tenant->effectiveMinCommissionSales());

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $server = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'name' => 'Grace Server',
        ]);

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $server->id,
            'pay_type' => 'commission',
            'commission_rate_percent' => 5.0,
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'served_by_user_id' => $server->id,
            'served_by_name' => $server->name,
            'subtotal' => 250000,
            'discount' => 0,
            'tax' => 0,
            'total' => 250000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 250000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // Below default 300,000 threshold -> 0 commission
        $summary = ServerAttribution::staffPerformanceSummary($tenant->id);
        $graceRow = $summary->firstWhere('staff_name', 'Grace Server');
        $this->assertNotNull($graceRow);
        $this->assertFalse($graceRow->qualifies_for_commission);
        $this->assertSame(0.0, $graceRow->commission_earned);

        // PayrollCalculatorService also enforces 300,000 threshold
        $calc = app(PayrollCalculatorService::class);
        $item = new PayrollRunItem([
            'pay_type' => 'commission',
            'sales_volume' => 250000,
            'profile_snapshot' => ['pay_type' => 'commission', 'commission_rate_percent' => 5.0],
        ]);
        $calc->recalculateItem($item, ['min_commission_sales' => 300000], null, []);
        $this->assertSame(0.0, (float) $item->commission_pay);

        // Admin edits threshold down to 200,000 in Settings -> now qualifies!
        $this->actingAs($admin)
            ->post(route('settings.update'), [
                'name' => $tenant->name,
                'min_commission_sales' => 200000,
            ])
            ->assertRedirect(route('settings.index'));

        $tenant->refresh();
        $this->assertSame(200000.0, $tenant->effectiveMinCommissionSales());

        $summaryAfter = ServerAttribution::staffPerformanceSummary($tenant->id);
        $graceAfter = $summaryAfter->firstWhere('staff_name', 'Grace Server');
        $this->assertTrue($graceAfter->qualifies_for_commission);
        $this->assertSame(12500.0, $graceAfter->commission_earned);

        $itemAfter = new PayrollRunItem([
            'pay_type' => 'commission',
            'sales_volume' => 250000,
            'profile_snapshot' => ['pay_type' => 'commission', 'commission_rate_percent' => 5.0],
        ]);
        $calc->recalculateItem($itemAfter, ['min_commission_sales' => 200000], null, []);
        $this->assertSame(12500.0, (float) $itemAfter->commission_pay);
    }
}
