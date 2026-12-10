<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payroll_runs')) {
            Schema::table('payroll_runs', function (Blueprint $table) {
                if (!Schema::hasColumn('payroll_runs', 'paid_at')) {
                    $table->timestamp('paid_at')->nullable()->after('approved_at');
                }
                if (!Schema::hasColumn('payroll_runs', 'paid_by')) {
                    $table->unsignedBigInteger('paid_by')->nullable()->after('paid_at')->index();
                }
                if (!Schema::hasColumn('payroll_runs', 'statutory_paid_at')) {
                    $table->timestamp('statutory_paid_at')->nullable()->after('paid_by');
                }
                if (!Schema::hasColumn('payroll_runs', 'payment_reference')) {
                    $table->string('payment_reference', 120)->nullable()->after('statutory_paid_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payroll_runs')) {
            Schema::table('payroll_runs', function (Blueprint $table) {
                foreach (['payment_reference', 'statutory_paid_at', 'paid_by', 'paid_at'] as $col) {
                    if (Schema::hasColumn('payroll_runs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
