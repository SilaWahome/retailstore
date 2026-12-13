<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\EmployeePayrollProfile;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileOwnerAndTicketsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_api_returns_staff_tickets_and_attendance_logs_and_owner_dashboard_for_admin(): void
    {
        $tenant = Tenant::create([
            'name' => 'Victoria Hotel',
            'business_type' => 'hotel',
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'USh',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Wing',
            'code' => 'MW1',
            'is_active' => true,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Hotel Owner',
            'password' => 'secret123',
        ]);

        $waitress = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => 'Fortunate',
            'password' => 'secret123',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'name' => 'Operations Manager',
            'password' => 'secret123',
        ]);

        EmployeePayrollProfile::create([
            'tenant_id' => $tenant->id,
            'user_id' => $waitress->id,
            'branch_id' => $branch->id,
            'pay_type' => 'hybrid',
            'base_salary' => 300000,
            'commission_rate_percent' => 5,
            'payment_method' => 'cash',
            'is_active' => true,
        ]);

        // Manager rings up a ticket attributed to Fortunate today
        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $owner->id,
            'served_by_user_id' => $waitress->id,
            'served_by_name' => 'Fortunate',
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

        Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $owner->id,
            'category' => 'utilities',
            'description' => 'Water Bill',
            'amount' => 10000,
            'expense_date' => now()->toDateString(),
        ]);

        Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $waitress->id,
            'date' => now()->toDateString(),
            'check_in' => '07:00:00',
            'status' => 'present',
        ]);

        AttendanceScanLog::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $waitress->id,
            'action' => 'premise_verified',
            'latitude' => 0.3476,
            'longitude' => 32.5825,
            'distance_meters' => 12,
            'within_geofence' => true,
        ]);

        // 1. Waitress login sees tickets_summary + attendance_logs, NOT owner_summary
        $waitressLogin = $this->postJson('/api/mobile/login', [
            'email' => $waitress->email,
            'password' => 'secret123',
        ])->assertOk();

        $waitressLogin->assertJsonPath('tickets_summary.today_count', 1);
        $waitressLogin->assertJsonPath('tickets_summary.month_count', 1);
        $waitressLogin->assertJsonPath('tickets_summary.month_revenue', 40000);
        $waitressLogin->assertJsonPath('tickets_summary.month_commission', 2000);
        $waitressLogin->assertJsonCount(1, 'attendance_logs');
        $this->assertNull($waitressLogin->json('owner_summary'));

        // 2. Manager is NOT the owner and must NOT see owner_summary
        $managerLogin = $this->postJson('/api/mobile/login', [
            'email' => $manager->email,
            'password' => 'secret123',
        ])->assertOk();
        $this->assertNull($managerLogin->json('owner_summary'));

        // 3. Hotel Owner (admin) login sees full owner_summary (sales, expenses, staff logs, balance sheet)
        $ownerLogin = $this->postJson('/api/mobile/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->assertOk();

        $ownerLogin->assertJsonPath('owner_summary.daily_sales_total', 40000);
        $ownerLogin->assertJsonPath('owner_summary.daily_sales_count', 1);
        $ownerLogin->assertJsonPath('owner_summary.daily_expenses_total', 10000);
        $ownerLogin->assertJsonPath('owner_summary.balance_sheet.cash_on_hand', 30000);
        $ownerLogin->assertJsonCount(1, 'owner_summary.today_staff_attendance');
        $ownerLogin->assertJsonCount(1, 'owner_summary.recent_login_scans');
        $ownerLogin->assertJsonPath('owner_summary.staff_tickets_month.0.staff_name', 'Fortunate');
    }
}
