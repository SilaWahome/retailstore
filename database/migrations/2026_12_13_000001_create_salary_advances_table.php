<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('salary_advances')) {
            Schema::create('salary_advances', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->decimal('amount', 14, 2);
                $table->date('advance_date');
                $table->string('payment_method', 40)->default('cash');
                $table->string('reference', 120)->nullable();
                $table->string('reason', 255)->nullable();
                $table->string('status', 20)->default('pending'); // pending, recovered, cancelled
                $table->unsignedBigInteger('payroll_run_id')->nullable()->index();
                $table->timestamp('recovered_at')->nullable();
                $table->unsignedBigInteger('issued_by')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_advances');
    }
};
