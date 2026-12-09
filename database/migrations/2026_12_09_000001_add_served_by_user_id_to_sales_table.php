<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sales', 'served_by_user_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->foreignId('served_by_user_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('users')
                    ->nullOnDelete();
                $table->index(['tenant_id', 'served_by_user_id'], 'sales_tenant_served_by_user_idx');
            });
        }

        // Backfill existing sales where served_by_name matches a tenant user or active fingerprint user
        $pendingRows = DB::table('sales')
            ->whereNull('served_by_user_id')
            ->whereNotNull('served_by_name')
            ->select(['id', 'tenant_id', 'served_by_name'])
            ->get();

        if ($pendingRows->isEmpty()) {
            return;
        }

        $usersByTenant = DB::table('users')
            ->where('role', '!=', 'superadmin')
            ->whereNotNull('tenant_id')
            ->select(['id', 'tenant_id', 'name'])
            ->get()
            ->groupBy('tenant_id');

        $templatesByTenant = DB::table('fingerprint_templates')
            ->where('is_revoked', false)
            ->whereNotNull('tenant_id')
            ->whereNotNull('user_id')
            ->select(['user_id', 'tenant_id', 'person_name'])
            ->get()
            ->groupBy('tenant_id');

        $lookup = [];
        foreach ($usersByTenant as $tId => $rows) {
            foreach ($rows as $row) {
                $key = mb_strtolower(trim((string) $row->name));
                if ($key !== '' && !isset($lookup[$tId][$key])) {
                    $lookup[$tId][$key] = (int) $row->id;
                }
            }
        }
        foreach ($templatesByTenant as $tId => $rows) {
            foreach ($rows as $row) {
                $key = mb_strtolower(trim((string) $row->person_name));
                if ($key !== '' && !isset($lookup[$tId][$key])) {
                    $lookup[$tId][$key] = (int) $row->user_id;
                }
            }
        }

        foreach ($pendingRows as $sale) {
            $key = mb_strtolower(trim((string) $sale->served_by_name));
            if ($key === '') {
                continue;
            }
            $matchedUserId = $lookup[$sale->tenant_id][$key] ?? null;
            if ($matchedUserId) {
                DB::table('sales')
                    ->where('id', $sale->id)
                    ->update(['served_by_user_id' => $matchedUserId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'served_by_user_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropForeign(['served_by_user_id']);
                $table->dropIndex('sales_tenant_served_by_user_idx');
                $table->dropColumn('served_by_user_id');
            });
        }
    }
};
