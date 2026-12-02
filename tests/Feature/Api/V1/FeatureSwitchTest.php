<?php

namespace Tests\Feature\Api\V1;

use App\Models\Business;
use App\Support\Access\RoleTemplates;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class FeatureSwitchTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    public function test_every_option_is_on_by_default(): void
    {
        $business = $this->business('Alpha Suits');

        foreach (Features::keys() as $key) {
            $this->assertTrue($business->featureEnabled($key), $key);
        }
        $this->assertSame(count(Features::keys()), count($business->features()));
    }

    public function test_the_super_admin_switches_options_off_and_on(): void
    {
        $business = $this->business('Alpha Suits');
        Sanctum::actingAs($this->superAdmin());

        $this->putJson("/api/v1/admin/businesses/{$business->id}", [
            'features' => ['expenses' => false, 'credit_sales' => false, 'manufacturing' => false],
        ])
            ->assertOk()
            ->assertJsonPath('data.features.expenses', false)
            ->assertJsonPath('data.features.credit_sales', false)
            ->assertJsonPath('data.features.discounts', true)
            ->assertJsonPath('data.manufacturing_enabled', false);

        $fresh = $business->fresh();
        $this->assertFalse($fresh->featureEnabled(Features::EXPENSES));
        $this->assertFalse($fresh->manufacturingEnabled());

        $this->putJson("/api/v1/admin/businesses/{$business->id}", ['features' => ['expenses' => true]])
            ->assertOk()
            ->assertJsonPath('data.features.expenses', true)
            ->assertJsonPath('data.features.credit_sales', false);
    }

    public function test_an_unknown_option_is_rejected(): void
    {
        $business = $this->business('Alpha Suits');
        Sanctum::actingAs($this->superAdmin());

        $this->putJson("/api/v1/admin/businesses/{$business->id}", ['features' => ['flying_cars' => true]])
            ->assertUnprocessable();
    }

    public function test_a_business_can_start_with_options_off(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/v1/admin/businesses', [
            'name' => 'Gamma Suits',
            'features' => ['commission' => false],
            'admin' => ['name' => 'Owner', 'email' => 'owner@gamma.test', 'password' => 'secret-pass'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.features.commission', false)
            ->assertJsonPath('data.features.expenses', true);
    }

    public function test_the_app_sees_its_business_options_when_signed_in(): void
    {
        $business = $this->business('Alpha Suits');
        $business->setFeature(Features::DISCOUNTS, false);
        $business->save();
        $user = $this->userWithRole($business, RoleTemplates::WAREHOUSE);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.business.features.discounts', false)
            ->assertJsonPath('data.business.features.expenses', true);
    }

    public function test_a_route_behind_a_switched_off_option_is_refused(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant', 'feature:expenses'])
            ->get('/api/v1/_probe', fn () => response()->json(['ok' => true]));

        $business = $this->business('Alpha Suits');
        $user = $this->userWithRole($business, RoleTemplates::BUSINESS_ADMIN);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/_probe')->assertOk();

        $this->setFeature($business, Features::EXPENSES, false);
        // A new request loads the user and business afresh.
        Sanctum::actingAs($user->fresh());

        $this->getJson('/api/v1/_probe')
            ->assertForbidden()
            ->assertJsonPath('message', 'This option is not enabled for your business.');
    }

    public function test_one_business_switching_an_option_off_does_not_affect_another(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant', 'feature:expenses'])
            ->get('/api/v1/_probe', fn () => response()->json(['ok' => true]));

        $a = $this->business('Alpha Suits');
        $b = $this->business('Beta Suits');
        $this->setFeature($a, Features::EXPENSES, false);

        Sanctum::actingAs($this->userWithRole($b, RoleTemplates::BUSINESS_ADMIN));
        $this->getJson('/api/v1/_probe')->assertOk();
    }

    public function test_the_dashboard_saves_options_from_the_edit_page(): void
    {
        $business = $this->business('Alpha Suits');
        $root = $this->superAdmin();

        $this->actingAs($root)->get(route('platform.businesses.edit', $business))
            ->assertOk()
            ->assertSee('Options')
            ->assertSee('Credit sales');

        $this->actingAs($root)->put(route('platform.businesses.update', $business), [
            'name' => 'Alpha Suits',
            'features' => ['credit_sales' => '0', 'expenses' => '1', 'manufacturing' => '0'],
        ])->assertRedirect();

        $fresh = Business::query()->findOrFail($business->id);
        $this->assertFalse($fresh->featureEnabled(Features::CREDIT_SALES));
        $this->assertTrue($fresh->featureEnabled(Features::EXPENSES));
        $this->assertFalse($fresh->manufacturingEnabled());
    }

    private function setFeature(Business $business, string $key, bool $enabled): void
    {
        $business->setFeature($key, $enabled);
        $business->save();
    }
}
