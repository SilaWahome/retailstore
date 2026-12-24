<?php

namespace App\Models;

use App\Traits\HasTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use HasTenant;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'premise_branch_id',
        'user_id',
        'fingerprint_template_id',
        'date',
        'check_in',
        'check_out',
        'status',
        'clock_in_method',
        'clock_out_method',
        'shift_started_at',
        'premise_verified_at',
        'clock_in_lat',
        'clock_in_lng',
        'clock_in_distance_m',
        'clock_in_within_geofence',
        'clock_out_lat',
        'clock_out_lng',
        'clock_out_distance_m',
        'clock_out_within_geofence',
        'hours_worked',
    ];

    protected $casts = [
        'shift_started_at' => 'datetime',
        'premise_verified_at' => 'datetime',
        'clock_in_within_geofence' => 'boolean',
        'clock_out_within_geofence' => 'boolean',
        'hours_worked' => 'float',
    ];

    public function fingerprintTemplate()
    {
        return $this->belongsTo(FingerprintTemplate::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function officeOpenTime(?int $tenantId = null): string
    {
        $tenant = $tenantId ? Tenant::find($tenantId) : auth()->user()?->tenant;
        if ($tenant && !empty($tenant->opening_time)) {
            return substr((string) $tenant->opening_time, 0, 5);
        }

        return (string) config('attendance.office_open', '07:00');
    }

    public static function officeCloseTime(?int $tenantId = null): string
    {
        $tenant = $tenantId ? Tenant::find($tenantId) : auth()->user()?->tenant;
        if ($tenant && !empty($tenant->closing_time)) {
            return substr((string) $tenant->closing_time, 0, 5);
        }

        return (string) config('attendance.office_close', '21:00');
    }

    public static function officeHoursLabel(?int $tenantId = null): string
    {
        $tz = (string) config('app.timezone', 'Africa/Kampala');
        $open = Carbon::createFromFormat('H:i', substr(self::officeOpenTime($tenantId), 0, 5), $tz)->format('g:i A');
        $close = Carbon::createFromFormat('H:i', substr(self::officeCloseTime($tenantId), 0, 5), $tz)->format('g:i A');

        return "{$open} – {$close} EAT";
    }

    public static function resolveCheckInStatus(Carbon $checkedInAt): string
    {
        $openTime = self::officeOpenTime();
        $openTimeFull = strlen($openTime) === 5 ? $openTime . ':00' : $openTime;
        $graceMinutes = max(0, (int) config('attendance.late_grace_minutes', 0));

        $cutoff = Carbon::parse($checkedInAt->toDateString() . ' ' . $openTimeFull, $checkedInAt->getTimezone())
            ->addMinutes($graceMinutes);

        return $checkedInAt->gt($cutoff) ? 'late' : 'present';
    }

    public static function autoCloseOpenShifts(?int $tenantId = null, ?Carbon $now = null): int
    {
        $now = $now ? $now->copy() : Carbon::now();
        $today = $now->toDateString();
        $closeTime = self::officeCloseTime();
        $closeTimeFull = strlen($closeTime) === 5 ? $closeTime . ':00' : $closeTime;
        $todayCloseAt = Carbon::parse($today . ' ' . $closeTimeFull, $now->getTimezone());

        $query = self::withoutGlobalScopes()
            ->whereNotNull('check_in')
            ->whereNull('check_out');

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $query->where(function ($q) use ($today, $now, $todayCloseAt) {
            $q->where('date', '<', $today);
            if ($now->gte($todayCloseAt)) {
                $q->orWhere('date', $today);
            }
        });

        $closedCount = 0;
        foreach ($query->get() as $att) {
            $checkInAt = Carbon::parse($att->date . ' ' . $att->check_in, $now->getTimezone());
            $shiftCloseAt = Carbon::parse($att->date . ' ' . $closeTimeFull, $now->getTimezone());

            if ($att->date === $today && $checkInAt->gt($shiftCloseAt)) {
                continue;
            }

            $effectiveCloseAt = $checkInAt->gt($shiftCloseAt) ? $checkInAt : $shiftCloseAt;
            $hoursWorked = round(max(0, $checkInAt->diffInMinutes($effectiveCloseAt)) / 60, 2);

            $att->update([
                'check_out' => $effectiveCloseAt->format('H:i:s'),
                'clock_out_method' => 'auto_close',
                'hours_worked' => $hoursWorked,
            ]);
            $closedCount++;
        }

        return $closedCount;
    }

    /**
     * Compute overtime hours for an attendance record, factoring in declared public holidays
     * and hours worked beyond standard office hours.
     *
     * @return array{hours_worked: float, overtime_hours: float, is_public_holiday: bool, holiday_name: ?string, multiplier: float}
     */
    public static function calculateOvertimeBreakdown(self $att, ?\Illuminate\Support\Collection $holidaysByDate = null): array
    {
        $hours = $att->hours_worked !== null ? (float) $att->hours_worked : 0.0;
        if ($hours <= 0 && $att->check_in && $att->check_out) {
            $inAt = Carbon::parse($att->date . ' ' . $att->check_in);
            $outAt = Carbon::parse($att->date . ' ' . $att->check_out);
            $hours = round(max(0, $inAt->diffInMinutes($outAt)) / 60, 2);
        }

        $dateStr = $att->date instanceof Carbon ? $att->date->toDateString() : (string) $att->date;

        $holiday = $holidaysByDate
            ? $holidaysByDate->get($dateStr)
            : PublicHoliday::withoutGlobalScopes()
                ->where('tenant_id', $att->tenant_id)
                ->whereDate('holiday_date', $dateStr)
                ->first();

        if ($holiday) {
            $mult = max(1.0, (float) $holiday->overtime_multiplier);
            return [
                'hours_worked' => round($hours, 2),
                'overtime_hours' => round($hours * $mult, 2),
                'is_public_holiday' => true,
                'holiday_name' => $holiday->name,
                'multiplier' => $mult,
            ];
        }

        $open = self::officeOpenTime($att->tenant_id);
        $close = self::officeCloseTime($att->tenant_id);
        $openAt = Carbon::parse($dateStr . ' ' . (strlen($open) === 5 ? $open . ':00' : $open));
        $closeAt = Carbon::parse($dateStr . ' ' . (strlen($close) === 5 ? $close . ':00' : $close));
        $standardShiftHours = max(1.0, round($openAt->diffInMinutes($closeAt) / 60, 2));

        $extraHours = max(0.0, round($hours - $standardShiftHours, 2));

        return [
            'hours_worked' => round($hours, 2),
            'overtime_hours' => $extraHours,
            'is_public_holiday' => false,
            'holiday_name' => null,
            'multiplier' => 1.0,
        ];
    }
}
