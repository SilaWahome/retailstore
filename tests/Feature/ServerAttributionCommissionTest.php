<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\EmployeePayrollProfile;
use App\Models\FolioCharge;
use App\Models\KitchenTicket;
use App\Models\MenuItem;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Sale;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerAttributionCommissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_order_served_by_fortunate_credits_her_ticket_and_payroll_commission_not_manager(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Savannah Bistro & Hotel',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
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
            'name' => 'Main Lounge',
            'code' => 'ML',
            'is_active' => true,
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'name' => 'Sam Manager',
        ]);

        $fortunate = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Fortunate',
        ]);

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $manager->id,
            'branch_id' => $branch->id,
            'pay_type' => 'hybrid',
            'base_salary' => 1000000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 10,
            'payment_method' => 'cash',
            'is_active' => true,
        ]);

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $fortunate->id,
            'branch_id' => $branch->id,
            'pay_type' => 'hybrid',
            'base_salary' => 300000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 5,
            'payment_method' => 'cash',
            'is_active' => true,
        ]);

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Patio']);
        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $area->id,
            'table_number' => 'P-01',
            'seating_capacity' => 4,
        ]);
        $dish = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Steak Platter',
            'price_ugx' => 50000,
            'station' => 'kitchen',
        ]);

        // Manager rings up and fires the order, assigning "Served by: Fortunate"
        $fireRes = $this->actingAs($manager)->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Fortunate',
            'items' => [
                ['menu_item_id' => $dish->id, 'quantity' => 2],
            ],
        ])->assertOk();

        $orderId = $fireRes->json('order.id');
        $order = RestaurantOrder::findOrFail($orderId);
        $this->assertSame($fortunate->id, (int) $order->server_id);
        $this->assertSame('Fortunate', $order->served_by_name);

        $ticket = KitchenTicket::where('order_id', $orderId)->firstOrFail();
        $this->assertSame($fortunate->id, (int) $ticket->server_id);
        $this->assertSame('Fortunate', $ticket->served_by_name);

        // Manager settles the order (total = 100,000)
        $this->actingAs($manager)->postJson("/restaurant/orders/{$orderId}/settle", [
            'payment_method' => 'cash',
            'paid_amount_ugx' => 100000,
            'release_table' => true,
        ])->assertOk();

        $sale = Sale::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame($manager->id, (int) $sale->user_id);
        $this->assertSame($fortunate->id, (int) $sale->served_by_user_id);
        $this->assertSame('Fortunate', $sale->served_by_name);
        $this->assertSame(100000.0, (float) $sale->total);

        // Owner generates monthly payroll draft run
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Owner User',
        ]);
        $this->actingAs($owner)
            ->post(route('payroll.runs.store'), [
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'pay_date' => now()->endOfMonth()->toDateString(),
            ])
            ->assertRedirect();

        $run = PayrollRun::firstOrFail();
        $fortunateItem = PayrollRunItem::where('payroll_run_id', $run->id)
            ->where('user_id', $fortunate->id)
            ->firstOrFail();
        $managerItem = PayrollRunItem::where('payroll_run_id', $run->id)
            ->where('user_id', $manager->id)
            ->firstOrFail();

        $this->assertEquals(100000.0, (float) $fortunateItem->sales_volume);
        $this->assertEquals(5000.0, (float) $fortunateItem->commission_pay);
        $this->assertEquals(0.0, (float) $managerItem->sales_volume);
        $this->assertEquals(0.0, (float) $managerItem->commission_pay);
    }

    public function test_hotel_charge_to_room_creates_sale_and_folio_attribution_for_waitress(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Grand Lakeside Resort',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'name' => 'Hotel Manager',
        ]);

        $roomType = RoomType::create([
            'tenant_id' => $tenant->id,
            'name' => 'Executive Suite',
            'base_price_ugx' => 200000,
            'capacity' => 2,
        ]);
        $room = Room::create([
            'tenant_id' => $tenant->id,
            'room_type_id' => $roomType->id,
            'room_number' => '405',
        ]);

        $this->actingAs($manager)->post('/hotel/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'David Kato',
            'guest_phone' => '0772999888',
            'check_in_date' => '2026-12-09',
            'check_out_date' => '2026-12-11',
            'check_in_now' => true,
        ])->assertRedirect();

        $booking = Booking::where('room_id', $room->id)->firstOrFail();

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Terrace']);
        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $area->id,
            'table_number' => 'T-4',
            'seating_capacity' => 4,
        ]);
        $item = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Tilapia Fillet',
            'price_ugx' => 45000,
            'station' => 'kitchen',
        ]);

        $fireRes = $this->actingAs($manager)->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Fortunate',
            'items' => [
                ['menu_item_id' => $item->id, 'quantity' => 1],
            ],
        ])->assertOk();

        $orderId = $fireRes->json('order.id');

        $this->actingAs($manager)->postJson('/hotel/charge-to-room', [
            'order_id' => $orderId,
            'room_id' => $room->id,
        ])->assertOk();

        $charge = FolioCharge::where('folio_id', $booking->folio->id)
            ->where('source', 'restaurant_pos')
            ->firstOrFail();
        $this->assertStringContainsString('Served by Fortunate', $charge->description);

        $sale = Sale::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('room_folio', $sale->payment_method);
        $this->assertSame('Fortunate', $sale->served_by_name);
        $this->assertSame(45000.0, (float) $sale->total);
    }

    public function test_retail_pos_floor_only_waitress_tracks_tickets_reports_and_commission_separately_from_manager(): void
    {
        $tenant = Tenant::create([
            'name' => 'Single Operator Mart',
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
            'name' => 'Front Desk',
            'code' => 'FD1',
            'is_active' => true,
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Alex Manager',
        ]);

        $soda = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Soda 500ml',
            'sku' => 'SOD-500',
            'category' => 'Drinks',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'cost' => 1500,
            'price' => 5000,
            'quantity' => 50,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ]);

        // Manager rings two tickets: one attributed to floor-only waitress "Fortunate" (15,000), one his own (5,000)
        $this->actingAs($manager)->postJson(route('pos.checkout'), [
            'customer_name' => 'Table Guest',
            'served_by_name' => 'Fortunate',
            'discount' => 0,
            'tax_rate' => 0,
            'payment_method' => 'cash',
            'currency_code' => 'UGX',
            'amount_paid' => 15000,
            'cart' => json_encode([['product_id' => $soda->id, 'qty' => 3, 'price' => 5000]]),
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->actingAs($manager)->postJson(route('pos.checkout'), [
            'customer_name' => 'Walk-in Guest',
            'served_by_name' => '',
            'discount' => 0,
            'tax_rate' => 0,
            'payment_method' => 'cash',
            'currency_code' => 'UGX',
            'amount_paid' => 5000,
            'cart' => json_encode([['product_id' => $soda->id, 'qty' => 1, 'price' => 5000]]),
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        // Check Reports page Staff Performance Summary
        $reportsRes = $this->actingAs($manager)->get(route('reports.index', ['report_type' => 'staff_sales']));
        $reportsRes->assertOk();

        $staffSalesReport = $reportsRes->viewData('staffSalesReport');
        $fortunateRow = $staffSalesReport->firstWhere('staff_name', 'Fortunate');
        $managerRow = $staffSalesReport->firstWhere('staff_name', 'Alex Manager');

        $this->assertNotNull($fortunateRow);
        $this->assertSame(1, $fortunateRow->sales_count);
        $this->assertSame(15000.0, (float) $fortunateRow->total_revenue);
        $this->assertSame(0.0, (float) $fortunateRow->commission_earned);

        $this->assertNotNull($managerRow);
        $this->assertSame(1, $managerRow->sales_count);
        $this->assertSame(5000.0, (float) $managerRow->total_revenue);

        // Filter Sales Report by served_by=Fortunate
        $filteredRes = $this->actingAs($manager)->get(route('reports.index', [
            'report_type' => 'sales_report',
            'served_by' => 'Fortunate',
        ]));
        $filteredRes->assertOk();
        $filteredSales = $filteredRes->viewData('sales');
        $this->assertCount(1, $filteredSales);
        $this->assertSame('Fortunate', $filteredSales->first()->served_by_name);

        // Verify Staff Sales CSV export contains Fortunate and her default 0% commission
        $csvRes = $this->actingAs($manager)->get(route('reports.export', ['report_type' => 'staff_sales']));
        $csvRes->assertOk();
        $csvBody = $csvRes->streamedContent();
        $this->assertStringContainsString('Fortunate', $csvBody);
        $this->assertStringContainsString('15,000.00', $csvBody);
        $this->assertStringContainsString('0.00', $csvBody);
    }
}
