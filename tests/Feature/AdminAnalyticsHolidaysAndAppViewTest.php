<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Currency;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Expense;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuRecipe;
use App\Models\PublicHoliday;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAnalyticsHolidaysAndAppViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_peak_sales_day_and_yield_correlation_for_admin(): void
    {
        $tenant = Tenant::create([
            'name' => 'Safari Grill',
            'business_type' => 'restaurant',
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
            'subtotal' => 90000,
            'discount' => 0,
            'tax' => 0,
            'total' => 90000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 90000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $supplier = Supplier::create([
            'tenant_id' => $tenant->id,
            'name' => 'Kampala Meats',
            'lead_time_hrs' => 12,
        ]);

        $goatMeat = Ingredient::create([
            'tenant_id' => $tenant->id,
            'name' => 'Goat Meat',
            'unit' => 'kg',
            'stock_qty' => 20,
            'cost_per_unit' => 18000,
            'supplier_id' => $supplier->id,
        ]);

        $delivery = Delivery::create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $supplier->id,
            'received_at' => now(),
            'received_by' => $admin->name,
        ]);

        DeliveryLine::create([
            'tenant_id' => $tenant->id,
            'delivery_id' => $delivery->id,
            'ingredient_id' => $goatMeat->id,
            'qty' => 10,
            'accepted' => true,
        ]);

        $goatDish = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Muchomo Goat Platter',
            'price_ugx' => 30000,
            'station' => 'kitchen',
            'is_available' => true,
        ]);

        MenuRecipe::create([
            'tenant_id' => $tenant->id,
            'menu_item_id' => $goatDish->id,
            'ingredient_id' => $goatMeat->id,
            'quantity_required' => 0.5,
            'yield_portions' => 1,
        ]);

        $order = RestaurantOrder::create([
            'tenant_id' => $tenant->id,
            'server_id' => $admin->id,
            'status' => 'paid',
            'subtotal_ugx' => 450000,
            'tax_ugx' => 0,
            'total_amount_ugx' => 450000,
        ]);

        RestaurantOrderItem::create([
            'order_id' => $order->id,
            'menu_item_id' => $goatDish->id,
            'item_name' => $goatDish->name,
            'unit_price' => 30000,
            'quantity' => 15,
            'line_total' => 450000,
        ]);

        $this->actingAs($admin)
            ->get(route('sales'))
            ->assertOk()
            ->assertSee('Peak Sales Day')
            ->assertSee(now()->format('l'))
            ->assertSee('id="sales-trend-peak-badge"', false)
            ->assertSee('Yield, Expense &amp; Margin Correlation (Last 30 Days)', false)
            ->assertSee('Goat Meat')
            ->assertSee('Muchomo Goat Platter')
            ->assertSee('Healthy Correlation');
    }

    public function test_public_holiday_links_to_overtime_and_individual_staff_pdf_export(): void
    {
        $tenant = Tenant::create([
            'name' => 'Holiday Resort',
            'business_type' => 'hotel',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'name' => 'Jane Cashier',
        ]);

        $holidayDate = '2026-12-25';

        $this->actingAs($admin)
            ->post(route('attendance.biometrics.holidays.store'), [
                'name' => 'Christmas Day',
                'holiday_date' => $holidayDate,
                'overtime_multiplier' => 2.0,
                'notes' => 'Double pay holiday',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('public_holidays', [
            'tenant_id' => $tenant->id,
            'name' => 'Christmas Day',
            'overtime_multiplier' => 2.0,
        ]);

        $att = Attendance::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'date' => $holidayDate,
            'check_in' => '08:00:00',
            'check_out' => '14:00:00',
            'hours_worked' => 6.00,
            'status' => 'present',
        ]);

        $breakdown = Attendance::calculateOvertimeBreakdown($att);
        $this->assertTrue($breakdown['is_public_holiday']);
        $this->assertSame('Christmas Day', $breakdown['holiday_name']);
        $this->assertSame(12.0, $breakdown['overtime_hours']);

        $pdfResponse = $this->actingAs($admin)
            ->get(route('attendance.biometrics.export_attendance_pdf', ['user_id' => $staff->id]))
            ->assertOk();

        $this->assertStringStartsWith('%PDF-1.4', $pdfResponse->getContent());
    }

    public function test_admin_can_configure_mobile_app_views_and_api_returns_app_config(): void
    {
        $tenant = Tenant::create([
            'name' => 'Config Hotel',
            'business_type' => 'hotel',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'email' => 'owner@confighotel.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($admin)
            ->post(route('settings.mobile-app.update'), [
                'owner_show_daily_sales' => '1',
                'owner_show_monthly_sales' => '1',
                'owner_show_expenses' => '0',
                'owner_show_balance_sheet' => '0',
                'owner_show_staff_clockins' => '1',
                'owner_show_staff_tickets' => '1',
                'owner_show_login_scans' => '0',
                'staff_show_tickets' => '1',
                'staff_show_attendance_logs' => '0',
            ])
            ->assertRedirect(route('settings.index'));

        $this->postJson(route('api.mobile.login'), [
            'email' => 'owner@confighotel.test',
            'password' => 'secret123',
        ])
            ->assertOk()
            ->assertJsonPath('app_config.owner_show_daily_sales', true)
            ->assertJsonPath('app_config.owner_show_expenses', false)
            ->assertJsonPath('app_config.owner_show_balance_sheet', false)
            ->assertJsonPath('app_config.staff_show_attendance_logs', false);
    }

    public function test_admin_can_edit_ingredient_stock_shelf_life_and_par_level(): void
    {
        $tenant = Tenant::create([
            'name' => 'Kitchen Ops',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
            'selected_modules' => ['core_pos', 'restaurant'],
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $ing = Ingredient::create([
            'tenant_id' => $tenant->id,
            'name' => 'chicken',
            'unit' => 'kg',
            'stock_qty' => -0.14,
            'cost_per_unit' => 15000,
        ]);

        $this->actingAs($admin)
            ->get(route('restaurant.perishable.index'))
            ->assertOk()
            ->assertSee('id="edit-ingredient-modal"', false);

        $this->actingAs($admin)
            ->post(route('restaurant.perishable.ingredients.update', $ing), [
                'name' => 'Chicken Breast',
                'unit' => 'kg',
                'stock_qty' => 4.5,
                'cost_per_unit' => 16000,
                'shelf_life_hrs' => 48,
                'par_outlet' => 'kitchen',
                'par_qty' => 5,
                'par_safety_pct' => 20,
            ])
            ->assertRedirect();

        $ing->refresh();
        $this->assertSame('Chicken Breast', $ing->name);
        $this->assertEquals(4.5, (float) $ing->stock_qty);
        $this->assertSame(48, (int) $ing->shelf_life_hrs);
        $this->assertDatabaseHas('par_levels', [
            'tenant_id' => $tenant->id,
            'ingredient_id' => $ing->id,
            'outlet' => 'kitchen',
            'qty' => 5,
            'safety_pct' => 20,
        ]);

        $dish = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Goat Combo',
            'price_ugx' => 35000,
            'station' => 'kitchen',
            'is_available' => true,
        ]);

        $recipe = MenuRecipe::create([
            'tenant_id' => $tenant->id,
            'menu_item_id' => $dish->id,
            'ingredient_id' => $ing->id,
            'quantity_required' => 300,
            'yield_portions' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('restaurant.perishable.recipes.update', $recipe), [
                'menu_item_id' => $dish->id,
                'ingredient_id' => $ing->id,
                'quantity_required' => 2.5,
                'yield_portions' => 5,
            ])
            ->assertRedirect();

        $recipe->refresh();
        $this->assertEquals(2.5, (float) $recipe->quantity_required);
        $this->assertSame(5, (int) $recipe->yield_portions);

        $this->actingAs($admin)
            ->post(route('restaurant.perishable.recipes.delete', $recipe))
            ->assertRedirect();
        $this->assertDatabaseMissing('menu_recipes', ['id' => $recipe->id]);

        $this->actingAs($admin)
            ->post(route('restaurant.perishable.ingredients.delete', $ing))
            ->assertRedirect();
        $this->assertDatabaseMissing('ingredients', ['id' => $ing->id]);
    }
}
