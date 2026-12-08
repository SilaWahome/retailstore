<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('non_sellable_items')) {
            Schema::create('non_sellable_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->onDelete('cascade');
                $table->foreignId('branch_id')->nullable()->constrained('branches')->onDelete('set null');
                $table->string('name', 191);
                $table->string('category', 100)->default('General Supplies');
                $table->string('item_code', 80)->nullable();
                $table->string('unit', 40)->default('pcs');
                $table->integer('quantity')->default(0);
                $table->integer('minimum_stock')->default(5);
                $table->decimal('unit_cost', 12, 2)->default(0);
                $table->string('condition_status', 30)->default('good');
                $table->string('location_note', 150)->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['tenant_id', 'branch_id']);
                $table->index(['tenant_id', 'category']);
            });
        }

        if (!Schema::hasTable('non_sellable_inventory_logs')) {
            Schema::create('non_sellable_inventory_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->onDelete('cascade');
                $table->foreignId('non_sellable_item_id')->constrained('non_sellable_items')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
                $table->string('action', 40);
                $table->integer('quantity_change');
                $table->integer('quantity_after');
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('non_sellable_inventory_logs')) {
            Schema::dropIfExists('non_sellable_inventory_logs');
        }
        if (Schema::hasTable('non_sellable_items')) {
            Schema::dropIfExists('non_sellable_items');
        }
    }
};
