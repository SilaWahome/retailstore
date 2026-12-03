<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payroll_policies')) {
            Schema::create('payroll_policies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('pay_schedule', 20)->default('monthly');
                $table->string('currency_code', 10)->default('UGX');
                $table->decimal('overtime_multiplier', 5, 2)->default(1.50);
                $table->decimal('standard_monthly_hours', 6, 2)->default(160.00);
                $table->decimal('late_penalty_amount', 12, 2)->default(0);
                $table->decimal('tax_rate_percent', 6, 2)->default(10.00);
                $table->decimal('tax_exempt_threshold', 14, 2)->default(0);
                $table->decimal('social_security_employee_percent', 6, 2)->default(5.00);
                $table->decimal('social_security_employer_percent', 6, 2)->default(10.00);
                $table->decimal('anomaly_spike_percent', 6, 2)->default(25.00);
                $table->string('default_payment_method', 40)->default('mobile_money');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('employee_payroll_profiles')) {
            Schema::create('employee_payroll_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $table->string('pay_type', 20)->default('salaried');
                $table->decimal('base_salary', 14, 2)->default(0);
                $table->decimal('hourly_rate', 12, 2)->default(0);
                $table->decimal('commission_rate_percent', 6, 2)->default(0);
                $table->string('payment_method', 40)->default('mobile_money');
                $table->string('bank_name', 120)->nullable();
                $table->string('bank_account_number', 80)->nullable();
                $table->string('mobile_money_provider', 50)->nullable();
                $table->string('mobile_money_number', 40)->nullable();
                $table->string('tax_id', 60)->nullable();
                $table->decimal('annual_leave_days', 5, 2)->default(21.00);
                $table->decimal('leave_balance_days', 5, 2)->default(21.00);
                $table->decimal('default_pretax_deduction', 12, 2)->default(0);
                $table->decimal('default_posttax_deduction', 12, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('payroll_runs')) {
            Schema::create('payroll_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $table->string('run_number', 40)->unique();
                $table->date('period_start');
                $table->date('period_end');
                $table->date('pay_date');
                $table->string('pay_schedule', 20)->default('monthly');
                $table->string('currency_code', 10)->default('UGX');
                $table->string('status', 20)->default('draft');
                $table->json('policy_snapshot')->nullable();
                $table->decimal('total_gross', 14, 2)->default(0);
                $table->decimal('total_deductions', 14, 2)->default(0);
                $table->decimal('total_tax', 14, 2)->default(0);
                $table->decimal('total_social_security_employee', 14, 2)->default(0);
                $table->decimal('total_social_security_employer', 14, 2)->default(0);
                $table->decimal('total_net', 14, 2)->default(0);
                $table->timestamp('journal_posted_at')->nullable();
                $table->string('journal_idempotency_key', 80)->nullable()->unique();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'period_start', 'period_end']);
            });
        }

        if (!Schema::hasTable('payroll_run_items')) {
            Schema::create('payroll_run_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('employee_name', 150);
                $table->string('employee_role', 40);
                $table->string('pay_type', 20);
                $table->string('payment_method', 40)->default('mobile_money');
                $table->string('payment_destination', 150)->nullable();
                $table->json('profile_snapshot')->nullable();
                $table->decimal('hours_worked', 8, 2)->default(0);
                $table->decimal('overtime_hours', 8, 2)->default(0);
                $table->unsignedInteger('late_days')->default(0);
                $table->decimal('unpaid_leave_days', 6, 2)->default(0);
                $table->decimal('sales_volume', 14, 2)->default(0);
                $table->decimal('bonuses', 12, 2)->default(0);
                $table->decimal('reimbursements', 12, 2)->default(0);
                $table->decimal('retro_adjustment', 12, 2)->default(0);
                $table->decimal('pretax_deductions', 12, 2)->default(0);
                $table->decimal('posttax_deductions', 12, 2)->default(0);
                $table->decimal('base_pay', 14, 2)->default(0);
                $table->decimal('overtime_pay', 14, 2)->default(0);
                $table->decimal('commission_pay', 14, 2)->default(0);
                $table->decimal('gross_pay', 14, 2)->default(0);
                $table->decimal('taxable_income', 14, 2)->default(0);
                $table->decimal('income_tax', 14, 2)->default(0);
                $table->decimal('social_security_employee', 14, 2)->default(0);
                $table->decimal('social_security_employer', 14, 2)->default(0);
                $table->decimal('late_penalty', 14, 2)->default(0);
                $table->decimal('unpaid_leave_deduction', 14, 2)->default(0);
                $table->decimal('total_deductions', 14, 2)->default(0);
                $table->decimal('net_pay', 14, 2)->default(0);
                $table->decimal('ytd_gross', 14, 2)->default(0);
                $table->decimal('ytd_tax', 14, 2)->default(0);
                $table->decimal('ytd_net', 14, 2)->default(0);
                $table->json('anomaly_flags')->nullable();
                $table->timestamps();

                $table->unique(['payroll_run_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('payroll_journal_entries')) {
            Schema::create('payroll_journal_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
                $table->date('entry_date');
                $table->string('reference', 60);
                $table->string('idempotency_key', 80)->unique();
                $table->string('account_code', 30);
                $table->string('account_name', 120);
                $table->string('payment_method', 40)->nullable();
                $table->decimal('debit', 14, 2)->default(0);
                $table->decimal('credit', 14, 2)->default(0);
                $table->string('memo', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'payroll_run_id']);
            });
        }

        if (!Schema::hasTable('payroll_audit_logs')) {
            Schema::create('payroll_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 50);
                $table->json('details')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['tenant_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_audit_logs');
        Schema::dropIfExists('payroll_journal_entries');
        Schema::dropIfExists('payroll_run_items');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('employee_payroll_profiles');
        Schema::dropIfExists('payroll_policies');
    }
};
