<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceScanLog;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\FingerprintTemplate;
use App\Models\IoTecTransaction;
use App\Models\MenuItem;
use App\Models\Product;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AfisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_svg_logo_upload_is_rejected_and_legacy_svg_is_sandboxed(): void
    {
        Storage::fake('public');

        $tenant = Tenant::create([
            'name' => 'Safe Shop',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $svgUpload = UploadedFile::fake()->createWithContent(
            'evil.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'image/svg+xml'
        );

        $this->actingAs($admin)
            ->post(route('settings.update'), [
                'name' => 'Safe Shop',
                'logo' => $svgUpload,
            ])
            ->assertSessionHasErrors('logo');

        Storage::disk('public')->put(
            'logos/legacy.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>'
        );

        $response = $this->get('/storage/logos/legacy.svg');
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString(
            'sandbox',
            (string) $response->headers->get('Content-Security-Policy')
        );
    }

    public function test_double_cancel_stk_does_not_inflate_stock(): void
    {
        $tenant = Tenant::create([
            'name' => 'STK Mart',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main',
            'code' => 'M1',
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'admin',
        ]);

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Milk 1L',
            'sku' => 'MLK-1',
            'category' => 'Dairy',
            'sold_by' => 'unit',
            'base_unit' => 'pcs',
            'cost' => 1000,
            'price' => 2500,
            'quantity' => 10,
            'low_stock_threshold' => 2,
            'is_active' => true,
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $admin->id,
            'customer_name' => 'Walk-in',
            'subtotal' => 5000,
            'discount' => 0,
            'tax' => 0,
            'total' => 5000,
            'currency_code' => 'UGX',
            'exchange_rate' => 1,
            'amount_paid' => 0,
            'change_amount' => 0,
            'payment_method' => 'mobile',
            'payment_status' => 'unpaid',
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_label' => 'pcs',
            'price' => 2500,
            'total' => 5000,
        ]);

        $tx = IoTecTransaction::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'sale_id' => $sale->id,
            'type' => 'collection',
            'network' => 'MTN',
            'phone_number' => '256770000001',
            'amount' => 5000,
            'currency' => 'UGX',
            'status' => 'pending',
            'external_id' => 'EXT-TEST-001',
        ]);

        $this->actingAs($admin)
            ->postJson(route('pos.stk-cancel', $tx))
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->assertSame(12.0, (float) $product->fresh()->quantity);

        $this->actingAs($admin)
            ->postJson(route('pos.stk-cancel', $tx))
            ->assertStatus(409);

        $this->assertSame(12.0, (float) $product->fresh()->quantity);
    }

    public function test_hotel_blocks_overlapping_bookings_and_double_room_charge_and_updates_is_settled(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Secure Hotel',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $roomType = RoomType::create([
            'tenant_id' => $tenant->id,
            'name' => 'Suite',
            'base_price_ugx' => 100000,
            'capacity' => 2,
        ]);
        $room = Room::create([
            'tenant_id' => $tenant->id,
            'room_type_id' => $roomType->id,
            'room_number' => '301',
        ]);

        $this->actingAs($admin)
            ->post('/hotel/bookings', [
                'room_id' => $room->id,
                'guest_name' => 'First Guest',
                'guest_phone' => '0772111111',
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'check_in_now' => true,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post('/hotel/bookings', [
                'room_id' => $room->id,
                'guest_name' => 'Second Guest',
                'guest_phone' => '0772222222',
                'check_in_date' => '2026-12-11',
                'check_out_date' => '2026-12-13',
                'check_in_now' => false,
            ])
            ->assertSessionHasErrors('room_id');

        $booking = Booking::where('room_id', $room->id)->firstOrFail();
        $folio = $booking->folio;

        // Settle the initial room charges cleanly, then add another charge and confirm is_settled flips to false
        $this->actingAs($admin)
            ->post("/hotel/folios/{$folio->id}/payments", [
                'amount_ugx' => 200000,
                'payment_method' => 'cash',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertTrue((bool) $folio->fresh()->is_settled);

        $this->actingAs($admin)
            ->post("/hotel/folios/{$folio->id}/charges", [
                'source' => 'bar',
                'description' => 'Bottled Water',
                'amount_ugx' => 10000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertFalse((bool) $folio->fresh()->is_settled);
        $this->assertSame(210000.0, (float) $folio->fresh()->total_charges_ugx);

        // Fire a restaurant order and charge to room twice; second call must fail with 422
        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Lobby Bar']);
        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $area->id,
            'table_number' => 'T-10',
            'seating_capacity' => 2,
        ]);
        $item = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Club Sandwich',
            'price_ugx' => 25000,
            'station' => 'kitchen',
        ]);

        $fireRes = $this->actingAs($admin)->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Waitress Jane',
            'items' => [
                ['menu_item_id' => $item->id, 'quantity' => 1],
            ],
        ])->assertOk();

        $orderId = $fireRes->json('order.id');

        $this->actingAs($admin)
            ->postJson('/hotel/charge-to-room', [
                'order_id' => $orderId,
                'room_id' => $room->id,
            ])
            ->assertOk();

        $this->assertSame(235000.0, (float) $folio->fresh()->total_charges_ugx);

        $this->actingAs($admin)
            ->postJson('/hotel/charge-to-room', [
                'order_id' => $orderId,
                'room_id' => $room->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('order_id');

        $this->assertSame(235000.0, (float) $folio->fresh()->total_charges_ugx);
    }

    public function test_double_settle_order_is_blocked_and_does_not_create_duplicate_sale(): void
    {
        $hotelPro = SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Bistro One',
            'business_type' => 'hotel',
            'current_plan_id' => $hotelPro->id,
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);

        $area = DiningArea::create(['tenant_id' => $tenant->id, 'name' => 'Deck']);
        $table = DiningTable::create([
            'tenant_id' => $tenant->id,
            'area_id' => $area->id,
            'table_number' => 'D-1',
            'seating_capacity' => 4,
        ]);
        $dish = MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grilled Tilapia',
            'price_ugx' => 35000,
            'station' => 'kitchen',
        ]);

        $fireRes = $this->actingAs($admin)->postJson('/restaurant/orders/fire', [
            'table_id' => $table->id,
            'served_by_name' => 'Manager',
            'items' => [
                ['menu_item_id' => $dish->id, 'quantity' => 1],
            ],
        ])->assertOk();

        $orderId = $fireRes->json('order.id');

        $this->actingAs($admin)
            ->postJson("/restaurant/orders/{$orderId}/settle", [
                'payment_method' => 'cash',
                'paid_amount_ugx' => 40000,
                'release_table' => true,
            ])
            ->assertOk();

        $this->assertSame(1, Sale::where('tenant_id', $tenant->id)->count());

        $this->actingAs($admin)
            ->postJson("/restaurant/orders/{$orderId}/settle", [
                'payment_method' => 'cash',
                'paid_amount_ugx' => 40000,
                'release_table' => true,
            ])
            ->assertStatus(422);

        $this->assertSame(1, Sale::where('tenant_id', $tenant->id)->count());
    }

    public function test_cross_tenant_biometric_enrollment_and_cashier_biometrics_index_are_forbidden(): void
    {
        $tenantA = Tenant::create(['name' => 'Tenant A', 'business_type' => 'retail', 'subscription_status' => 'active']);
        $tenantB = Tenant::create(['name' => 'Tenant B', 'business_type' => 'retail', 'subscription_status' => 'active']);

        $branchA = Branch::create(['tenant_id' => $tenantA->id, 'name' => 'Branch A', 'code' => 'BA', 'is_active' => true]);
        $branchB = Branch::create(['tenant_id' => $tenantB->id, 'name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);

        $adminA = User::factory()->create(['tenant_id' => $tenantA->id, 'branch_id' => $branchA->id, 'role' => 'admin']);
        $cashierA = User::factory()->create(['tenant_id' => $tenantA->id, 'branch_id' => $branchA->id, 'role' => 'cashier']);
        $staffB = User::factory()->create(['tenant_id' => $tenantB->id, 'branch_id' => $branchB->id, 'role' => 'cashier']);

        $this->actingAs($cashierA)
            ->get(route('attendance.biometrics.index'))
            ->assertForbidden();

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldNotReceive('extract');
        $this->app->instance(AfisService::class, $mockAfis);

        $this->actingAs($adminA)
            ->post(route('attendance.biometrics.enroll'), [
                'person_name' => 'Cross Tenant User',
                'user_id' => $staffB->id,
                'image_base64' => base64_encode('fake'),
            ])
            ->assertForbidden();

        $this->actingAs($adminA)
            ->post(route('attendance.biometrics.enroll'), [
                'person_name' => 'Cross Tenant Branch',
                'branch_id' => $branchB->id,
                'image_base64' => base64_encode('fake'),
            ])
            ->assertForbidden();
    }

    public function test_csv_exports_escape_spreadsheet_formula_injections(): void
    {
        $tenant = Tenant::create(['name' => 'CSV Safe Mart', 'business_type' => 'retail', 'subscription_status' => 'active']);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'HQ', 'code' => 'HQ', 'is_active' => true]);
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'role' => 'admin']);
        $maliciousStaff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'role' => 'cashier',
            'name' => '=CMD("calc")',
        ]);

        Attendance::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $maliciousStaff->id,
            'date' => now()->toDateString(),
            'check_in' => '08:00:00',
            'status' => 'present',
        ]);

        AttendanceScanLog::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $maliciousStaff->id,
            'action' => 'clock_in',
            'within_geofence' => true,
            'latitude' => 0.3476,
            'longitude' => 32.5825,
            'notes' => '+1+1',
        ]);

        $attResponse = $this->actingAs($admin)->get(route('attendance.biometrics.export_attendance'));
        $attResponse->assertOk();
        $attCsv = $attResponse->streamedContent();
        $this->assertStringContainsString("'=CMD(\"\"calc\"\")", $attCsv);

        $scanResponse = $this->actingAs($admin)->get(route('attendance.biometrics.export_scans'));
        $scanResponse->assertOk();
        $scanCsv = $scanResponse->streamedContent();
        $this->assertStringContainsString("'=CMD(\"\"calc\"\")", $scanCsv);
        $this->assertStringContainsString("'+1+1", $scanCsv);
    }

    public function test_suspended_tenant_cannot_login_with_fingerprint_and_qr_scan_ignores_spoofed_user_id(): void
    {
        $suspendedTenant = Tenant::create([
            'name' => 'Suspended Shop',
            'business_type' => 'retail',
            'subscription_status' => 'suspended',
        ]);

        $suspendedUser = User::factory()->create([
            'tenant_id' => $suspendedTenant->id,
            'role' => 'cashier',
        ]);

        $template = FingerprintTemplate::create([
            'tenant_id' => $suspendedTenant->id,
            'user_id' => $suspendedUser->id,
            'person_name' => $suspendedUser->name,
            'template_base64' => base64_encode('tpl'),
            'hash_sha256' => hash('sha256', 'tpl'),
            'is_revoked' => false,
            'allow_system_login' => true,
        ]);

        $mockAfis = Mockery::mock(AfisService::class);
        $mockAfis->shouldReceive('extract')->once()->andReturn([
            'template' => [
                'template_base64' => base64_encode('probe-tpl'),
                'hash_sha256' => 'probehash',
            ],
        ]);
        $mockAfis->shouldReceive('identify')->once()->andReturn([
            'best_match' => [
                'id' => (string) $template->id,
                'score' => 75.0,
                'decision' => 'MATCH',
            ],
        ]);
        $this->app->instance(AfisService::class, $mockAfis);

        $this->postJson(route('login.fingerprint'), [
            'image_base64' => base64_encode('probe'),
        ])->assertStatus(403);

        // QR Scan must bind log strictly to authenticated user, ignoring spoofed user_id
        $activeTenant = Tenant::create([
            'name' => 'Active Shop',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $branch = Branch::create([
            'tenant_id' => $activeTenant->id,
            'name' => 'Main Branch',
            'code' => 'MB1',
            'latitude' => 0.3476,
            'longitude' => 32.5825,
            'geofence_radius_meters' => 150,
            'qr_token' => 'BR-TESTTOKEN123456',
            'is_active' => true,
        ]);

        $user1 = User::factory()->create(['tenant_id' => $activeTenant->id, 'branch_id' => $branch->id, 'role' => 'cashier']);
        $otherUser = User::factory()->create(['tenant_id' => $activeTenant->id, 'branch_id' => $branch->id, 'role' => 'cashier']);

        $this->actingAs($user1)
            ->postJson(route('attendance.qr_scan'), [
                'qr_token' => 'BR-TESTTOKEN123456',
                'latitude' => 0.3476,
                'longitude' => 32.5825,
                'user_id' => $otherUser->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('attendance_scan_logs', [
            'branch_id' => $branch->id,
            'user_id' => $user1->id,
        ]);
        $this->assertDatabaseMissing('attendance_scan_logs', [
            'branch_id' => $branch->id,
            'user_id' => $otherUser->id,
        ]);
    }
}
