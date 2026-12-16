<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportsAndHoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_can_configure_off_day_opening_and_closing_times(): void
    {
        $tenant = Tenant::create([
            'name' => 'Sunrise Bistro',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $this->actingAs($admin)->post(route('settings.update'), [
            'name' => 'Sunrise Bistro',
            'business_name' => 'Sunrise Bistro Ltd',
            'phone' => '+256700123456',
            'location' => 'Kampala Road',
            'tax_rate' => 18,
            'opening_time' => '08:30',
            'closing_time' => '22:00',
            'off_day' => 'sunday',
        ])->assertRedirect(route('settings.index'));

        $tenant->refresh();
        $this->assertSame('08:30', $tenant->effectiveOpeningTime());
        $this->assertSame('22:00', $tenant->effectiveClosingTime());
        $this->assertSame('Sunday', $tenant->offDayLabel());
        $this->assertSame('08:30', Attendance::officeOpenTime($tenant->id));
        $this->assertSame('22:00', Attendance::officeCloseTime($tenant->id));
    }

    public function test_reports_export_both_pdf_and_excel_with_letterhead_and_timestamp(): void
    {
        $tenant = Tenant::create([
            'name' => 'Apex Mart',
            'business_name' => 'Apex Mart Limited',
            'location' => 'Entebbe',
            'phone' => '0772000111',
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

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Owner User',
        ]);

        $manager = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'manager',
            'name' => 'Ops Manager',
        ]);

        Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'currency_code' => 'UGX',
            'subtotal' => 40000,
            'tax' => 0,
            'total' => 40000,
            'amount_paid' => 40000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // Reports page shows both Excel and PDF export buttons
        $this->actingAs($admin)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Export Active Report (Excel)')
            ->assertSee('Export Active Report (PDF)');

        // Excel (CSV) export includes letterhead, period, and timestamp
        $csvRes = $this->actingAs($admin)->get(route('reports.export', ['report_type' => 'sales_report']));
        $csvRes->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('Apex Mart Limited', $csv);
        $this->assertStringContainsString('Generated At', $csv);
        $this->assertStringContainsString('40,000.00', $csv);

        // PDF export returns valid PDF 1.4 document with letterhead and timestamp
        $pdfRes = $this->actingAs($admin)->get(route('reports.export-pdf', ['report_type' => 'sales_report']));
        $pdfRes->assertOk();
        $pdfRes->assertHeader('Content-Type', 'application/pdf');
        $pdfContent = $pdfRes->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdfContent);
        $this->assertStringContainsString('Apex Mart Limited', $pdfContent);
        $this->assertStringContainsString('Generated:', $pdfContent);

        // Balance sheet PDF works for Owner, blocked for Manager by default
        $this->actingAs($admin)->get(route('reports.export-pdf', ['report_type' => 'balance_sheet']))->assertOk();
        $this->actingAs($manager)->get(route('reports.export-pdf', ['report_type' => 'balance_sheet']))->assertForbidden();
    }
}
