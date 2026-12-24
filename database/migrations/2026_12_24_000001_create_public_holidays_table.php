<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('public_holidays')) {
            Schema::create('public_holidays', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name', 150);
                $table->date('holiday_date')->index();
                $table->decimal('overtime_multiplier', 4, 2)->default(2.00);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'holiday_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_holidays');
    }
};
