<?php

namespace Tests\Feature;

use App\Models\SaasSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModularRegistrationAndSaasPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_update_usd_module_prices_and_exchange_rate(): void
    {
        $superadmin = User::factory()->create([
            'role' => 'superadmin',
            'tenant_id' => null,
        ]);

        $this->actingAs($superadmin)->post(route('saas.pricing-settings'), [
            'usd_exchange_rate_ugx' => 4000,
            'module_prices' => [
                'core_pos' => 12,
                'hr_payroll' => 15,
                'restaurant' => 20,
                'hotel' => 30,
            ],
        ])->assertRedirect(route('saas'));

        $this->assertSame(4000.0, SaasSetting::usdExchangeRateUgx());
        $prices = SaasSetting::modulePricesUsd();
        $this->assertSame(15.0, $prices['hr_payroll']);
        $this->assertSame(20.0, $prices['restaurant']);
    }

    public function test_modular_registration_retains_only_selected_modules_and_calculates_usd_bill(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin', 'tenant_id' => null]);
        $this->actingAs($superadmin)->post(route('saas.pricing-settings'), [
            'usd_exchange_rate_ugx' => 4000,
            'module_prices' => [
                'core_pos' => 10,
                'hr_payroll' => 15,
                'restaurant' => 20,
                'hotel' => 30,
            ],
        ])->assertRedirect();

        auth()->logout();

        // 1. Register HR-only client
        $this->post(route('register'), [
            'shop_name' => 'HR Only Corp',
            'country_code' => 'UG',
            'name' => 'HR Director',
            'email' => 'hr-only@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'modules' => ['hr_payroll'],
        ])->assertRedirect('/');

        $hrTenant = Tenant::where('name', 'HR Only Corp')->firstOrFail();
        $this->assertSame(15.0, (float) $hrTenant->monthly_fee_usd);
        $this->assertSame(60000.0, (float) $hrTenant->effectiveMonthlyFeeUgx());
        $this->assertTrue($hrTenant->canAccess('hr_payroll'));
        $this->assertFalse($hrTenant->canAccess('table_management'));
        $this->assertFalse($hrTenant->canAccess('room_booking'));

        // HR-only user can access payroll, blocked from restaurant tables
        $this->get(route('payroll.index'))->assertOk();
        $this->get(route('restaurant.tables'))->assertRedirect();

        auth()->logout();

        // 2. Register Restaurant-only client
        $this->post(route('register'), [
            'shop_name' => 'Bistro Only',
            'country_code' => 'UG',
            'name' => 'Bistro Owner',
            'email' => 'bistro-only@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'modules' => ['restaurant'],
        ])->assertRedirect('/');

        $restTenant = Tenant::where('name', 'Bistro Only')->firstOrFail();
        $this->assertSame(20.0, (float) $restTenant->monthly_fee_usd);
        $this->assertSame(80000.0, (float) $restTenant->effectiveMonthlyFeeUgx());
        $this->assertTrue($restTenant->canAccess('table_management'));
        $this->assertFalse($restTenant->canAccess('hr_payroll'));
        $this->assertFalse($restTenant->canAccess('room_booking'));

        // Restaurant-only user can access tables, blocked from payroll (403)
        $this->get(route('restaurant.tables'))->assertOk();
        $this->get(route('payroll.index'))->assertForbidden();
    }

    public function test_login_and_register_pages_render_cleanly_with_theme_accent_variables(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('--accent-1')
            ->assertSee('loginBlobGrad')
            ->assertSee('HID DigitalPersona')
            ->assertSee('ZKTeco USB SDK')
            ->assertSee('Local Bridge (:8081)');

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('--accent-1')
            ->assertSee('regBlobGrad')
            ->assertSee('Select Modules to Unlock (USD)')
            ->assertSee('Pay Whole Year');

        $superadmin = User::factory()->create(['role' => 'superadmin', 'tenant_id' => null]);
        $this->actingAs($superadmin)->get(route('saas'))
            ->assertOk()
            ->assertSee('Registered Companies')
            ->assertSee('Assets Stored on Platform')
            ->assertSee('Platform Gross Sales');
    }

    public function test_client_cannot_self_switch_package_and_prompts_saas_admin(): void
    {
        $retailPlan = \App\Models\SubscriptionPlan::where('slug', 'retail-basic')->firstOrFail();
        $hotelPlan = \App\Models\SubscriptionPlan::where('slug', 'hotel-pro')->firstOrFail();

        $tenant = Tenant::create([
            'name' => 'Locked Package Store',
            'business_type' => 'retail',
            'current_plan_id' => $retailPlan->id,
            'subscription_status' => 'active',
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'name' => 'Store Admin',
        ]);

        $superadmin = User::factory()->create([
            'role' => 'superadmin',
            'tenant_id' => null,
        ]);

        // Client attempts to switch to Hotel Pro -> stays on Retail Basic & creates SaaS prompt
        $this->actingAs($admin)->post(route('settings.business-mode'), [
            'plan_id' => $hotelPlan->id,
        ])->assertRedirect(route('settings.index'));

        $tenant->refresh();
        $this->assertSame($retailPlan->id, (int) $tenant->current_plan_id);
        $this->assertSame('retail', $tenant->business_type);

        $this->actingAs($superadmin)->get(route('saas'))
            ->assertOk()
            ->assertSee('Package Change Prompts (1)')
            ->assertSee('Locked Package Store')
            ->assertSee($hotelPlan->name);
    }

    public function test_annual_whole_year_deal_applies_saas_discount_on_registration(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin', 'tenant_id' => null]);
        $this->actingAs($superadmin)->post(route('saas.pricing-settings'), [
            'usd_exchange_rate_ugx' => 4000,
            'annual_discount_percent' => 25,
            'module_prices' => [
                'core_pos' => 10,
                'hr_payroll' => 10,
                'restaurant' => 20,
                'hotel' => 30,
            ],
        ])->assertRedirect();

        auth()->logout();

        // Core POS ($10) + HR ($10) = $20/mo -> 12 months = $240 -> 25% off = $180 -> UGX 720,000
        $this->post(route('register'), [
            'shop_name' => 'Annual Deal Store',
            'country_code' => 'UG',
            'name' => 'Annual Owner',
            'email' => 'annual@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'modules' => ['core_pos', 'hr_payroll'],
            'billing_cycle' => 'annual',
        ])->assertRedirect('/');

        $tenant = Tenant::where('name', 'Annual Deal Store')->firstOrFail();
        $this->assertSame('annual', $tenant->billing_cycle);
        $this->assertSame(20.0, (float) $tenant->monthly_fee_usd);
        $this->assertSame(720000.0, (float) $tenant->pending_bill_ugx);
    }

    public function test_superadmin_can_manage_client_modules_and_billing_from_saas_panel(): void
    {
        $superadmin = User::factory()->create([
            'role' => 'superadmin',
            'tenant_id' => null,
        ]);

        $tenant = Tenant::create([
            'name' => 'Safari Lodge',
            'business_type' => 'restaurant',
            'subscription_status' => 'active',
            'billing_cycle' => 'monthly',
            'selected_modules' => ['core_pos', 'restaurant'],
        ]);

        $tenant->tenantModules()->createMany([
            ['module_key' => 'core_pos', 'is_enabled' => true, 'price_ugx' => 38000],
            ['module_key' => 'restaurant', 'is_enabled' => true, 'price_ugx' => 76000],
        ]);

        $this->actingAs($superadmin)
            ->get(route('saas'))
            ->assertOk()
            ->assertSee('Manage Package &amp; Modules', false)
            ->assertSee('id="saas-client-modal"', false);

        $this->actingAs($superadmin)
            ->post(route('saas.clients.subscription', $tenant), [
                'modules' => ['core_pos', 'hotel'],
                'billing_cycle' => 'annual',
                'subscription_ends_at' => now()->addYear()->format('Y-m-d'),
            ])
            ->assertRedirect(route('saas'));

        $tenant->refresh();
        $this->assertSame('annual', $tenant->billing_cycle);
        $this->assertTrue($tenant->canAccess('room_booking'));
        $this->assertFalse($tenant->canAccess('restaurant_pos'));
        $this->assertGreaterThan(0, (float) $tenant->monthly_fee_usd);
        $this->assertGreaterThan(0, (float) $tenant->pending_bill_ugx);
    }
}
