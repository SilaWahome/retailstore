<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fingerprint_templates', function (Blueprint $table) {
            if (!Schema::hasColumn('fingerprint_templates', 'allow_system_login')) {
                $table->boolean('allow_system_login')->default(true)->after('is_revoked');
            }
        });

        Schema::table('attendances', function (Blueprint $table) {
            if (Schema::hasColumn('attendances', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('fingerprint_templates', function (Blueprint $table) {
            if (Schema::hasColumn('fingerprint_templates', 'allow_system_login')) {
                $table->dropColumn('allow_system_login');
            }
        });
    }
};
