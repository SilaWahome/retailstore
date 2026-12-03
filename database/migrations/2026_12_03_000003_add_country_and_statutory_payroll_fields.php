<?php

use App\Support\PayrollJurisdiction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('tenants', 'country_code')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->string('country_code', 5)->default('UG')->after('location');
            });

            // Backfill country_code for existing tenants from their base currency
            $tenants = DB::table('tenants')->select('id')->get();
            foreach ($tenants as $tenant) {
                $baseCurrency = DB::table('currencies')
                    ->where('tenant_id', $tenant->id)
                    ->where('is_base', true)
                    ->first();

                $inferred = PayrollJurisdiction::inferFromCurrency($baseCurrency?->code);
                DB::table('tenants')->where('id', $tenant->id)->update(['country_code' => $inferred]);
            }
        }

        Schema::table('payroll_policies', function (Blueprint $table) {
            if (!Schema::hasColumn('payroll_policies', 'country_code')) {
                $table->string('country_code', 5)->default('UG')->after('tenant_id');
            }
            if (!Schema::hasColumn('payroll_policies', 'tax_calculation_mode')) {
                $table->string('tax_calculation_mode', 20)->default('statutory')->after('currency_code');
            }
            if (!Schema::hasColumn('payroll_policies', 'apply_paye')) {
                $table->boolean('apply_paye')->default(true)->after('tax_calculation_mode');
            }
            if (!Schema::hasColumn('payroll_policies', 'apply_nssf')) {
                $table->boolean('apply_nssf')->default(true)->after('apply_paye');
            }
            if (!Schema::hasColumn('payroll_policies', 'apply_shif')) {
                $table->boolean('apply_shif')->default(false)->after('apply_nssf');
            }
            if (!Schema::hasColumn('payroll_policies', 'apply_housing_levy')) {
                $table->boolean('apply_housing_levy')->default(false)->after('apply_shif');
            }
            if (!Schema::hasColumn('payroll_policies', 'personal_relief_amount')) {
                $table->decimal('personal_relief_amount', 12, 2)->default(0)->after('tax_exempt_threshold');
            }
            if (!Schema::hasColumn('payroll_policies', 'shif_rate_percent')) {
                $table->decimal('shif_rate_percent', 6, 2)->default(2.75)->after('social_security_employer_percent');
            }
            if (!Schema::hasColumn('payroll_policies', 'shif_min_amount')) {
                $table->decimal('shif_min_amount', 12, 2)->default(300)->after('shif_rate_percent');
            }
            if (!Schema::hasColumn('payroll_policies', 'housing_levy_percent')) {
                $table->decimal('housing_levy_percent', 6, 2)->default(1.50)->after('shif_min_amount');
            }
            if (!Schema::hasColumn('payroll_policies', 'nssf_tier1_limit')) {
                $table->decimal('nssf_tier1_limit', 12, 2)->default(9000)->after('housing_levy_percent');
            }
            if (!Schema::hasColumn('payroll_policies', 'nssf_tier2_limit')) {
                $table->decimal('nssf_tier2_limit', 12, 2)->default(108000)->after('nssf_tier1_limit');
            }
            if (!Schema::hasColumn('payroll_policies', 'nssf_rate_percent')) {
                $table->decimal('nssf_rate_percent', 6, 2)->default(6.00)->after('nssf_tier2_limit');
            }
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            if (!Schema::hasColumn('payroll_runs', 'country_code')) {
                $table->string('country_code', 5)->default('UG')->after('branch_id');
            }
            if (!Schema::hasColumn('payroll_runs', 'total_shif')) {
                $table->decimal('total_shif', 14, 2)->default(0)->after('total_social_security_employer');
            }
            if (!Schema::hasColumn('payroll_runs', 'total_housing_levy_employee')) {
                $table->decimal('total_housing_levy_employee', 14, 2)->default(0)->after('total_shif');
            }
            if (!Schema::hasColumn('payroll_runs', 'total_housing_levy_employer')) {
                $table->decimal('total_housing_levy_employer', 14, 2)->default(0)->after('total_housing_levy_employee');
            }
        });

        Schema::table('payroll_run_items', function (Blueprint $table) {
            $decimalCols = [
                'taxable_allowances',
                'non_taxable_allowances',
                'absenteeism_deduction',
                'attendance_irregularity_deduction',
                'early_checkout_deduction',
                'task_penalties',
                'total_earnings_adjustments',
                'nssf_tier1',
                'nssf_tier2',
                'shif_deduction',
                'housing_levy_employee',
                'housing_levy_employer',
                'gross_tax',
                'tax_relief',
                'salary_advances',
            ];
            foreach ($decimalCols as $col) {
                if (!Schema::hasColumn('payroll_run_items', $col)) {
                    $table->decimal($col, 14, 2)->default(0);
                }
            }
            if (!Schema::hasColumn('payroll_run_items', 'statutory_breakdown')) {
                $table->json('statutory_breakdown')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payroll_run_items', function (Blueprint $table) {
            $cols = [
                'taxable_allowances',
                'non_taxable_allowances',
                'absenteeism_deduction',
                'attendance_irregularity_deduction',
                'early_checkout_deduction',
                'task_penalties',
                'total_earnings_adjustments',
                'nssf_tier1',
                'nssf_tier2',
                'shif_deduction',
                'housing_levy_employee',
                'housing_levy_employer',
                'gross_tax',
                'tax_relief',
                'salary_advances',
                'statutory_breakdown',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('payroll_run_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            foreach (['country_code', 'total_shif', 'total_housing_levy_employee', 'total_housing_levy_employer'] as $col) {
                if (Schema::hasColumn('payroll_runs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('payroll_policies', function (Blueprint $table) {
            $cols = [
                'country_code',
                'tax_calculation_mode',
                'apply_paye',
                'apply_nssf',
                'apply_shif',
                'apply_housing_levy',
                'personal_relief_amount',
                'shif_rate_percent',
                'shif_min_amount',
                'housing_levy_percent',
                'nssf_tier1_limit',
                'nssf_tier2_limit',
                'nssf_rate_percent',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('payroll_policies', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (Schema::hasColumn('tenants', 'country_code')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('country_code');
            });
        }
    }
};
