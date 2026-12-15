<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cancellation_policies')) {
            Schema::create('cancellation_policies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('name', 120);
                $table->unsignedInteger('deadline_hrs')->default(24); // 0 = non-refundable
                $table->decimal('penalty_pct', 5, 2)->default(100.00);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('rate_plans')) {
            Schema::create('rate_plans', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('room_type_id')->index();
                $table->unsignedBigInteger('policy_id')->index();
                $table->string('name', 120);
                $table->boolean('refundable')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('rate_calendar')) {
            Schema::create('rate_calendar', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('room_type_id')->index();
                $table->date('stay_date');
                $table->unsignedBigInteger('rate_plan_id')->index();
                $table->decimal('price', 12, 2);
                $table->unsignedSmallInteger('min_los')->default(1);
                $table->unsignedSmallInteger('max_los')->nullable();
                $table->boolean('closed')->default(false);
                $table->timestamps();

                $table->unique(['tenant_id', 'room_type_id', 'stay_date', 'rate_plan_id'], 'rate_calendar_fence_unique');
            });
        }

        if (!Schema::hasTable('reservation_nights')) {
            Schema::create('reservation_nights', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('booking_id')->index();
                $table->date('stay_date');
                $table->unsignedBigInteger('room_type_id')->index();
                $table->unsignedBigInteger('rate_plan_id')->nullable()->index();
                $table->unsignedBigInteger('room_id')->nullable()->index();
                $table->timestamps();

                $table->unique(['booking_id', 'stay_date'], 'res_nights_booking_date_unique');
                $table->unique(['room_id', 'stay_date'], 'res_nights_room_date_unique');
                $table->index(['tenant_id', 'room_type_id', 'stay_date'], 'res_nights_tenant_type_date_idx');
            });
        }

        if (!Schema::hasTable('overbooking_buffers')) {
            Schema::create('overbooking_buffers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('segment', 50); // direct | ota | corporate
                $table->unsignedTinyInteger('dow'); // 0 (Sun) - 6 (Sat)
                $table->decimal('buffer_pct', 5, 2)->default(0.00);
                $table->timestamps();

                $table->unique(['tenant_id', 'segment', 'dow'], 'overbooking_tenant_seg_dow_unique');
            });
        }

        if (!Schema::hasTable('walk_logs')) {
            Schema::create('walk_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('booking_id')->unique();
                $table->string('relocated_to', 180);
                $table->decimal('cost', 12, 2)->default(0.00);
                $table->string('authorised_by', 120);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('revpar_daily_snapshots')) {
            Schema::create('revpar_daily_snapshots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('room_type_id')->index();
                $table->date('stay_date');
                $table->unsignedInteger('allotment')->default(0);
                $table->unsignedInteger('sold')->default(0);
                $table->decimal('room_revenue', 14, 2)->default(0.00);
                $table->decimal('revpar', 12, 2)->default(0.00);
                $table->decimal('occupancy_pct', 6, 2)->default(0.00);
                $table->timestamp('refreshed_at')->useCurrent();
                $table->timestamps();

                $table->unique(['tenant_id', 'room_type_id', 'stay_date'], 'revpar_snapshot_unique');
            });
        }

        if (Schema::hasTable('rooms')) {
            Schema::table('rooms', function (Blueprint $table) {
                if (!Schema::hasColumn('rooms', 'hk_status')) {
                    $table->string('hk_status', 20)->default('dirty')->after('status'); // dirty | clean | inspected
                }
                if (!Schema::hasColumn('rooms', 'ooo_reason')) {
                    $table->string('ooo_reason', 255)->nullable()->after('hk_status');
                }
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (!Schema::hasColumn('bookings', 'room_type_id')) {
                    $table->unsignedBigInteger('room_type_id')->nullable()->index()->after('room_id');
                }
                if (!Schema::hasColumn('bookings', 'rate_plan_id')) {
                    $table->unsignedBigInteger('rate_plan_id')->nullable()->index()->after('room_type_id');
                }
                if (!Schema::hasColumn('bookings', 'guarantee')) {
                    $table->string('guarantee', 30)->default('card')->after('status'); // card | deposit | direct_bill
                }
                if (!Schema::hasColumn('bookings', 'channel')) {
                    $table->string('channel', 50)->default('direct')->after('guarantee');
                }
            });

            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("ALTER TABLE bookings MODIFY status VARCHAR(30) NOT NULL DEFAULT 'confirmed'");
            } else {
                Schema::table('bookings', function (Blueprint $table) {
                    $table->string('status', 30)->default('confirmed')->change();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                foreach (['channel', 'guarantee', 'rate_plan_id', 'room_type_id'] as $col) {
                    if (Schema::hasColumn('bookings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('rooms')) {
            Schema::table('rooms', function (Blueprint $table) {
                foreach (['ooo_reason', 'hk_status'] as $col) {
                    if (Schema::hasColumn('rooms', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('revpar_daily_snapshots');
        Schema::dropIfExists('walk_logs');
        Schema::dropIfExists('overbooking_buffers');
        Schema::dropIfExists('reservation_nights');
        Schema::dropIfExists('rate_calendar');
        Schema::dropIfExists('rate_plans');
        Schema::dropIfExists('cancellation_policies');
    }
};
