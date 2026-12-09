<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginFeaturedProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_featured_slider_rotates_products_across_clients_with_location_and_contact(): void
    {
        $clientBeta = Tenant::create([
            'name' => 'Client Beta',
            'business_name' => 'Client Beta Mart',
            'location' => 'Entebbe Mall',
            'phone' => '+256700333444',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        // Older products for Client Beta
        for ($i = 1; $i <= 2; $i++) {
            Product::create([
                'tenant_id' => $clientBeta->id,
                'name' => "Beta Item {$i}",
                'category' => 'General',
                'sold_by' => 'unit',
                'base_unit' => 'pcs',
                'sku' => "BETA-{$i}",
                'price' => 5000 * $i,
                'cost' => 2500,
                'quantity' => 10,
                'low_stock_threshold' => 2,
                'is_active' => true,
                'image_path' => "products/beta{$i}.jpg",
            ]);
        }

        $clientAlpha = Tenant::create([
            'name' => 'Client Alpha',
            'business_name' => 'Client Alpha Store',
            'location' => 'Kampala Road',
            'phone' => '+256700111222',
            'business_type' => 'retail',
            'subscription_status' => 'active',
        ]);

        // Newer products for Client Alpha
        for ($i = 1; $i <= 4; $i++) {
            Product::create([
                'tenant_id' => $clientAlpha->id,
                'name' => "Alpha Item {$i}",
                'category' => 'General',
                'sold_by' => 'unit',
                'base_unit' => 'pcs',
                'sku' => "ALPHA-{$i}",
                'price' => 10000 * $i,
                'cost' => 5000,
                'quantity' => 20,
                'low_stock_threshold' => 2,
                'is_active' => true,
                'image_path' => "products/alpha{$i}.jpg",
            ]);
        }

        $response = $this->get(route('login'));
        $response->assertOk();

        $sliderProducts = $response->viewData('sliderProducts');
        $this->assertGreaterThanOrEqual(4, $sliderProducts->count());

        $tenantIds = $sliderProducts->pluck('tenant_id')->unique()->values();
        $this->assertTrue($tenantIds->contains($clientAlpha->id));
        $this->assertTrue($tenantIds->contains($clientBeta->id));
        $this->assertNotSame($sliderProducts[0]->tenant_id, $sliderProducts[1]->tenant_id);

        $response->assertSee('Client Alpha Store');
        $response->assertSee('Client Beta Mart');
        $response->assertSee('Kampala Road');
        $response->assertSee('Entebbe Mall');
        $response->assertSee('+256700111222');
        $response->assertSee('+256700333444');
    }

    public function test_public_storage_fallback_serves_uploaded_logos_and_blocks_traversal(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        \Illuminate\Support\Facades\Storage::disk('public')->put('logos/test-logo.png', $pngBytes);

        $this->get('/storage/logos/test-logo.png')
            ->assertOk();

        $this->get('/storage/../.env')
            ->assertStatus(404);
    }
}
