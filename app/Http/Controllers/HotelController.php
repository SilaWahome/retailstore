<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CancellationPolicy;
use App\Models\FolioCharge;
use App\Models\FolioPayment;
use App\Models\GuestFolio;
use App\Models\OverbookingBuffer;
use App\Models\RateCalendar;
use App\Models\RatePlan;
use App\Models\ReservationNight;
use App\Models\RestaurantOrder;
use App\Models\RevparDailySnapshot;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\WalkLog;
use App\Services\HotelInventoryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HotelController extends Controller
{
    public function rooms()
    {
        $tenant = auth()->user()->tenant;

        $rooms = Room::with([
            'roomType',
            'activeBooking.folio',
        ])->orderBy('room_number')->get();

        $roomTypes = RoomType::orderBy('name')->get();

        $upcomingBookings = Booking::with('room')
            ->whereIn('status', ['confirmed', 'checked_in'])
            ->orderBy('check_in_date')
            ->get();

        return Inertia::render('Hotel/Rooms', [
            'rooms' => $rooms,
            'roomTypes' => $roomTypes,
            'bookings' => $upcomingBookings,
            'roomLimit' => $tenant?->roomLimit(),
            'canFolio' => $tenant?->canAccess('guest_folio') ?? false,
            'canChargeToRoom' => $tenant?->canAccess('charge_to_room') ?? false,
            'canAdvanceCalendar' => $tenant?->canAccess('advance_calendar') ?? false,
        ]);
    }

    public function storeRoomType(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'base_price_ugx' => 'required|numeric|min:0',
            'capacity' => 'required|integer|min:1|max:20',
            'description' => 'nullable|string',
        ]);

        RoomType::create([
            'tenant_id' => auth()->user()->tenant_id,
            ...$data,
        ]);

        return back()->with('success', 'Room type created.');
    }

    public function storeRoom(Request $request)
    {
        $tenant = auth()->user()->tenant;
        $limit = $tenant?->roomLimit();

        if ($limit !== null && Room::count() >= $limit) {
            return back()->withErrors([
                'room_limit' => "Your current plan allows up to {$limit} rooms. Upgrade to Hotel & Resort Pro (UGX 250,000/mo) for unlimited rooms.",
            ]);
        }

        $data = $request->validate([
            'room_type_id' => 'required|exists:room_types,id',
            'room_number' => 'required|string|max:20',
            'floor' => 'nullable|string|max:20',
        ]);

        Room::create([
            'tenant_id' => $tenant->id,
            'room_type_id' => $data['room_type_id'],
            'room_number' => $data['room_number'],
            'floor' => $data['floor'] ?? null,
            'status' => 'available',
        ]);

        return back()->with('success', 'Room added.');
    }

    public function updateRoomStatus(Request $request, Room $room)
    {
        $request->validate([
            'status' => 'required|in:available,cleaning,maintenance,reserved,occupied',
            'hk_status' => 'nullable|in:dirty,clean,inspected',
            'ooo_reason' => 'nullable|string|max:255',
            'housekeeper_note' => 'nullable|string|max:191',
        ]);

        $updates = [
            'status' => $request->status,
            'housekeeper_note' => $request->housekeeper_note ?? $room->housekeeper_note,
        ];
        if ($request->filled('hk_status')) {
            $updates['hk_status'] = $request->hk_status;
        }
        if ($request->has('ooo_reason')) {
            $ooo = trim((string) $request->input('ooo_reason'));
            $updates['ooo_reason'] = $ooo !== '' ? $ooo : null;
        }

        $room->update($updates);

        return response()->json(['room' => $room->fresh('roomType')]);
    }

    public function storeBooking(Request $request, HotelInventoryService $inventory)
    {
        $tenantId = (int) auth()->user()->tenant_id;

        $data = $request->validate([
            'room_id' => [
                'nullable',
                'required_without:room_type_id',
                Rule::exists('rooms', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
            'room_type_id' => [
                'nullable',
                'required_without:room_id',
                Rule::exists('room_types', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
            'rate_plan_id' => [
                'nullable',
                Rule::exists('rate_plans', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
            'guest_name' => 'required|string|max:150',
            'guest_phone' => 'required|string|max:50',
            'guest_id_number' => 'nullable|string|max:100',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'nightly_rate_ugx' => 'nullable|numeric|min:0',
            'check_in_now' => 'boolean',
            'status' => 'nullable|in:held,confirmed,checked_in',
            'guarantee' => 'nullable|in:card,deposit,direct_bill',
            'channel' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        $checkInNow = (bool) ($data['check_in_now'] ?? false);
        $booking = $inventory->createBookingWithLock($tenantId, $data);

        if ($booking->status === 'checked_in') {
            $this->initializeFolioForBooking($booking);
        }

        return back()->with('success', $checkInNow ? 'Guest checked in and folio opened.' : 'Reservation confirmed.');
    }

    public function cancelBooking(Booking $booking)
    {
        if (!in_array($booking->status, ['held', 'confirmed'], true)) {
            return back()->withErrors(['error' => 'Only held or confirmed bookings can be cancelled.']);
        }

        DB::transaction(function () use ($booking) {
            $booking->update(['status' => 'cancelled']);
            ReservationNight::where('booking_id', $booking->id)->delete();
            if ($booking->room && $booking->room->status === 'reserved') {
                $booking->room->update(['status' => 'available']);
            }
        });

        return back()->with('success', 'Booking cancelled and room nights released.');
    }

    public function markNoShow(Booking $booking)
    {
        if (!in_array($booking->status, ['held', 'confirmed'], true)) {
            return back()->withErrors(['error' => 'Only held or confirmed bookings can be marked no-show.']);
        }

        DB::transaction(function () use ($booking) {
            $booking->update(['status' => 'no_show']);
            ReservationNight::where('booking_id', $booking->id)->delete();
            if ($booking->room && $booking->room->status === 'reserved') {
                $booking->room->update(['status' => 'available']);
            }
        });

        return back()->with('success', 'Booking marked no-show and future nights released.');
    }

    public function walkGuest(Request $request, Booking $booking)
    {
        $user = auth()->user();
        $data = $request->validate([
            'relocated_to' => 'required|string|max:180',
            'cost' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($booking, $user, $data) {
            $booking->update(['status' => 'walked']);
            WalkLog::updateOrCreate(
                ['booking_id' => $booking->id],
                [
                    'tenant_id' => $booking->tenant_id,
                    'relocated_to' => $data['relocated_to'],
                    'cost' => $data['cost'],
                    'authorised_by' => $user->name,
                    'notes' => $data['notes'] ?? null,
                ]
            );
            ReservationNight::where('booking_id', $booking->id)->delete();
            if ($booking->room && $booking->room->status === 'reserved') {
                $booking->room->update(['status' => 'available']);
            }
        });

        return back()->with('success', 'Guest walk logged and room nights released.');
    }

    public function availabilityCalendar(Request $request, HotelInventoryService $inventory)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $start = $request->filled('start') ? Carbon::parse($request->start)->startOfDay() : now()->startOfDay();
        $end = $request->filled('end') ? Carbon::parse($request->end)->startOfDay() : $start->copy()->addDays(13);

        $matrix = $inventory->availabilityForRange($tenantId, $start, $end);
        $policies = CancellationPolicy::where('tenant_id', $tenantId)->orderBy('name')->get();
        $ratePlans = RatePlan::where('tenant_id', $tenantId)->with(['roomType', 'policy'])->orderBy('name')->get();
        $roomTypes = RoomType::where('tenant_id', $tenantId)->orderBy('name')->get();
        $buffers = OverbookingBuffer::where('tenant_id', $tenantId)->orderBy('segment')->orderBy('dow')->get();
        $walkLogs = WalkLog::where('tenant_id', $tenantId)->with('booking')->orderByDesc('id')->limit(20)->get();
        $revparSnapshots = RevparDailySnapshot::where('tenant_id', $tenantId)
            ->whereBetween('stay_date', [$start->toDateString(), $end->toDateString()])
            ->with('roomType')
            ->orderBy('stay_date')
            ->get();
        $divergences = $inventory->diffAvailability($tenantId, $start, $end);

        $payload = compact(
            'start',
            'end',
            'matrix',
            'policies',
            'ratePlans',
            'roomTypes',
            'buffers',
            'walkLogs',
            'revparSnapshots',
            'divergences'
        );

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return view('hotel.availability', $payload);
    }

    public function storeCancellationPolicy(Request $request)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'deadline_hrs' => 'required|integer|min:0|max:720',
            'penalty_pct' => 'required|numeric|min:0|max:100',
        ]);

        CancellationPolicy::create(['tenant_id' => $tenantId, ...$data]);

        return back()->with('success', 'Cancellation policy saved.');
    }

    public function storeRatePlan(Request $request)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $data = $request->validate([
            'room_type_id' => ['required', Rule::exists('room_types', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'policy_id' => ['required', Rule::exists('cancellation_policies', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'name' => 'required|string|max:120',
            'refundable' => 'boolean',
        ]);

        RatePlan::create([
            'tenant_id' => $tenantId,
            'room_type_id' => $data['room_type_id'],
            'policy_id' => $data['policy_id'],
            'name' => $data['name'],
            'refundable' => $request->boolean('refundable', true),
        ]);

        return back()->with('success', 'Rate plan saved.');
    }

    public function storeRateCalendar(Request $request)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $data = $request->validate([
            'room_type_id' => ['required', Rule::exists('room_types', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'rate_plan_id' => ['required', Rule::exists('rate_plans', 'id')->where(fn ($q) => $q->where('tenant_id', $tenantId))],
            'stay_date' => 'required|date',
            'price' => 'required|numeric|min:0',
            'min_los' => 'required|integer|min:1|max:365',
            'max_los' => 'nullable|integer|min:1|max:365',
            'closed' => 'boolean',
        ]);

        RateCalendar::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'room_type_id' => $data['room_type_id'],
                'stay_date' => Carbon::parse($data['stay_date'])->toDateString(),
                'rate_plan_id' => $data['rate_plan_id'],
            ],
            [
                'price' => $data['price'],
                'min_los' => $data['min_los'],
                'max_los' => $data['max_los'] ?? null,
                'closed' => $request->boolean('closed', false),
            ]
        );

        return back()->with('success', 'Rate calendar fence updated.');
    }

    public function storeOverbookingBuffer(Request $request)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $data = $request->validate([
            'segment' => 'required|string|max:50',
            'dow' => 'required|integer|min:0|max:6',
            'buffer_pct' => 'required|numeric|min:0|max:50',
        ]);

        OverbookingBuffer::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'segment' => strtolower(trim($data['segment'])),
                'dow' => $data['dow'],
            ],
            ['buffer_pct' => $data['buffer_pct']]
        );

        return back()->with('success', 'Overbooking buffer saved.');
    }

    public function checkIn(Booking $booking)
    {
        if ($booking->status !== 'confirmed') {
            return back()->withErrors(['error' => 'Only confirmed bookings can be checked in.']);
        }

        DB::transaction(function () use ($booking) {
            $booking->update([
                'status' => 'checked_in',
                'checked_in_at' => now(),
            ]);
            $this->initializeFolioForBooking($booking);
            $booking->room->update(['status' => 'occupied']);
        });

        return back()->with('success', 'Guest checked in.');
    }

    public function checkOut(Booking $booking)
    {
        if ($booking->status !== 'checked_in') {
            return back()->withErrors(['error' => 'Booking is not currently checked in.']);
        }

        DB::transaction(function () use ($booking) {
            $booking->update([
                'status' => 'checked_out',
                'checked_out_at' => now(),
            ]);
            $booking->room->update(['status' => 'cleaning']);
        });

        return back()->with('success', 'Guest checked out. Room marked for housekeeping.');
    }

    public function showFolio(Booking $booking)
    {
        $booking->load(['room.roomType', 'folio.charges', 'folio.payments']);

        if (!$booking->folio) {
            $this->initializeFolioForBooking($booking);
            $booking->load('folio.charges', 'folio.payments');
        }

        return Inertia::render('Hotel/Folio', [
            'booking' => $booking,
        ]);
    }

    public function addFolioCharge(Request $request, GuestFolio $folio)
    {
        $data = $request->validate([
            'source' => 'required|in:room_rate,restaurant_pos,laundry,bar,extra_bed,other',
            'description' => 'required|string|max:255',
            'amount_ugx' => 'required|numeric|min:1',
        ]);

        DB::transaction(function () use ($data, $folio) {
            FolioCharge::create([
                'folio_id' => $folio->id,
                'source' => $data['source'],
                'description' => $data['description'],
                'amount_ugx' => $data['amount_ugx'],
                'created_by' => auth()->id(),
            ]);

            $folio->increment('total_charges_ugx', $data['amount_ugx']);
            $folio->refresh();
            $folio->update([
                'is_settled' => $folio->total_paid_ugx >= $folio->total_charges_ugx,
            ]);
        });

        return back()->with('success', 'Charge posted to guest folio.');
    }

    public function addFolioPayment(Request $request, GuestFolio $folio)
    {
        $data = $request->validate([
            'amount_ugx' => 'required|numeric|min:1',
            'payment_method' => 'required|in:cash,mobile_money,card,bank_transfer',
            'reference' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($data, $folio) {
            FolioPayment::create([
                'folio_id' => $folio->id,
                'amount_ugx' => $data['amount_ugx'],
                'payment_method' => $data['payment_method'],
                'reference' => $data['reference'] ?? null,
                'received_by' => auth()->id(),
            ]);

            $folio->increment('total_paid_ugx', $data['amount_ugx']);
            $folio->refresh();
            $folio->update([
                'is_settled' => (float) $folio->total_paid_ugx >= (float) $folio->total_charges_ugx,
            ]);
        });

        return back()->with('success', 'Payment recorded on folio.');
    }

    public function chargeToRoom(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:restaurant_orders,id',
            'room_id' => 'required|exists:rooms,id',
        ]);

        $result = DB::transaction(function () use ($request) {
            $booking = Booking::where('room_id', $request->room_id)
                ->where('status', 'checked_in')
                ->with(['folio', 'room'])
                ->lockForUpdate()
                ->firstOrFail();

            $order = RestaurantOrder::with('table')
                ->where('id', $request->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                in_array($order->status, ['paid', 'posted_to_room', 'cancelled'], true)
                || in_array($order->payment_status, ['paid', 'posted_to_room'], true)
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'order_id' => 'This order has already been settled or charged to a room.',
                ]);
            }

            $folio = $booking->folio ?: $this->initializeFolioForBooking($booking);

            $alreadyPosted = $folio->charges()
                ->where('source', 'restaurant_pos')
                ->where('reference_id', 'ORD-' . $order->id)
                ->exists();

            if ($alreadyPosted) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'order_id' => 'Order #' . $order->id . ' has already been charged to this folio.',
                ]);
            }

            $folio->charges()->create([
                'source' => 'restaurant_pos',
                'reference_id' => 'ORD-' . $order->id,
                'description' => 'Restaurant Dine-in (Order #' . $order->id
                    . ($order->served_by_name ? ' — Served by ' . $order->served_by_name : '')
                    . ')',
                'amount_ugx' => $order->total_amount_ugx,
                'created_by' => auth()->id(),
            ]);

            $folio->increment('total_charges_ugx', $order->total_amount_ugx);
            $folio->refresh();
            $folio->update(['is_settled' => $folio->total_paid_ugx >= $folio->total_charges_ugx]);

            $order->update([
                'status' => 'posted_to_room',
                'payment_status' => 'posted_to_room',
                'payment_method' => 'room_folio',
                'paid_amount_ugx' => $order->total_amount_ugx,
                'closed_at' => now(),
            ]);

            app(RestaurantController::class)->recordOrderAsSale(
                $order,
                'room_folio',
                (float) $order->total_amount_ugx,
                'ROOM-' . $booking->room->room_number . '-ORD-' . $order->id,
                'Room ' . $booking->room->room_number . ' — ' . $booking->guest_name
            );

            if ($order->table && (int) $order->table->current_order_id === (int) $order->id) {
                $order->table->update([
                    'status' => 'available',
                    'current_order_id' => null,
                ]);
            }

            return [
                'status' => 'success',
                'message' => 'Charged UGX ' . number_format((float) $order->total_amount_ugx) . ' to Room ' . $booking->room->room_number,
                'guest' => $booking->guest_name,
                'room_number' => $booking->room->room_number,
                'order_id' => $order->id,
                'amount_ugx' => (float) $order->total_amount_ugx,
            ];
        });

        return response()->json($result);
    }

    private function initializeFolioForBooking(Booking $booking): GuestFolio
    {
        $nights = max(1, Carbon::parse($booking->check_in_date)->diffInDays(Carbon::parse($booking->check_out_date)));
        $roomCharge = $nights * (float) $booking->nightly_rate_ugx;

        $folio = GuestFolio::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'total_charges_ugx' => $roomCharge,
            'total_paid_ugx' => 0,
            'is_settled' => false,
        ]);

        FolioCharge::create([
            'folio_id' => $folio->id,
            'source' => 'room_rate',
            'reference_id' => 'BK-' . $booking->id,
            'description' => "Room Stay ({$nights} night" . ($nights > 1 ? 's' : '') . " @ UGX " . number_format((float) $booking->nightly_rate_ugx) . ")",
            'amount_ugx' => $roomCharge,
            'created_by' => auth()->id(),
        ]);

        return $folio;
    }
}

