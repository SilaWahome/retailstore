<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollRunItem extends Model
{
    protected $fillable = [
        'tenant_id',
        'payroll_run_id',
        'user_id',
        'employee_name',
        'employee_role',
        'pay_type',
        'payment_method',
        'payment_destination',
        'profile_snapshot',
        'hours_worked',
        'overtime_hours',
        'late_days',
        'unpaid_leave_days',
        'sales_volume',
        'bonuses',
        'reimbursements',
        'retro_adjustment',
        'pretax_deductions',
        'posttax_deductions',
        'base_pay',
        'overtime_pay',
        'commission_pay',
        'taxable_allowances',
        'non_taxable_allowances',
        'gross_pay',
        'absenteeism_deduction',
        'attendance_irregularity_deduction',
        'early_checkout_deduction',
        'task_penalties',
        'total_earnings_adjustments',
        'taxable_income',
        'gross_tax',
        'tax_relief',
        'income_tax',
        'social_security_employee',
        'social_security_employer',
        'nssf_tier1',
        'nssf_tier2',
        'shif_deduction',
        'housing_levy_employee',
        'housing_levy_employer',
        'late_penalty',
        'unpaid_leave_deduction',
        'salary_advances',
        'total_deductions',
        'net_pay',
        'ytd_gross',
        'ytd_tax',
        'ytd_net',
        'anomaly_flags',
        'statutory_breakdown',
    ];

    protected $casts = [
        'profile_snapshot' => 'array',
        'anomaly_flags' => 'array',
        'statutory_breakdown' => 'array',
        'hours_worked' => 'float',
        'overtime_hours' => 'float',
        'late_days' => 'integer',
        'unpaid_leave_days' => 'float',
        'sales_volume' => 'float',
        'bonuses' => 'float',
        'reimbursements' => 'float',
        'retro_adjustment' => 'float',
        'pretax_deductions' => 'float',
        'posttax_deductions' => 'float',
        'base_pay' => 'float',
        'overtime_pay' => 'float',
        'commission_pay' => 'float',
        'taxable_allowances' => 'float',
        'non_taxable_allowances' => 'float',
        'gross_pay' => 'float',
        'absenteeism_deduction' => 'float',
        'attendance_irregularity_deduction' => 'float',
        'early_checkout_deduction' => 'float',
        'task_penalties' => 'float',
        'total_earnings_adjustments' => 'float',
        'taxable_income' => 'float',
        'gross_tax' => 'float',
        'tax_relief' => 'float',
        'income_tax' => 'float',
        'social_security_employee' => 'float',
        'social_security_employer' => 'float',
        'nssf_tier1' => 'float',
        'nssf_tier2' => 'float',
        'shif_deduction' => 'float',
        'housing_levy_employee' => 'float',
        'housing_levy_employer' => 'float',
        'late_penalty' => 'float',
        'unpaid_leave_deduction' => 'float',
        'salary_advances' => 'float',
        'total_deductions' => 'float',
        'net_pay' => 'float',
        'ytd_gross' => 'float',
        'ytd_tax' => 'float',
        'ytd_net' => 'float',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payrollRun()
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
