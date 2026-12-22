<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSalesThisMonthCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_sales_this_month_card_with_current_month_totals(): void
    {
        $tenant = Tenant::create([
            'name' => 'Monthly Card Store',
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

        $todaySale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'subtotal' => 25000,
            'discount' => 0,
            'tax' => 0,
            'total' => 25000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 25000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $earlierThisMonthSale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'subtotal' => 40000,
            'discount' => 0,
            'tax' => 0,
            'total' => 40000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 40000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $earlierThisMonthSale->timestamps = false;
        $earlierThisMonthSale->forceFill(['created_at' => now()->startOfMonth()->addHours(2)])->save();

        $lastMonthSale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'subtotal' => 100000,
            'discount' => 0,
            'tax' => 0,
            'total' => 100000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 100000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $lastMonthSale->timestamps = false;
        $lastMonthSale->forceFill(['created_at' => now()->subMonth()->startOfMonth()->addDay()])->save();

        $this->actingAs($admin)
            ->get(route('sales'))
            ->assertOk()
            ->assertSee('Sales This Month (' . now()->format('M Y') . ')')
            ->assertSee('UGX 65,000.00')
            ->assertSee('2 transaction(s) this month')
            ->assertSee('UGX 165,000.00')
            ->assertSee('id="trend-range-select"', false);

        $this->actingAs($admin)
            ->getJson(route('sales', ['trend_range' => '3m']))
            ->assertOk()
            ->assertJsonPath('trendRange', '3m')
            ->assertJsonPath('trendLabel', 'Last 3 Months')
            ->assertJsonCount(3, 'salesTrend');

        $this->actingAs($admin)
            ->getJson(route('sales', ['trend_range' => '7d']))
            ->assertOk()
            ->assertJsonPath('trendRange', '7d')
            ->assertJsonPath('trendLabel', 'Last 7 Days')
            ->assertJsonCount(7, 'salesTrend');
    }
}
