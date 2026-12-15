<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Branch;
use App\Models\CancellationPolicy;
use App\Models\Currency;
use App\Models\DeliveryLine;
use App\Models\Depletion;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Eightysix;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuRecipe;
use App\Models\PlanFeature;
use App\Models\RatePlan;
use App\Models\ReservationNight;
use App\Models\RevparDailySnapshot;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WalkLog;
use App\Services\HotelInventoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PerishableInventoryPhasesTest extends TestCase
{
    use RefreshDatabase;

    private function createHospitalityTenant(): array
    {
        $plan = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();

        $tenant = Tenant::create([
            'name' => 'Grand Perishable Hotel',
            'business_type' => 'hotel',
            'current_plan_id' => $plan->id,
            'subscription_status' => 'active',
        ]);

        Currency::create([
            'tenant_id' => $tenant->id,
            'code' => 'UGX',
            'symbol' => 'UGX',
            'exchange_rate' => 1,
            'is_base' => true,
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main',
            'code' => 'MN',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
            'name' => 'Hotel GM',
        ]);

        return compact('tenant', 'branch', 'admin');
    }

    public function test_phase_1_restaurant_perishable_delivery_depletion_waste_and_86_board(): void
    {
        ['tenant' => $tenant, 'admin' => $admin] = $this->createHospitalityTenant();

        $this->actingAs($admin)->post(route('restaurant.perishable.suppliers.store'), [
            'name' => 'Kampala Prime Meats',
            'lead_time_hrs' => 12,
        ])->assertRedirect();

        $supplierId = \App\Models\Supplier::where('tenant_id', $tenant->id)->value('id');

        $ingredient = Ingredient::create([
            'tenant_id' => $tenant->id,
            'name' => 'Ribeye Steak',
            'unit' => 'g',
            'stock_qty' => 0,
            'low_stock_threshold' => 500,
            'cost_per_unit' => 50,
            'shelf_life_hrs' => 48,
            'supplier_id' => $supplierId,
        ]);

        $this->actingAs($admin)->post(route('restaurant.perishable.par-levels.store'), [
            'ingredient_id' => $ingredient->id,
            'outlet' => 'kitchen',
            'qty' => 5000,
            'safety_pct' => 15,
        ])->assertRedirect();

        // Receive delivery: stamps use_by from shelf_life_hrs (48h) and increments stock_qty
        $this->actingAs($admin)->post(route('restaurant.perishable.deliveries.store'), [
            'supplier_id' => $supplierId,
            'lines' => [
                ['ingredient_id' => $ingredient->id, 'qty' => 3000, 'temp_c' => 2.5, 'accepted' => 1],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $delLine = DeliveryLine::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertNotNull($delLine->use_by);
        $this->assertSame(3000.0, (float) $ingredient->fresh()->stock_qty);

        // Log waste (spoilage) -> decrements stock_qty
        $this->actingAs($admin)->post(route('restaurant.perishable.waste.store'), [
            'ingredient_id' => $ingredient->id,
            'qty' => 200,
            'reason' => 'spoilage',
        ])->assertRedirect();
        $this->assertSame(2800.0, (float) $ingredient->fresh()->stock_qty);

        // Menu item + recipe + POS fire -> writes append-only depletion row
        $menuItem = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grilled Ribeye',
            'price_ugx' => 65000,
            'station' => 'kitchen',
            'is_available' => true,
        ]);
        MenuRecipe::create([
            'tenant_id' => $tenant->id,
            'menu_item_id' => $menuItem->id,
            'ingredient_id' => $ingredient->id,
            'quantity_required' => 300,
            'yield_portions' => 1,
        ]);

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Main Dining']);
        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $area->id,
            'table_number' => 'T1',
            'seating_capacity' => 4,
            'status' => 'available',
        ]);

        $this->actingAs($admin)->postJson(route('restaurant.orders.fire'), [
            'table_id' => $table->id,
            'items' => [
                ['menu_item_id' => $menuItem->id, 'quantity' => 2],
            ],
        ])->assertOk();

        $depletion = Depletion::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(600.0, (float) $depletion->qty);
        $this->assertSame(2200.0, (float) $ingredient->fresh()->stock_qty);

        // 86 the menu item -> blocks subsequent POS fire
        $this->actingAs($admin)->post(route('restaurant.perishable.eightysix.toggle', $menuItem), [
            'reason' => 'Out for tonight',
        ])->assertRedirect();

        $this->assertTrue(Eightysix::where('menu_item_id', $menuItem->id)->exists());
        $this->assertFalse((bool) $menuItem->fresh()->is_available);

        $this->actingAs($admin)->postJson(route('restaurant.orders.fire'), [
            'table_id' => $table->id,
            'items' => [
                ['menu_item_id' => $menuItem->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_phases_2_3_4_pms_backfill_availability_fences_locking_walk_and_revpar(): void
    {
        ['tenant' => $tenant, 'admin' => $admin] = $this->createHospitalityTenant();
        $service = app(HotelInventoryService::class);

        $deluxe = RoomType::create([
            'tenant_id' => $tenant->id,
            'name' => 'Deluxe Suite',
            'base_price_ugx' => 200000,
            'capacity' => 2,
        ]);

        // Room 101 is dirty (still sellable!), Room 102 is OOO (excluded from allotment!)
        $room101 = Room::create([
            'tenant_id' => $tenant->id,
            'room_type_id' => $deluxe->id,
            'room_number' => '101',
            'status' => 'available',
            'hk_status' => 'dirty',
            'ooo_reason' => null,
        ]);
        $room102 = Room::create([
            'tenant_id' => $tenant->id,
            'room_type_id' => $deluxe->id,
            'room_number' => '102',
            'status' => 'maintenance',
            'hk_status' => 'dirty',
            'ooo_reason' => 'Plumbing repair',
        ]);

        // Legacy booking before backfill
        $checkIn = now()->startOfDay()->toDateString();
        $checkOut = now()->startOfDay()->addDays(2)->toDateString();
        $legacyBooking = Booking::create([
            'tenant_id' => $tenant->id,
            'room_id' => $room101->id,
            'guest_name' => 'Legacy Guest',
            'guest_phone' => '0770000001',
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'nightly_rate_ugx' => 200000,
            'status' => 'confirmed',
        ]);

        // Phase 3: Idempotent backfill + guards
        $backfill1 = $service->backfillReservationNights($tenant->id);
        $this->assertSame(1, $backfill1['bookings_processed']);
        $this->assertSame(2, $backfill1['nights_inserted']);
        $this->assertEmpty($backfill1['night_count_mismatches']);
        $this->assertEmpty($backfill1['negative_availability_dates']);

        // Re-run backfill -> 0 new inserts (idempotent)
        $backfill2 = $service->backfillReservationNights($tenant->id);
        $this->assertSame(0, $backfill2['nights_inserted']);

        // Cutover diff gate: 0 divergences
        $divergences = $service->diffAvailability($tenant->id, Carbon::parse($checkIn), Carbon::parse($checkOut)->subDay());
        $this->assertSame([], $divergences);

        // Availability calendar: allotment=1 (102 is OOO), sold=1, remaining=0
        $matrix = $service->availabilityForRange($tenant->id, Carbon::parse($checkIn), Carbon::parse($checkOut)->subDay());
        $this->assertSame(1, $matrix[0]['allotment']);
        $this->assertSame(1, $matrix[0]['ooo_count']);
        $this->assertSame(1, $matrix[0]['days'][0]['sold']);
        $this->assertSame(0, $matrix[0]['days'][0]['remaining']);

        // Attempting a second booking on full date fails double-sell-proof lock
        $this->expectException(ValidationException::class);
        try {
            $service->createBookingWithLock($tenant->id, [
                'room_type_id' => $deluxe->id,
                'guest_name' => 'Double Booked',
                'guest_phone' => '0770000002',
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
            ]);
        } catch (ValidationException $e) {
            // Now test rate fence (min_los=2) on a future date + walk log + RevPAR snapshot
            $policy = CancellationPolicy::create([
                'tenant_id' => $tenant->id,
                'name' => 'Non-Refundable',
                'deadline_hrs' => 0,
                'penalty_pct' => 100,
            ]);
            $plan = RatePlan::create([
                'tenant_id' => $tenant->id,
                'room_type_id' => $deluxe->id,
                'policy_id' => $policy->id,
                'name' => 'Weekend Special',
                'refundable' => false,
            ]);
            $futureDate = now()->startOfDay()->addDays(5)->toDateString();
            $this->actingAs($admin)->post(route('hotel.rate-calendar.store'), [
                'room_type_id' => $deluxe->id,
                'rate_plan_id' => $plan->id,
                'stay_date' => $futureDate,
                'price' => 250000,
                'min_los' => 2,
                'closed' => false,
            ])->assertRedirect();

            // 1-night stay on min_los=2 date must fail
            $failedMinLos = false;
            try {
                $service->createBookingWithLock($tenant->id, [
                    'room_type_id' => $deluxe->id,
                    'rate_plan_id' => $plan->id,
                    'guest_name' => 'Short Stay',
                    'guest_phone' => '0770000003',
                    'check_in_date' => $futureDate,
                    'check_out_date' => Carbon::parse($futureDate)->addDay()->toDateString(),
                ]);
            } catch (ValidationException) {
                $failedMinLos = true;
            }
            $this->assertTrue($failedMinLos);

            // Walk legacy guest -> logs WalkLog and releases reservation_nights
            $this->actingAs($admin)->post(route('hotel.bookings.walk', $legacyBooking), [
                'relocated_to' => 'Partner Serena Hotel',
                'cost' => 180000,
            ])->assertRedirect();

            $this->assertSame('walked', $legacyBooking->fresh()->status);
            $this->assertTrue(WalkLog::where('booking_id', $legacyBooking->id)->exists());
            $this->assertSame(0, ReservationNight::where('booking_id', $legacyBooking->id)->count());

            // Refresh RevPAR snapshots
            $refreshed = $service->refreshRevparSnapshots($tenant->id, 5);
            $this->assertGreaterThan(0, $refreshed);
            $this->assertTrue(RevparDailySnapshot::where('tenant_id', $tenant->id)->exists());

            throw $e;
        }
    }
}
