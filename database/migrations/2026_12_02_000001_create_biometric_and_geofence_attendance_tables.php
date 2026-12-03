<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (!Schema::hasColumn('branches', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('phone');
            }
            if (!Schema::hasColumn('branches', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('branches', 'geofence_radius_meters')) {
                $table->unsignedInteger('geofence_radius_meters')->default(100)->after('longitude');
            }
            if (!Schema::hasColumn('branches', 'qr_token')) {
                $table->string('qr_token', 64)->nullable()->unique()->after('geofence_radius_meters');
            }
        });

        if (!Schema::hasTable('fingerprint_templates')) {
            Schema::create('fingerprint_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('person_name', 150);
                $table->longText('template_base64');
                $table->string('hash_sha256', 128)->nullable();
                $table->boolean('is_revoked')->default(false);
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'is_revoked']);
            });
        }

        Schema::table('attendances', function (Blueprint $table) {
            if (!Schema::hasColumn('attendances', 'fingerprint_template_id')) {
                $table->foreignId('fingerprint_template_id')->nullable()->after('user_id')->constrained('fingerprint_templates')->nullOnDelete();
            }
            if (!Schema::hasColumn('attendances', 'clock_in_method')) {
                $table->string('clock_in_method', 30)->nullable()->after('status');
            }
            if (!Schema::hasColumn('attendances', 'clock_out_method')) {
                $table->string('clock_out_method', 30)->nullable()->after('clock_in_method');
            }
            if (!Schema::hasColumn('attendances', 'shift_started_at')) {
                $table->timestamp('shift_started_at')->nullable()->after('clock_out_method');
            }
            if (!Schema::hasColumn('attendances', 'clock_in_lat')) {
                $table->decimal('clock_in_lat', 10, 7)->nullable()->after('shift_started_at');
            }
            if (!Schema::hasColumn('attendances', 'clock_in_lng')) {
                $table->decimal('clock_in_lng', 10, 7)->nullable()->after('clock_in_lat');
            }
            if (!Schema::hasColumn('attendances', 'clock_in_distance_m')) {
                $table->unsignedInteger('clock_in_distance_m')->nullable()->after('clock_in_lng');
            }
            if (!Schema::hasColumn('attendances', 'clock_in_within_geofence')) {
                $table->boolean('clock_in_within_geofence')->nullable()->after('clock_in_distance_m');
            }
            if (!Schema::hasColumn('attendances', 'clock_out_lat')) {
                $table->decimal('clock_out_lat', 10, 7)->nullable()->after('clock_in_within_geofence');
            }
            if (!Schema::hasColumn('attendances', 'clock_out_lng')) {
                $table->decimal('clock_out_lng', 10, 7)->nullable()->after('clock_out_lat');
            }
            if (!Schema::hasColumn('attendances', 'clock_out_distance_m')) {
                $table->unsignedInteger('clock_out_distance_m')->nullable()->after('clock_out_lng');
            }
            if (!Schema::hasColumn('attendances', 'clock_out_within_geofence')) {
                $table->boolean('clock_out_within_geofence')->nullable()->after('clock_out_distance_m');
            }
            if (!Schema::hasColumn('attendances', 'hours_worked')) {
                $table->decimal('hours_worked', 6, 2)->nullable()->after('clock_out_within_geofence');
            }
        });

        if (!Schema::hasTable('attendance_scan_logs')) {
            Schema::create('attendance_scan_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action', 40);
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->unsignedInteger('distance_meters')->nullable();
                $table->boolean('within_geofence')->default(false);
                $table->string('ip_address', 45)->nullable();
                $table->string('notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_scan_logs');

        Schema::table('attendances', function (Blueprint $table) {
            $cols = [
                'fingerprint_template_id', 'clock_in_method', 'clock_out_method', 'shift_started_at',
                'clock_in_lat', 'clock_in_lng', 'clock_in_distance_m', 'clock_in_within_geofence',
                'clock_out_lat', 'clock_out_lng', 'clock_out_distance_m', 'clock_out_within_geofence',
                'hours_worked',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('attendances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('fingerprint_templates');

        Schema::table('branches', function (Blueprint $table) {
            foreach (['latitude', 'longitude', 'geofence_radius_meters', 'qr_token'] as $col) {
                if (Schema::hasColumn('branches', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
