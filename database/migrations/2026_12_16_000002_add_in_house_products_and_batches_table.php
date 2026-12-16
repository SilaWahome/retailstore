<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'is_in_house')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('is_in_house')->default(false);
            });
        }

        if (!Schema::hasTable('in_house_batches')) {
            Schema::create('in_house_batches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedBigInteger('ingredient_id')->nullable()->index();
                $table->decimal('raw_qty_used', 12, 3)->default(0);
                $table->decimal('produced_qty', 12, 3);
                $table->decimal('unit_cost', 12, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->unsignedBigInteger('produced_by')->nullable()->index();
                $table->timestamp('produced_at')->useCurrent();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('in_house_batches');

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'is_in_house')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('is_in_house');
            });
        }
    }
};
