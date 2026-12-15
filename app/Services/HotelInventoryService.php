<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CancellationPolicy;
use App\Models\OverbookingBuffer;
use App\Models\RateCalendar;
use App\Models\RatePlan;
use App\Models\ReservationNight;
use App\Models\RevparDailySnapshot;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HotelInventoryService
{
    public const ACTIVE_BOOKING_STATUSES = ['held', 'confirmed', 'checked_in'];

    public function ensureDefaultRatePlan(int $tenantId, RoomType $roomType): RatePlan
    {
        $existing = RatePlan::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('room_type_id', $roomType->id)
            ->orderBy('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $policy = CancellationPolicy::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->first();

        if (!$policy) {
            $policy = CancellationPolicy::create([
                'tenant_id' => $tenantId,
                'name' => 'Standard Flexible (24h)',
                'deadline_hrs' => 24,
                'penalty_pct' => 100.00,
            ]);
        }

        return RatePlan::create([
            'tenant_id' => $tenantId,
            'room_type_id' => $roomType->id,
            'policy_id' => $policy->id,
            'name' => 'Standard Flexible',
            'refundable' => true,
        ]);
    }

    /**
     * Phase 3: Idempotent backfill of existing active bookings into reservation_nights,
     * with night-count and negative-availability guards.
     *
     * @return array{
     *     bookings_processed: int,
     *     nights_inserted: int,
     *     night_count_mismatches: array<int, array<string, mixed>>,
     *     negative_availability_dates: array<int, array<string, mixed>>
     * }
     */
    public function backfillReservationNights(?int $tenantId = null): array
    {
        $bookingsProcessed = 0;
        $nightsInserted = 0;
        $mismatches = [];

        $query = Booking::withoutGlobalScopes()
            ->with('room')
            ->whereIn('status', self::ACTIVE_BOOKING_STATUSES);

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $query->orderBy('id')->chunk(100, function ($bookings) use (&$bookingsProcessed, &$nightsInserted, &$mismatches) {
            foreach ($bookings as $booking) {
                $checkIn = Carbon::parse($booking->check_in_date)->startOfDay();
                $checkOut = Carbon::parse($booking->check_out_date)->startOfDay();
                $expectedNights = (int) round($checkIn->diffInDays($checkOut, false));
                if ($expectedNights <= 0) {
                    $mismatches[] = [
                        'booking_id' => $booking->id,
                        'reason' => 'departure <= arrival',
                    ];
                    continue;
                }

                $roomTypeId = $booking->room_type_id ?: $booking->room?->room_type_id;
                if (!$roomTypeId) {
                    $mismatches[] = [
                        'booking_id' => $booking->id,
                        'reason' => 'missing room_type_id',
                    ];
                    continue;
                }

                $roomType = RoomType::withoutGlobalScopes()->find($roomTypeId);
                if (!$roomType) {
                    continue;
                }

                $ratePlanId = $booking->rate_plan_id ?: $this->ensureDefaultRatePlan((int) $booking->tenant_id, $roomType)->id;

                if (!$booking->room_type_id || !$booking->rate_plan_id) {
                    $booking->update([
                        'room_type_id' => $roomTypeId,
                        'rate_plan_id' => $ratePlanId,
                    ]);
                }

                $bookingsProcessed++;
                $period = CarbonPeriod::create($checkIn, $checkOut->copy()->subDay());
                foreach ($period as $date) {
                    $stayDate = $date->toDateString();
                    $exists = ReservationNight::withoutGlobalScopes()
                        ->where('booking_id', $booking->id)
                        ->whereDate('stay_date', $stayDate)
                        ->exists();

                    if (!$exists) {
                        ReservationNight::create([
                            'tenant_id' => $booking->tenant_id,
                            'booking_id' => $booking->id,
                            'stay_date' => $stayDate,
                            'room_type_id' => $roomTypeId,
                            'rate_plan_id' => $ratePlanId,
                            'room_id' => $booking->room_id,
                        ]);
                        $nightsInserted++;
                    }
                }

                $actualNights = ReservationNight::withoutGlobalScopes()
                    ->where('booking_id', $booking->id)
                    ->count();

                if ($actualNights !== $expectedNights) {
                    $mismatches[] = [
                        'booking_id' => $booking->id,
                        'expected_nights' => $expectedNights,
                        'actual_nights' => $actualNights,
                    ];
                }
            }
        });

        // Guard: Negative availability check across all backfilled nights
        $negativeDates = [];
        $tenantsToCheck = $tenantId !== null
            ? [$tenantId]
            : RoomType::withoutGlobalScopes()->distinct()->pluck('tenant_id')->all();

        foreach ($tenantsToCheck as $tId) {
            $allotments = Room::withoutGlobalScopes()
                ->where('tenant_id', $tId)
                ->whereNull('ooo_reason')
                ->selectRaw('room_type_id, COUNT(*) as allotment')
                ->groupBy('room_type_id')
                ->pluck('allotment', 'room_type_id');

            $soldRows = ReservationNight::withoutGlobalScopes()
                ->join('bookings', 'bookings.id', '=', 'reservation_nights.booking_id')
                ->where('reservation_nights.tenant_id', $tId)
                ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
                ->selectRaw('reservation_nights.room_type_id, reservation_nights.stay_date, COUNT(*) as sold')
                ->groupBy('reservation_nights.room_type_id', 'reservation_nights.stay_date')
                ->get();

            foreach ($soldRows as $row) {
                $allot = (int) ($allotments[$row->room_type_id] ?? 0);
                if ((int) $row->sold > $allot) {
                    $negativeDates[] = [
                        'tenant_id' => $tId,
                        'room_type_id' => (int) $row->room_type_id,
                        'stay_date' => (string) $row->stay_date,
                        'allotment' => $allot,
                        'sold' => (int) $row->sold,
                    ];
                }
            }
        }

        return [
            'bookings_processed' => $bookingsProcessed,
            'nights_inserted' => $nightsInserted,
            'night_count_mismatches' => $mismatches,
            'negative_availability_dates' => $negativeDates,
        ];
    }

    /**
     * Dated availability calendar projection (allotment vs sold per room_type + stay_date).
     */
    public function availabilityForRange(int $tenantId, Carbon $start, Carbon $end, ?int $roomTypeId = null): array
    {
        $roomTypesQ = RoomType::withoutGlobalScopes()->where('tenant_id', $tenantId)->orderBy('name');
        if ($roomTypeId) {
            $roomTypesQ->where('id', $roomTypeId);
        }
        $roomTypes = $roomTypesQ->get();

        $roomsByType = Room::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get()
            ->groupBy('room_type_id');

        $useView = (bool) config('hotel.use_availability_view', true);
        $soldCounts = [];

        if ($useView) {
            $rows = ReservationNight::withoutGlobalScopes()
                ->join('bookings', 'bookings.id', '=', 'reservation_nights.booking_id')
                ->where('reservation_nights.tenant_id', $tenantId)
                ->whereDate('reservation_nights.stay_date', '>=', $start->toDateString())
                ->whereDate('reservation_nights.stay_date', '<=', $end->toDateString())
                ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
                ->selectRaw('reservation_nights.room_type_id, DATE(reservation_nights.stay_date) as stay_date, COUNT(*) as sold')
                ->groupBy('reservation_nights.room_type_id', 'stay_date')
                ->get();

            foreach ($rows as $r) {
                $soldCounts[$r->room_type_id . ':' . Carbon::parse($r->stay_date)->toDateString()] = (int) $r->sold;
            }
        } else {
            $legacyBookings = Booking::withoutGlobalScopes()
                ->with('room')
                ->where('tenant_id', $tenantId)
                ->whereIn('status', self::ACTIVE_BOOKING_STATUSES)
                ->whereDate('check_in_date', '<=', $end->toDateString())
                ->whereDate('check_out_date', '>', $start->toDateString())
                ->get();

            foreach ($legacyBookings as $b) {
                $rtId = $b->room_type_id ?: $b->room?->room_type_id;
                if (!$rtId) {
                    continue;
                }
                $pStart = Carbon::parse($b->check_in_date)->max($start);
                $pEnd = Carbon::parse($b->check_out_date)->subDay()->min($end);
                if ($pStart->gt($pEnd)) {
                    continue;
                }
                foreach (CarbonPeriod::create($pStart, $pEnd) as $d) {
                    $key = $rtId . ':' . $d->toDateString();
                    $soldCounts[$key] = ($soldCounts[$key] ?? 0) + 1;
                }
            }
        }

        $calendars = RateCalendar::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereDate('stay_date', '>=', $start->toDateString())
            ->whereDate('stay_date', '<=', $end->toDateString())
            ->get()
            ->groupBy(fn ($c) => $c->room_type_id . ':' . Carbon::parse($c->stay_date)->toDateString());

        $period = CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay());
        $matrix = [];

        foreach ($roomTypes as $rt) {
            $typeRooms = $roomsByType->get($rt->id, collect());
            $allotment = $typeRooms->whereNull('ooo_reason')->count();
            $oooCount = $typeRooms->whereNotNull('ooo_reason')->count();

            $days = [];
            foreach ($period as $d) {
                $dateStr = $d->toDateString();
                $key = $rt->id . ':' . $dateStr;
                $sold = $soldCounts[$key] ?? 0;
                $fences = $calendars->get($key, collect());
                $defaultPrice = $fences->first()?->price ?? (float) $rt->base_price_ugx;
                $closed = $fences->isNotEmpty() && $fences->every(fn ($f) => (bool) $f->closed);

                $days[] = [
                    'stay_date' => $dateStr,
                    'allotment' => $allotment,
                    'ooo_count' => $oooCount,
                    'sold' => $sold,
                    'remaining' => $allotment - $sold,
                    'price' => (float) $defaultPrice,
                    'closed' => $closed,
                    'occupancy_pct' => $allotment > 0 ? round(($sold / $allotment) * 100, 1) : 0.0,
                ];
            }

            $matrix[] = [
                'room_type_id' => $rt->id,
                'room_type_name' => $rt->name,
                'base_price_ugx' => (float) $rt->base_price_ugx,
                'allotment' => $allotment,
                'ooo_count' => $oooCount,
                'days' => $days,
            ];
        }

        return $matrix;
    }

    /**
     * Phase 4 Cutover Gate: Compare legacy bookings overlap counts vs reservation_nights counts.
     */
    public function diffAvailability(int $tenantId, Carbon $start, Carbon $end): array
    {
        $divergences = [];
        $roomTypes = RoomType::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();

        $newRows = ReservationNight::withoutGlobalScopes()
            ->join('bookings', 'bookings.id', '=', 'reservation_nights.booking_id')
            ->where('reservation_nights.tenant_id', $tenantId)
            ->whereDate('reservation_nights.stay_date', '>=', $start->toDateString())
            ->whereDate('reservation_nights.stay_date', '<=', $end->toDateString())
            ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
            ->selectRaw('reservation_nights.room_type_id, DATE(reservation_nights.stay_date) as stay_date, COUNT(*) as sold')
            ->groupBy('reservation_nights.room_type_id', 'stay_date')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->room_type_id . ':' . Carbon::parse($r->stay_date)->toDateString() => (int) $r->sold]);

        $legacyBookings = Booking::withoutGlobalScopes()
            ->with('room')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', self::ACTIVE_BOOKING_STATUSES)
            ->whereDate('check_in_date', '<=', $end->toDateString())
            ->whereDate('check_out_date', '>', $start->toDateString())
            ->get();

        $oldCounts = [];
        foreach ($legacyBookings as $b) {
            $rtId = $b->room_type_id ?: $b->room?->room_type_id;
            if (!$rtId) {
                continue;
            }
            $pStart = Carbon::parse($b->check_in_date)->max($start);
            $pEnd = Carbon::parse($b->check_out_date)->subDay()->min($end);
            if ($pStart->gt($pEnd)) {
                continue;
            }
            foreach (CarbonPeriod::create($pStart, $pEnd) as $d) {
                $k = $rtId . ':' . $d->toDateString();
                $oldCounts[$k] = ($oldCounts[$k] ?? 0) + 1;
            }
        }

        foreach ($roomTypes as $rt) {
            foreach (CarbonPeriod::create($start, $end) as $d) {
                $k = $rt->id . ':' . $d->toDateString();
                $old = $oldCounts[$k] ?? 0;
                $new = $newRows[$k] ?? 0;
                if ($old !== $new) {
                    $divergences[] = [
                        'room_type_id' => $rt->id,
                        'stay_date' => $d->toDateString(),
                        'legacy_sold' => $old,
                        'nights_sold' => $new,
                    ];
                }
            }
        }

        return $divergences;
    }

    /**
     * Phase 4 Double-Sell-Proof Booking Transaction:
     * Locks room_type FOR UPDATE, validates rate fences & dated availability, creates booking + reservation_nights.
     */
    public function createBookingWithLock(int $tenantId, array $data): Booking
    {
        return DB::transaction(function () use ($tenantId, $data) {
            $room = null;
            if (!empty($data['room_id'])) {
                $room = Room::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $data['room_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($room->ooo_reason !== null) {
                    throw ValidationException::withMessages([
                        'room_id' => "Room {$room->room_number} is Out of Order ({$room->ooo_reason}).",
                    ]);
                }
                $roomTypeId = (int) $room->room_type_id;
            } else {
                $roomTypeId = (int) ($data['room_type_id'] ?? 0);
            }

            $roomType = RoomType::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $roomTypeId)
                ->lockForUpdate()
                ->firstOrFail();

            $checkIn = Carbon::parse($data['check_in_date'])->startOfDay();
            $checkOut = Carbon::parse($data['check_out_date'])->startOfDay();
            $los = $checkIn->diffInDays($checkOut, false);
            if ($los <= 0) {
                throw ValidationException::withMessages([
                    'check_out_date' => 'Check-out date must be after check-in date.',
                ]);
            }

            $ratePlanId = !empty($data['rate_plan_id'])
                ? (int) $data['rate_plan_id']
                : $this->ensureDefaultRatePlan($tenantId, $roomType)->id;

            $channel = strtolower(trim((string) ($data['channel'] ?? 'direct')));
            $guarantee = strtolower(trim((string) ($data['guarantee'] ?? 'card')));
            $checkInNow = (bool) ($data['check_in_now'] ?? false);
            $requestedStatus = $data['status'] ?? ($checkInNow ? 'checked_in' : 'confirmed');
            if (!in_array($requestedStatus, self::ACTIVE_BOOKING_STATUSES, true)) {
                $requestedStatus = $checkInNow ? 'checked_in' : 'confirmed';
            }

            $allotment = Room::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('room_type_id', $roomType->id)
                ->whereNull('ooo_reason')
                ->count();

            $period = CarbonPeriod::create($checkIn, $checkOut->copy()->subDay());
            $nightlyPrices = [];

            foreach ($period as $d) {
                $stayDate = $d->toDateString();

                $fence = RateCalendar::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('room_type_id', $roomType->id)
                    ->whereDate('stay_date', $stayDate)
                    ->where('rate_plan_id', $ratePlanId)
                    ->first();

                if ($fence) {
                    if ($fence->closed) {
                        throw ValidationException::withMessages([
                            'check_in_date' => "Rate plan is closed for sale on {$stayDate}.",
                        ]);
                    }
                    if ($los < (int) $fence->min_los) {
                        throw ValidationException::withMessages([
                            'check_out_date' => "Minimum length of stay for {$stayDate} is {$fence->min_los} night(s).",
                        ]);
                    }
                    if ($fence->max_los !== null && $los > (int) $fence->max_los) {
                        throw ValidationException::withMessages([
                            'check_out_date' => "Maximum length of stay for {$stayDate} is {$fence->max_los} night(s).",
                        ]);
                    }
                    $nightlyPrices[] = (float) $fence->price;
                }

                $buffer = OverbookingBuffer::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('segment', $channel)
                    ->where('dow', $d->dayOfWeek)
                    ->first();
                $bufferPct = $buffer ? (float) $buffer->buffer_pct : 0.0;
                $maxSellable = (int) floor($allotment * (1 + ($bufferPct / 100)));

                $soldOnDate = ReservationNight::withoutGlobalScopes()
                    ->join('bookings', 'bookings.id', '=', 'reservation_nights.booking_id')
                    ->where('reservation_nights.tenant_id', $tenantId)
                    ->where('reservation_nights.room_type_id', $roomType->id)
                    ->whereDate('reservation_nights.stay_date', $stayDate)
                    ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
                    ->lockForUpdate()
                    ->count();

                if ($soldOnDate >= $maxSellable) {
                    throw ValidationException::withMessages([
                        'room_id' => "No availability for {$roomType->name} on {$stayDate}.",
                    ]);
                }

                if ($room) {
                    $roomTaken = ReservationNight::withoutGlobalScopes()
                        ->join('bookings', 'bookings.id', '=', 'reservation_nights.booking_id')
                        ->where('reservation_nights.room_id', $room->id)
                        ->whereDate('reservation_nights.stay_date', $stayDate)
                        ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
                        ->lockForUpdate()
                        ->exists();

                    if ($roomTaken) {
                        throw ValidationException::withMessages([
                            'room_id' => "Room {$room->room_number} is already booked on {$stayDate}.",
                        ]);
                    }
                }
            }

            if ($checkInNow && $room && $room->status === 'occupied') {
                throw ValidationException::withMessages([
                    'room_id' => 'Room is currently occupied.',
                ]);
            }

            $avgRate = !empty($data['nightly_rate_ugx'])
                ? (float) $data['nightly_rate_ugx']
                : (!empty($nightlyPrices) ? round(array_sum($nightlyPrices) / count($nightlyPrices), 2) : (float) $roomType->base_price_ugx);

            $booking = Booking::create([
                'tenant_id' => $tenantId,
                'room_id' => $room?->id,
                'room_type_id' => $roomType->id,
                'rate_plan_id' => $ratePlanId,
                'guest_name' => $data['guest_name'],
                'guest_phone' => $data['guest_phone'],
                'guest_id_number' => $data['guest_id_number'] ?? null,
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'nightly_rate_ugx' => $avgRate,
                'status' => $requestedStatus,
                'guarantee' => $guarantee,
                'channel' => $channel,
                'notes' => $data['notes'] ?? null,
                'checked_in_at' => $checkInNow ? now() : null,
            ]);

            foreach ($period as $d) {
                ReservationNight::create([
                    'tenant_id' => $tenantId,
                    'booking_id' => $booking->id,
                    'stay_date' => $d->toDateString(),
                    'room_type_id' => $roomType->id,
                    'rate_plan_id' => $ratePlanId,
                    'room_id' => $room?->id,
                ]);
            }

            if ($room) {
                if ($checkInNow) {
                    $room->update(['status' => 'occupied']);
                } elseif ($room->status === 'available') {
                    $room->update(['status' => 'reserved']);
                }
            }

            return $booking;
        });
    }

    /**
     * Phase 4 RevPAR Snapshot refresh (nightly 03:00 job, never in the booking path).
     */
    public function refreshRevparSnapshots(?int $tenantId = null, int $days = 30): int
    {
        $start = now()->startOfDay();
        $end = now()->addDays($days)->startOfDay();
        $refreshed = 0;

        $tenantIds = $tenantId !== null
            ? [$tenantId]
            : RoomType::withoutGlobalScopes()->distinct()->pluck('tenant_id')->all();

        foreach ($tenantIds as $tId) {
            $roomTypes = RoomType::withoutGlobalScopes()->where('tenant_id', $tId)->get();
            foreach ($roomTypes as $rt) {
                $allotment = Room::withoutGlobalScopes()
                    ->where('tenant_id', $tId)
                    ->where('room_type_id', $rt->id)
                    ->whereNull('ooo_reason')
                    ->count();

                foreach (CarbonPeriod::create($start, $end) as $d) {
                    $stayDate = $d->toDateString();
                    $nights = ReservationNight::withoutGlobalScopes()
                        ->join('bookings', 'bookings.id', '=', 'reservation_nights.booking_id')
                        ->where('reservation_nights.tenant_id', $tId)
                        ->where('reservation_nights.room_type_id', $rt->id)
                        ->whereDate('reservation_nights.stay_date', $stayDate)
                        ->whereIn('bookings.status', array_merge(self::ACTIVE_BOOKING_STATUSES, ['checked_out']))
                        ->select('bookings.nightly_rate_ugx')
                        ->get();

                    $sold = $nights->count();
                    $revenue = round((float) $nights->sum('nightly_rate_ugx'), 2);
                    $revpar = $allotment > 0 ? round($revenue / $allotment, 2) : 0.0;
                    $occ = $allotment > 0 ? round(($sold / $allotment) * 100, 2) : 0.0;

                    RevparDailySnapshot::updateOrCreate(
                        [
                            'tenant_id' => $tId,
                            'room_type_id' => $rt->id,
                            'stay_date' => $stayDate,
                        ],
                        [
                            'allotment' => $allotment,
                            'sold' => $sold,
                            'room_revenue' => $revenue,
                            'revpar' => $revpar,
                            'occupancy_pct' => $occ,
                            'refreshed_at' => now(),
                        ]
                    );
                    $refreshed++;
                }
            }
        }

        return $refreshed;
    }
}
