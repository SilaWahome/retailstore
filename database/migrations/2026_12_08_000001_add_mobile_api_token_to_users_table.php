<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'mobile_api_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('mobile_api_token', 80)->nullable()->unique()->after('remember_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'mobile_api_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['mobile_api_token']);
                $table->dropColumn('mobile_api_token');
            });
        }
    }
};
