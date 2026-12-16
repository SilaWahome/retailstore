<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\PayrollJournalEntry;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\PayrollRunItem;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_payroll_workflow_snapshots_idempotent_journals_exports_and_rbac(): void
    {
        $tenant = Tenant::create([
            'name' => 'Apex Retail Ltd',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin']);
        $manager = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'manager']);
        $cashier = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'Grace Teller']);
        $hourlyStaff = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'kitchen', 'name' => 'Peter Cook']);

        // 1. Admin configures flat-rate policy rules
        $this->actingAs($admin)
            ->post(route('payroll.policy.update'), [
                'pay_schedule' => 'monthly',
                'currency_code' => 'UGX',
                'tax_calculation_mode' => 'flat',
                'overtime_multiplier' => 1.5,
                'standard_monthly_hours' => 160,
                'late_penalty_amount' => 5000,
                'tax_rate_percent' => 10,
                'tax_exempt_threshold' => 0,
                'social_security_employee_percent' => 5,
                'social_security_employer_percent' => 10,
                'anomaly_spike_percent' => 25,
                'default_payment_method' => 'mobile_money',
            ])
            ->assertRedirect();

        // 2. Setup hybrid/commission cashier (Mobile Money) & hourly worker (Bank Transfer)
        $this->actingAs($admin)
            ->post(route('payroll.profiles.store'), [
                'user_id' => $cashier->id,
                'branch_id' => $branch->id,
                'pay_type' => 'hybrid',
                'base_salary' => 500000,
                'hourly_rate' => 0,
                'commission_rate_percent' => 2,
                'payment_method' => 'mobile_money',
                'mobile_money_provider' => 'MTN',
                'mobile_money_number' => '0772000111',
                'tax_id' => 'TIN-001',
                'annual_leave_days' => 21,
                'leave_balance_days' => 21,
                'default_pretax_deduction' => 0,
                'default_posttax_deduction' => 0,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('payroll.profiles.store'), [
                'user_id' => $hourlyStaff->id,
                'branch_id' => $branch->id,
                'pay_type' => 'hourly',
                'base_salary' => 0,
                'hourly_rate' => 10000,
                'commission_rate_percent' => 0,
                'payment_method' => 'bank_transfer',
                'bank_name' => 'Stanbic Bank',
                'bank_account_number' => '90300112233',
                'tax_id' => 'TIN-002',
                'annual_leave_days' => 21,
                'leave_balance_days' => 21,
                'default_pretax_deduction' => 0,
                'default_posttax_deduction' => 0,
                'is_active' => 1,
            ])
            ->assertRedirect();

        // 3. Seed approved attendance & sales commissions in period
        Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $hourlyStaff->id,
            'date' => now()->startOfMonth()->toDateString(),
            'check_in' => '08:00:00',
            'check_out' => '18:00:00',
            'hours_worked' => 10,
            'status' => 'present',
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'subtotal' => 1000000,
            'discount' => 0,
            'tax' => 0,
            'total' => 1000000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 1000000,
            'change_amount' => 0,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // 4. Admin creates draft pay run (manager is restricted from payroll by default)
        $this->actingAs($admin)
            ->post(route('payroll.runs.store'), [
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'pay_date' => now()->endOfMonth()->toDateString(),
            ])
            ->assertRedirect();

        $run = PayrollRun::first();
        $this->assertNotNull($run);
        $this->assertSame('draft', $run->status);

        $cashierItem = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $cashier->id)->first();
        $cookItem = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $hourlyStaff->id)->first();

        // Cashier: 500,000 base + 20,000 (2% of 1M) = 520,000 gross
        $this->assertEquals(520000.0, $cashierItem->gross_pay);
        // SS 5% = 26,000 -> taxable 494,000 -> PAYE 10% = 49,400 -> net = 444,600
        $this->assertEquals(26000.0, $cashierItem->social_security_employee);
        $this->assertEquals(49400.0, $cashierItem->income_tax);
        $this->assertEquals(444600.0, $cashierItem->net_pay);

        // Cook: 10 hrs * 10,000 = 100,000 gross
        $this->assertEquals(100000.0, $cookItem->gross_pay);

        // Manager cannot approve & lock (403)
        $this->actingAs($manager)
            ->post(route('payroll.runs.approve', $run))
            ->assertStatus(403);

        // Admin approves & locks
        $this->actingAs($admin)
            ->post(route('payroll.runs.approve', $run))
            ->assertRedirect();
        $this->assertSame('approved', $run->fresh()->status);

        // Editing locked run item returns 422
        $this->actingAs($admin)
            ->post(route('payroll.runs.items.update', [$run, $cashierItem]), [
                'hours_worked' => 160,
                'overtime_hours' => 5,
                'unpaid_leave_days' => 0,
                'bonuses' => 50000,
                'reimbursements' => 0,
                'retro_adjustment' => 0,
                'pretax_deductions' => 0,
                'posttax_deductions' => 0,
                'payment_method' => 'mobile_money',
            ])
            ->assertStatus(422);

        // Updating employee's profile later does NOT rewrite historical snapshot
        $this->actingAs($admin)
            ->post(route('payroll.profiles.store'), [
                'user_id' => $cashier->id,
                'branch_id' => $branch->id,
                'pay_type' => 'hybrid',
                'base_salary' => 999999,
                'hourly_rate' => 0,
                'commission_rate_percent' => 2,
                'payment_method' => 'mobile_money',
                'mobile_money_provider' => 'MTN',
                'mobile_money_number' => '0772000111',
                'annual_leave_days' => 21,
                'leave_balance_days' => 21,
                'default_pretax_deduction' => 0,
                'default_posttax_deduction' => 0,
                'is_active' => 1,
            ]);
        $this->assertEquals(520000.0, $cashierItem->fresh()->gross_pay);

        // 5. Post Disbursement Journal TWICE -> strictly idempotent & balanced
        $this->actingAs($admin)->post(route('payroll.runs.journal', $run))->assertRedirect();
        $firstCount = PayrollJournalEntry::where('payroll_run_id', $run->id)->count();
        $this->assertGreaterThan(0, $firstCount);

        $this->actingAs($admin)->post(route('payroll.runs.journal', $run))->assertRedirect();
        $secondCount = PayrollJournalEntry::where('payroll_run_id', $run->id)->count();
        $this->assertSame($firstCount, $secondCount);

        $entries = PayrollJournalEntry::where('payroll_run_id', $run->id)->get();
        $this->assertEqualsWithDelta($entries->sum('debit'), $entries->sum('credit'), 0.01);
        $this->assertTrue($entries->contains('payment_method', 'mobile_money'));
        $this->assertTrue($entries->contains('payment_method', 'bank_transfer'));

        // 6. Export GL Journal & Statutory Tax CSVs
        $glCsv = $this->actingAs($admin)->get(route('payroll.runs.export_journal', $run));
        $glCsv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $glCsv->headers->get('content-type'));

        $taxCsv = $this->actingAs($admin)->get(route('payroll.runs.export_tax', $run));
        $taxCsv->assertOk();
        $this->assertStringContainsString('TIN-001', $taxCsv->streamedContent());

        // 7. RBAC & Employee Self-Service Payslips
        $this->actingAs($cashier)->get(route('payroll.index'))->assertStatus(403);
        $this->actingAs($cashier)->get(route('payroll.my_payslips'))->assertOk()->assertSee($run->run_number);
        $this->actingAs($cashier)->get(route('payroll.payslip.show', $cashierItem))->assertOk()->assertSee('Grace Teller');
        $this->actingAs($cashier)->get(route('payroll.payslip.show', $cookItem))->assertStatus(403);
    }

    public function test_anomaly_detection_flags_pay_spike_vs_previous_run(): void
    {
        $tenant = Tenant::create([
            'name' => 'Anomaly Test Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin']);
        $staff = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'Spike Staff']);

        $this->actingAs($admin)->post(route('payroll.policy.update'), [
            'pay_schedule' => 'monthly',
            'currency_code' => 'UGX',
            'overtime_multiplier' => 1.5,
            'standard_monthly_hours' => 160,
            'late_penalty_amount' => 0,
            'tax_rate_percent' => 10,
            'tax_exempt_threshold' => 0,
            'social_security_employee_percent' => 5,
            'social_security_employer_percent' => 10,
            'anomaly_spike_percent' => 25,
            'default_payment_method' => 'mobile_money',
        ]);

        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $staff->id,
            'pay_type' => 'salaried',
            'base_salary' => 400000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'mobile_money',
            'mobile_money_provider' => 'MTN',
            'mobile_money_number' => '0772111222',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ]);

        // Run 1 approved at 400,000
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'pay_date' => '2026-10-31',
        ]);
        $run1 = PayrollRun::first();
        $this->actingAs($admin)->post(route('payroll.runs.approve', $run1));

        // Run 2 gets +200,000 bonus (+50% spike -> flagged against 25% threshold)
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'pay_date' => '2026-11-30',
        ]);
        $run2 = PayrollRun::orderByDesc('id')->first();
        $item2 = PayrollRunItem::where('payroll_run_id', $run2->id)->where('user_id', $staff->id)->first();

        $this->actingAs($admin)->post(route('payroll.runs.items.update', [$run2, $item2]), [
            'hours_worked' => 160,
            'overtime_hours' => 0,
            'unpaid_leave_days' => 0,
            'bonuses' => 200000,
            'reimbursements' => 0,
            'retro_adjustment' => 0,
            'pretax_deductions' => 0,
            'posttax_deductions' => 0,
            'payment_method' => 'mobile_money',
        ]);

        $flags = $item2->fresh()->anomaly_flags ?? [];
        $this->assertNotEmpty($flags);
        $this->assertStringContainsString('Pay spike', $flags[0]);
    }

    public function test_admin_can_change_prefilled_tax_rate_on_draft_run_and_views_show_definitions(): void
    {
        $tenant = Tenant::create([
            'name' => 'Rates & Glossary Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin']);
        $staff = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'Rose Waitress']);

        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $staff->id,
            'pay_type' => 'salaried',
            'base_salary' => 500000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'mobile_money',
            'mobile_money_provider' => 'Airtel',
            'mobile_money_number' => '0701000111',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ])->assertRedirect();

        // Create run under flat mode with 10% income tax & 5% employee SS
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'pay_date' => '2026-12-31',
            'tax_calculation_mode' => 'flat',
        ])->assertRedirect();

        $run = PayrollRun::firstOrFail();
        $item = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();
        // Default UG flat baseline: (500,000 - 25,000 SS - 235,000 tax-exempt threshold) * 10% = 24,000
        $this->assertEquals(24000.00, (float) $item->income_tax);

        // Admin renders index & run worksheet showing definitions and rate editor
        $this->actingAs($admin)->get(route('payroll.index'))
            ->assertOk()
            ->assertSee('Payroll Terms Guide')
            ->assertSee('Flat Income Tax (PAYE) %');

        $this->actingAs($admin)->get(route('payroll.runs.show', $run))
            ->assertOk()
            ->assertSee('Adjust Tax & Statutory Rates for This Run')
            ->assertSee('What Do These Columns Mean?');

        // Change the pre-filled 10% tax and 5% SS directly to 0% on the draft run
        $this->actingAs($admin)->post(route('payroll.runs.rates', $run), [
            'tax_calculation_mode' => 'flat',
            'tax_rate_percent' => 0,
            'tax_exempt_threshold' => 0,
            'social_security_employee_percent' => 0,
            'social_security_employer_percent' => 0,
        ])->assertRedirect(route('payroll.runs.show', $run));

        $item->refresh();
        $run->refresh();
        $this->assertEquals(0.00, (float) $item->income_tax);
        $this->assertEquals(0.00, (float) $item->social_security_employee);
        $this->assertEquals(500000.00, (float) $item->net_pay);
        $this->assertEquals(0.00, (float) $run->total_tax);
        $this->assertEquals(500000.00, (float) $run->total_net);

        // Approving locks the run so rate changes are blocked (422)
        $this->actingAs($admin)->post(route('payroll.runs.approve', $run))->assertRedirect();
        $this->actingAs($admin)->post(route('payroll.runs.rates', $run), [
            'tax_calculation_mode' => 'flat',
            'tax_rate_percent' => 15,
            'tax_exempt_threshold' => 0,
            'social_security_employee_percent' => 5,
            'social_security_employer_percent' => 10,
        ])->assertStatus(422);

        // Employee payslip & self-service YTD view render explanations cleanly
        $this->actingAs($staff)->get(route('payroll.payslip.show', $item))
            ->assertOk()
            ->assertSee('Understanding Your Payslip');

        $this->actingAs($staff)->get(route('payroll.my_payslips'))
            ->assertOk()
            ->assertSee('YTD Gross Earnings')
            ->assertSee('before deductions');

        // Creating a fresh run can also override the policy's 10% directly on creation
        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'pay_date' => '2027-01-31',
            'tax_calculation_mode' => 'flat',
            'tax_rate_percent' => 0,
            'social_security_employee_percent' => 0,
            'social_security_employer_percent' => 0,
        ])->assertRedirect();

        $run2 = PayrollRun::orderByDesc('id')->firstOrFail();
        $item2 = PayrollRunItem::where('payroll_run_id', $run2->id)->where('user_id', $staff->id)->firstOrFail();
        $this->assertEquals(0.00, (float) $item2->income_tax);
    }

    public function test_kenya_statutory_payroll_matches_excel_flow_and_balanced_journal(): void
    {
        $tenant = Tenant::create([
            'name' => 'HR Incorporated Ltd',
            'country_code' => 'KE',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        \App\Models\Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'KES',
            'symbol' => 'KSh',
            'exchange_rate' => 1.0,
            'is_base' => true,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin']);
        $jane = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'Jane Doe 19']);
        $john = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'John Doe 26']);

        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $jane->id,
            'pay_type' => 'salaried',
            'base_salary' => 30000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'mobile_money',
            'mobile_money_provider' => 'M-Pesa',
            'mobile_money_number' => '254700000039',
            'tax_id' => 'A001234567K',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $john->id,
            'pay_type' => 'salaried',
            'base_salary' => 35000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'bank_transfer',
            'bank_name' => 'KCB',
            'bank_account_number' => '1100223344',
            'tax_id' => 'A009876543M',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'pay_date' => '2026-12-31',
        ])->assertRedirect();

        $run = PayrollRun::firstOrFail();
        $this->assertSame('KE', $run->country_code);
        $this->assertSame('KES', $run->currency_code);

        $janeItem = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $jane->id)->firstOrFail();
        $johnItem = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $john->id)->firstOrFail();

        // Add Jane's KES 1,500 absenteeism adjustment matching Sheet 5
        $this->actingAs($admin)->post(route('payroll.runs.items.update', [$run, $janeItem]), [
            'hours_worked' => 160,
            'overtime_hours' => 0,
            'unpaid_leave_days' => 0,
            'bonuses' => 0,
            'reimbursements' => 0,
            'retro_adjustment' => 0,
            'pretax_deductions' => 0,
            'posttax_deductions' => 0,
            'absenteeism_deduction' => 1500,
            'payment_method' => 'mobile_money',
        ])->assertRedirect();

        $janeItem->refresh();
        $this->assertEquals(540.00, (float) $janeItem->nssf_tier1);
        $this->assertEquals(1170.00, (float) $janeItem->nssf_tier2);
        $this->assertEquals(783.75, (float) $janeItem->shif_deduction);
        $this->assertEquals(427.50, (float) $janeItem->housing_levy_employee);
        $this->assertEquals(25578.75, (float) $janeItem->taxable_income);
        $this->assertEquals(2794.69, (float) $janeItem->gross_tax);
        $this->assertEquals(2400.00, (float) $janeItem->tax_relief);
        $this->assertEquals(394.69, (float) $janeItem->income_tax);
        $this->assertEquals(25184.06, (float) $janeItem->net_pay);

        // John Doe 26 @ Basic 35,000 matches Sheet 7
        $this->assertEquals(540.00, (float) $johnItem->nssf_tier1);
        $this->assertEquals(1560.00, (float) $johnItem->nssf_tier2);
        $this->assertEquals(962.50, (float) $johnItem->shif_deduction);
        $this->assertEquals(525.00, (float) $johnItem->housing_levy_employee);
        $this->assertEquals(31412.50, (float) $johnItem->taxable_income);

        // Toggling apply_paye OFF gives exact net_pay = 25,578.75
        $this->actingAs($admin)->post(route('payroll.runs.rates', $run), [
            'has_statutory_toggles' => 1,
            'tax_calculation_mode' => 'statutory',
            'apply_nssf' => 1,
            'apply_shif' => 1,
            'apply_housing_levy' => 1,
        ])->assertRedirect();
        $this->assertEquals(25578.75, (float) $janeItem->fresh()->net_pay);

        // Turn PAYE back ON, approve, and post balanced GL journal
        $this->actingAs($admin)->post(route('payroll.runs.rates', $run), [
            'has_statutory_toggles' => 1,
            'tax_calculation_mode' => 'statutory',
            'apply_paye' => 1,
            'apply_nssf' => 1,
            'apply_shif' => 1,
            'apply_housing_levy' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('payroll.runs.approve', $run))->assertRedirect();
        $this->actingAs($admin)->post(route('payroll.runs.journal', $run))->assertRedirect();

        $entries = PayrollJournalEntry::where('payroll_run_id', $run->id)->get();
        $this->assertGreaterThan(0, $entries->count());
        $this->assertEqualsWithDelta($entries->sum('debit'), $entries->sum('credit'), 0.01);
        $this->assertTrue($entries->contains('account_code', '2215'));
        $this->assertTrue($entries->contains('account_code', '2216'));
        $this->assertTrue($entries->contains('account_code', '5115'));

        // Excel-structure CSV export matches expected sections
        $csv = $this->actingAs($admin)->get(route('payroll.runs.export_payroll', $run));
        $csv->assertOk();
        $content = $csv->streamedContent();
        $this->assertStringContainsString('NSSF Tier I', $content);
        $this->assertStringContainsString('NSSF Tier II', $content);
        $this->assertStringContainsString('SHIF', $content);
        $this->assertStringContainsString('Housing Levy', $content);
        $this->assertStringContainsString('Earnings Adjustments', $content);
        $this->assertStringContainsString('Tax Calculation', $content);
        $this->assertStringContainsString('Attendance Information', $content);
    }

    public function test_uganda_statutory_payroll_ura_paye_and_nssf(): void
    {
        $tenant = Tenant::create([
            'name' => 'Kampala Retail Ltd',
            'country_code' => 'UG',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        \App\Models\Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'USh',
            'exchange_rate' => 1.0,
            'is_base' => true,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin']);
        $highEarner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'Moses K']);
        $exemptEarner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'cashier', 'name' => 'Sarah N']);

        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $highEarner->id,
            'pay_type' => 'salaried',
            'base_salary' => 500000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'mobile_money',
            'mobile_money_provider' => 'MTN',
            'mobile_money_number' => '0772000999',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('payroll.profiles.store'), [
            'user_id' => $exemptEarner->id,
            'pay_type' => 'salaried',
            'base_salary' => 200000,
            'hourly_rate' => 0,
            'commission_rate_percent' => 0,
            'payment_method' => 'cash',
            'annual_leave_days' => 21,
            'leave_balance_days' => 21,
            'default_pretax_deduction' => 0,
            'default_posttax_deduction' => 0,
            'is_active' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('payroll.runs.store'), [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'pay_date' => '2026-12-31',
        ])->assertRedirect();

        $run = PayrollRun::firstOrFail();
        $moses = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $highEarner->id)->firstOrFail();
        $sarah = PayrollRunItem::where('payroll_run_id', $run->id)->where('user_id', $exemptEarner->id)->firstOrFail();

        // Moses @ 500,000 UGX: URA PAYE = 25,000 + (90,000 * 0.30) = 52,000; NSSF Emp 5% = 25,000; Net = 423,000
        $this->assertEquals(0.00, (float) $moses->shif_deduction);
        $this->assertEquals(0.00, (float) $moses->housing_levy_employee);
        $this->assertEquals(25000.00, (float) $moses->social_security_employee);
        $this->assertEquals(50000.00, (float) $moses->social_security_employer);
        $this->assertEquals(52000.00, (float) $moses->income_tax);
        $this->assertEquals(423000.00, (float) $moses->net_pay);

        // Sarah @ 200,000 UGX: Exempt from URA PAYE; NSSF Emp = 10,000; Net = 190,000
        $this->assertEquals(0.00, (float) $sarah->income_tax);
        $this->assertEquals(10000.00, (float) $sarah->social_security_employee);
        $this->assertEquals(190000.00, (float) $sarah->net_pay);

        $this->actingAs($admin)->post(route('payroll.runs.approve', $run))->assertRedirect();
        $this->actingAs($admin)->post(route('payroll.runs.journal', $run))->assertRedirect();

        $entries = PayrollJournalEntry::where('payroll_run_id', $run->id)->get();
        $this->assertEqualsWithDelta($entries->sum('debit'), $entries->sum('credit'), 0.01);
        $this->assertFalse($entries->contains('account_code', '2215'));
        $this->assertFalse($entries->contains('account_code', '2216'));
    }

    public function test_registration_sets_country_and_locks_base_currency_in_settings(): void
    {
        $plan = \App\Models\SubscriptionPlan::where('slug', 'retail-basic')->firstOrFail();

        // Attempt to spoof USD while selecting Kenya (KE) -> must lock KE & KES
        $response = $this->post('/register', [
            'shop_name' => 'Nairobi Boutique',
            'business_name' => 'Nairobi Boutique Ltd',
            'business_type' => 'retail',
            'plan_id' => $plan->id,
            'country_code' => 'KE',
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'name' => 'Kenya Owner',
            'email' => 'owner@nairobi.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertRedirect('/');

        $tenant = Tenant::where('name', 'Nairobi Boutique')->firstOrFail();
        $this->assertSame('KE', $tenant->country_code);

        $baseCurrency = \App\Models\Currency::where('tenant_id', $tenant->id)->where('is_base', true)->firstOrFail();
        $this->assertSame('KES', $baseCurrency->code);
        $this->assertSame('KSh', $baseCurrency->symbol);

        $policy = PayrollPolicy::forTenant($tenant->id);
        $this->assertSame('KE', $policy->country_code);
        $this->assertSame('KES', $policy->currency_code);
        $this->assertSame('statutory', $policy->tax_calculation_mode);

        // Settings page shows locked country/currency and blocks tampering (403)
        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('LOCKED AT SIGNUP')
            ->assertSee('KES');

        $this->post(route('settings.set-base-currency'), [
            'code' => 'USD',
            'symbol' => '$',
        ])->assertStatus(403);

        $this->post(route('settings.update-currency', $baseCurrency), [
            'code' => 'USD',
            'symbol' => '$',
            'exchange_rate' => 1,
        ])->assertStatus(403);

        // Updating payroll policy cannot override locked currency_code
        $this->post(route('payroll.policy.update'), [
            'pay_schedule' => 'monthly',
            'currency_code' => 'USD',
            'overtime_multiplier' => 1.5,
            'standard_monthly_hours' => 160,
            'late_penalty_amount' => 0,
            'tax_rate_percent' => 10,
            'tax_exempt_threshold' => 24000,
            'social_security_employee_percent' => 6,
            'social_security_employer_percent' => 6,
            'anomaly_spike_percent' => 25,
            'default_payment_method' => 'mobile_money',
        ])->assertRedirect();

        $this->assertSame('KES', $policy->fresh()->currency_code);
    }

    public function test_flash_notifications_and_confirmations_use_modal_dialogs(): void
    {
        $tenant = Tenant::create([
            'name' => 'Modal Dialog Store',
            'country_code' => 'KE',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin']);

        // Payroll dashboard renders native notification & confirmation dialogs + draft prompt
        $this->actingAs($admin)->get(route('payroll.index'))
            ->assertOk()
            ->assertSee('id="appNotificationDialog"', false)
            ->assertSee('id="appConfirmDialog"', false)
            ->assertSee('closedby="any"', false)
            ->assertSee('data-confirm-ok="Okay, Save as Draft"', false)
            ->assertSee('data-auto-open="0"', false);

        // Following redirect after saving policy opens notification modal instead of top alert banner
        $response = $this->actingAs($admin)->followingRedirects()->post(route('payroll.policy.update'), [
            'pay_schedule' => 'monthly',
            'overtime_multiplier' => 1.5,
            'standard_monthly_hours' => 160,
            'late_penalty_amount' => 0,
            'tax_rate_percent' => 10,
            'tax_exempt_threshold' => 24000,
            'social_security_employee_percent' => 6,
            'social_security_employer_percent' => 6,
            'anomaly_spike_percent' => 25,
            'default_payment_method' => 'mobile_money',
        ]);

        $response->assertOk()
            ->assertSee('data-auto-open="1"', false)
            ->assertSee('Saved &amp; Confirmed', false)
            ->assertSee('Payroll rules &amp; statutory rates updated.', false)
            ->assertDontSee('<div class="alert alert-success">', false);
    }
}
