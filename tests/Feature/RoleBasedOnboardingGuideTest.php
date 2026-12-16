<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleBasedOnboardingGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_cashier_receive_role_appropriate_onboarding_tour_targets(): void
    {
        $tenant = Tenant::create([
            'name' => 'Guide Test Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
            'selected_modules' => ['core_pos', 'hr_payroll'],
        ]);

        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'onboarding_completed_at' => null,
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'onboarding_completed_at' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('sales'))
            ->assertOk()
            ->assertSee('id="topbar-tour-btn"', false)
            ->assertSee('id="tour-card"', false)
            ->assertSee('data-tour="settings"', false)
            ->assertSee('data-tour="users"', false)
            ->assertSee('data-tour="pos"', false)
            ->assertSee('const onboardingCompleted = false;', false);

        $this->actingAs($cashier)
            ->get(route('cashier.dashboard'))
            ->assertOk()
            ->assertSee('id="topbar-tour-btn"', false)
            ->assertSee('data-tour="pos"', false)
            ->assertSee('data-tour="cashier-dashboard"', false)
            ->assertDontSee('data-tour="settings"', false)
            ->assertDontSee('data-tour="users"', false);
    }

    public function test_user_can_complete_and_reset_onboarding_guide(): void
    {
        $tenant = Tenant::create([
            'name' => 'Guide Persist Store',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'cashier',
            'onboarding_completed_at' => null,
        ]);

        $this->actingAs($user)
            ->postJson(route('onboarding.complete'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $user->refresh();
        $this->assertNotNull($user->onboarding_completed_at);

        $this->actingAs($user)
            ->get(route('cashier.dashboard'))
            ->assertOk()
            ->assertSee('const onboardingCompleted = true;', false);

        $this->actingAs($user)
            ->postJson(route('onboarding.reset'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $user->refresh();
        $this->assertNull($user->onboarding_completed_at);
    }
}
