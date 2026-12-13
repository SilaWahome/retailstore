<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salary_advances') && Schema::hasColumn('salary_advances', 'reason')) {
            Schema::table('salary_advances', function (Blueprint $table) {
                $table->string('reason', 255)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Keep reason nullable on rollback to avoid failing on existing null rows.
    }
};
