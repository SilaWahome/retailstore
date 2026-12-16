<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('saas_settings')) {
            Schema::create('saas_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });

            DB::table('saas_settings')->insert([
                [
                    'key' => 'usd_exchange_rate_ugx',
                    'value' => '3700',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'key' => 'module_prices_usd',
                    'value' => json_encode([
                        'core_pos' => 10.00,
                        'hr_payroll' => 12.00,
                        'restaurant' => 15.00,
                        'hotel' => 25.00,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (!Schema::hasTable('tenant_modules')) {
            Schema::create('tenant_modules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('module_key', 60);
                $table->decimal('price_usd', 10, 2)->default(0.00);
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'module_key'], 'tenant_modules_unique');
            });
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'monthly_fee_usd')) {
                    $table->decimal('monthly_fee_usd', 10, 2)->nullable()->after('monthly_fee_ugx');
                }
                if (!Schema::hasColumn('tenants', 'selected_modules')) {
                    $table->json('selected_modules')->nullable()->after('monthly_fee_usd');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                foreach (['selected_modules', 'monthly_fee_usd'] as $col) {
                    if (Schema::hasColumn('tenants', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('tenant_modules');
        Schema::dropIfExists('saas_settings');
    }
};
