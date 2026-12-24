<?php

namespace App\Support;

use App\Models\EmployeePayrollProfile;
use App\Models\FingerprintTemplate;
use App\Models\RestaurantOrder;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ServerAttribution
{
    public static function resolveUserId(?int $tenantId, ?string $servedByName): ?int
    {
        $trimmed = trim((string) $servedByName);
        if (!$tenantId || $trimmed === '') {
            return null;
        }

        $lower = mb_strtolower($trimmed);

        $users = User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('role', '!=', 'superadmin')
            ->get(['id', 'name']);

        foreach ($users as $user) {
            if (mb_strtolower(trim((string) $user->name)) === $lower) {
                return (int) $user->id;
            }
        }

        $templates = FingerprintTemplate::where('tenant_id', $tenantId)
            ->where('is_revoked', false)
            ->whereNotNull('user_id')
            ->get(['user_id', 'person_name']);

        foreach ($templates as $tpl) {
            if (mb_strtolower(trim((string) $tpl->person_name)) === $lower) {
                return (int) $tpl->user_id;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function userAliases(int $tenantId, User $user): array
    {
        $aliases = [];
        $base = mb_strtolower(trim((string) $user->name));
        if ($base !== '') {
            $aliases[] = $base;
        }

        $tplNames = FingerprintTemplate::where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->where('is_revoked', false)
            ->pluck('person_name');

        foreach ($tplNames as $name) {
            $norm = mb_strtolower(trim((string) $name));
            if ($norm !== '') {
                $aliases[] = $norm;
            }
        }

        return array_values(array_unique($aliases));
    }

    /**
     * Filter a sales query so a ticket belongs to the waitress/server named in
     * `served_by_user_id` / `served_by_name`, falling back to `user_id` only
     * when no waitress was specified on the ticket.
     *
     * @param  Builder|QueryBuilder  $query
     * @return Builder|QueryBuilder
     */
    public static function applyUserAttributionFilter($query, int $tenantId, User $user, string $table = 'sales')
    {
        $aliases = self::userAliases($tenantId, $user);

        return $query->where(function ($q) use ($table, $user, $aliases) {
            $q->where("{$table}.served_by_user_id", $user->id);

            if (!empty($aliases)) {
                $placeholders = implode(', ', array_fill(0, count($aliases), '?'));
                $q->orWhere(function ($sub) use ($table, $aliases, $placeholders) {
                    $sub->whereNull("{$table}.served_by_user_id")
                        ->whereRaw("LOWER(TRIM(COALESCE({$table}.served_by_name, ''))) IN ({$placeholders})", $aliases);
                });
            }

            $q->orWhere(function ($sub) use ($table, $user) {
                $sub->whereNull("{$table}.served_by_user_id")
                    ->where(function ($emptyName) use ($table) {
                        $emptyName->whereNull("{$table}.served_by_name")
                            ->orWhereRaw("TRIM({$table}.served_by_name) = ''");
                    })
                    ->where("{$table}.user_id", $user->id);
            });
        });
    }

    /**
     * Filter a sales query by an arbitrary server/waitress name (whether they
     * have a login account or are a floor-only waitress).
     *
     * @param  Builder|QueryBuilder  $query
     * @return Builder|QueryBuilder
     */
    public static function applyServedByFilter($query, int $tenantId, ?string $servedByName, string $table = 'sales')
    {
        $trimmed = trim((string) $servedByName);
        if ($trimmed === '') {
            return $query;
        }

        $lower = mb_strtolower($trimmed);
        $matchedUserId = self::resolveUserId($tenantId, $trimmed);
        $matchedUser = $matchedUserId
            ? User::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($matchedUserId)
            : null;

        if ($matchedUser) {
            return $query->where(function ($q) use ($tenantId, $matchedUser, $table, $lower) {
                self::applyUserAttributionFilter($q, $tenantId, $matchedUser, $table);
                $q->orWhereRaw("LOWER(TRIM(COALESCE({$table}.served_by_name, ''))) = ?", [$lower]);
            });
        }

        return $query->whereRaw("LOWER(TRIM(COALESCE({$table}.served_by_name, ''))) = ?", [$lower]);
    }

    public static function salesQueryForUser(int $tenantId, User $user, ?Carbon $start = null, ?Carbon $end = null): Builder
    {
        $query = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('payment_status')
                    ->orWhere('payment_status', '!=', 'cancelled');
            });

        if ($start && $end) {
            $query->whereBetween('created_at', [$start, $end]);
        }

        self::applyUserAttributionFilter($query, $tenantId, $user, 'sales');

        return $query;
    }

    /**
     * Collect all server/waitress names across staff users, fingerprints,
     * historical sales, and restaurant orders.
     *
     * @return list<string>
     */
    public static function allServerNamesForTenant(?int $tenantId): array
    {
        if (!$tenantId) {
            return [];
        }

        $baseNames = User::tenantServerNames($tenantId);

        $saleNames = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereNotNull('served_by_name')
            ->pluck('served_by_name');

        $orderNames = RestaurantOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('served_by_name')
            ->pluck('served_by_name');

        $seen = [];
        foreach (collect($baseNames)->merge($saleNames)->merge($orderNames) as $raw) {
            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                continue;
            }
            $key = mb_strtolower($trimmed);
            if (!isset($seen[$key])) {
                $seen[$key] = $trimmed;
            }
        }

        $names = array_values($seen);
        natcasesort($names);

        return array_values($names);
    }

    /**
     * Aggregate ticket counts, revenue, and earned commission per effective
     * ticket owner (both system users and floor-only waitresses).
     */
    public static function staffPerformanceSummary(
        int $tenantId,
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?string $servedByFilter = null,
        ?int $sellerIdFilter = null
    ): Collection {
        $query = Sale::withoutGlobalScopes()
            ->with(['user', 'servedByUser'])
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('payment_status')
                    ->orWhere('payment_status', '!=', 'cancelled');
            });

        if ($start && $end) {
            $query->whereBetween('created_at', [$start, $end]);
        }

        if ($sellerIdFilter) {
            $filterUser = User::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($sellerIdFilter);
            if ($filterUser) {
                self::applyUserAttributionFilter($query, $tenantId, $filterUser, 'sales');
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($servedByFilter !== null && trim($servedByFilter) !== '') {
            self::applyServedByFilter($query, $tenantId, $servedByFilter, 'sales');
        }

        $sales = $query->get();

        $usersById = User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('role', '!=', 'superadmin')
            ->get()
            ->keyBy('id');

        $profilesByUserId = EmployeePayrollProfile::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('user_id');

        $nameToUserId = [];
        foreach ($usersById as $usr) {
            $k = mb_strtolower(trim((string) $usr->name));
            if ($k !== '' && !isset($nameToUserId[$k])) {
                $nameToUserId[$k] = (int) $usr->id;
            }
        }

        $templates = FingerprintTemplate::where('tenant_id', $tenantId)
            ->where('is_revoked', false)
            ->whereNotNull('user_id')
            ->get(['user_id', 'person_name']);
        foreach ($templates as $tpl) {
            $k = mb_strtolower(trim((string) $tpl->person_name));
            if ($k !== '' && !isset($nameToUserId[$k]) && isset($usersById[$tpl->user_id])) {
                $nameToUserId[$k] = (int) $tpl->user_id;
            }
        }

        $buckets = [];
        foreach ($sales as $sale) {
            $servedName = trim((string) $sale->served_by_name);
            $ownerUserId = $sale->served_by_user_id ? (int) $sale->served_by_user_id : null;

            if (!$ownerUserId && $servedName !== '') {
                $ownerUserId = $nameToUserId[mb_strtolower($servedName)] ?? null;
            }
            if (!$ownerUserId && $servedName === '' && $sale->user_id) {
                $ownerUserId = (int) $sale->user_id;
            }

            if ($ownerUserId && isset($usersById[$ownerUserId])) {
                $ownerUser = $usersById[$ownerUserId];
                $bucketKey = 'user:' . $ownerUserId;
                $displayName = $ownerUser->name;
                $role = $ownerUser->role;
                $profile = $profilesByUserId->get($ownerUserId);
                $commRate = $profile
                    ? (float) $profile->commission_rate_percent
                    : 0.0;
            } else {
                $fallbackName = $servedName !== '' ? $servedName : ($sale->user?->name ?? 'Unassigned');
                $bucketKey = 'name:' . mb_strtolower($fallbackName);
                $displayName = $fallbackName;
                $role = 'waitress';
                $ownerUserId = null;
                $commRate = 0.0;
            }

            if (!isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'user_id' => $ownerUserId,
                    'staff_name' => $displayName,
                    'staff_role' => $role,
                    'sales_count' => 0,
                    'total_revenue' => 0.0,
                    'commission_rate' => $commRate,
                    'commission_earned' => 0.0,
                ];
            }

            $buckets[$bucketKey]['sales_count']++;
            $buckets[$bucketKey]['total_revenue'] += (float) $sale->total;
        }

        $tenant = Tenant::find($tenantId);
        $minCommSales = $tenant ? $tenant->effectiveMinCommissionSales() : Tenant::DEFAULT_MIN_COMMISSION_SALES;

        return collect($buckets)
            ->map(function (array $row) use ($minCommSales) {
                $row['total_revenue'] = round($row['total_revenue'], 2);
                $row['qualifies_for_commission'] = $row['total_revenue'] >= $minCommSales;
                $row['min_commission_sales'] = $minCommSales;
                $row['commission_earned'] = $row['qualifies_for_commission']
                    ? round($row['total_revenue'] * ($row['commission_rate'] / 100), 2)
                    : 0.0;
                return (object) $row;
            })
            ->sortByDesc('total_revenue')
            ->values();
    }
}
