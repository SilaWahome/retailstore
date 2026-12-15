<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name', 150);
                $table->unsignedInteger('lead_time_hrs')->default(24);
                $table->string('phone', 50)->nullable();
                $table->string('email', 120)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('ingredients')) {
            Schema::table('ingredients', function (Blueprint $table) {
                if (!Schema::hasColumn('ingredients', 'shelf_life_hrs')) {
                    $table->unsignedInteger('shelf_life_hrs')->nullable()->after('cost_per_unit');
                }
                if (!Schema::hasColumn('ingredients', 'supplier_id')) {
                    $table->unsignedBigInteger('supplier_id')->nullable()->index()->after('shelf_life_hrs');
                }
            });
        }

        if (Schema::hasTable('menu_recipes') && !Schema::hasColumn('menu_recipes', 'yield_portions')) {
            Schema::table('menu_recipes', function (Blueprint $table) {
                $table->unsignedSmallInteger('yield_portions')->default(1)->after('quantity_required');
            });
        }

        if (!Schema::hasTable('par_levels')) {
            Schema::create('par_levels', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('ingredient_id')->index();
                $table->string('outlet', 30)->default('kitchen'); // kitchen | bar | pastry
                $table->decimal('qty', 12, 3);
                $table->decimal('safety_pct', 5, 2)->default(10.00);
                $table->timestamps();

                $table->unique(['tenant_id', 'ingredient_id', 'outlet'], 'par_levels_tenant_ing_outlet_unique');
            });
        }

        if (!Schema::hasTable('deliveries')) {
            Schema::create('deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('supplier_id')->index();
                $table->timestamp('received_at')->useCurrent();
                $table->string('received_by', 120);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('delivery_lines')) {
            Schema::create('delivery_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('delivery_id')->index();
                $table->unsignedBigInteger('ingredient_id')->index();
                $table->decimal('qty', 12, 3);
                $table->decimal('temp_c', 5, 1)->nullable();
                $table->date('use_by')->nullable();
                $table->boolean('accepted')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('requisitions')) {
            Schema::create('requisitions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('outlet', 30)->default('kitchen');
                $table->string('issued_by', 120);
                $table->timestamp('issued_at')->useCurrent();
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('requisition_lines')) {
            Schema::create('requisition_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('requisition_id')->index();
                $table->unsignedBigInteger('ingredient_id')->index();
                $table->decimal('qty', 12, 3);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('depletions')) {
            Schema::create('depletions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('restaurant_order_id')->index();
                $table->unsignedBigInteger('restaurant_order_item_id')->nullable()->index();
                $table->unsignedBigInteger('menu_item_id')->nullable()->index();
                $table->unsignedBigInteger('ingredient_id')->index();
                $table->decimal('qty', 12, 3);
                $table->timestamp('depleted_at')->useCurrent();
                $table->timestamps();

                $table->index(['tenant_id', 'ingredient_id', 'depleted_at'], 'depletions_tenant_ing_at_idx');
            });
        }

        if (!Schema::hasTable('waste_logs')) {
            Schema::create('waste_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('ingredient_id')->index();
                $table->decimal('qty', 12, 3);
                $table->string('reason', 30); // spoilage | trim | overproduction | return
                $table->string('logged_by', 120);
                $table->timestamp('logged_at')->useCurrent();
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('physical_counts')) {
            Schema::create('physical_counts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->timestamp('counted_at')->useCurrent();
                $table->string('counted_by', 120);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('physical_count_lines')) {
            Schema::create('physical_count_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('physical_count_id')->index();
                $table->unsignedBigInteger('ingredient_id')->index();
                $table->decimal('qty', 12, 3);
                $table->timestamps();

                $table->unique(['physical_count_id', 'ingredient_id'], 'phys_count_line_unique');
            });
        }

        if (!Schema::hasTable('eightysixes')) {
            Schema::create('eightysixes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('menu_item_id')->index();
                $table->timestamp('since')->useCurrent();
                $table->string('by_user', 120);
                $table->string('reason', 255)->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'menu_item_id'], 'eightysix_tenant_item_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('eightysixes');
        Schema::dropIfExists('physical_count_lines');
        Schema::dropIfExists('physical_counts');
        Schema::dropIfExists('waste_logs');
        Schema::dropIfExists('depletions');
        Schema::dropIfExists('requisition_lines');
        Schema::dropIfExists('requisitions');
        Schema::dropIfExists('delivery_lines');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('par_levels');

        if (Schema::hasTable('menu_recipes') && Schema::hasColumn('menu_recipes', 'yield_portions')) {
            Schema::table('menu_recipes', function (Blueprint $table) {
                $table->dropColumn('yield_portions');
            });
        }

        if (Schema::hasTable('ingredients')) {
            Schema::table('ingredients', function (Blueprint $table) {
                if (Schema::hasColumn('ingredients', 'supplier_id')) {
                    $table->dropColumn('supplier_id');
                }
                if (Schema::hasColumn('ingredients', 'shelf_life_hrs')) {
                    $table->dropColumn('shelf_life_hrs');
                }
            });
        }

        Schema::dropIfExists('suppliers');
    }
};
