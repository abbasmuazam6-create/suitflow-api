<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Support\Access\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class PlatformAccessTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        foreach (['/admin', '/admin/businesses', '/admin/users', '/admin/businesses/create', '/admin/users/create'] as $url) {
            $this->get($url)->assertRedirect(route('platform.login'));
        }
    }

    public function test_the_sign_in_page_renders(): void
    {
        $this->get(route('platform.login'))
            ->assertOk()
            ->assertSee('Email or phone');
    }

    public function test_the_super_admin_signs_in_and_out(): void
    {
        $admin = $this->superAdmin();

        $this->post(route('platform.login.store'), ['login' => 'root@example.com', 'password' => 'secret-pass'])
            ->assertRedirect(route('platform.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->post(route('platform.logout'))->assertRedirect(route('platform.login'));
        $this->assertGuest();
    }

    public function test_a_signed_in_super_admin_is_sent_away_from_the_sign_in_page(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('platform.login'))
            ->assertRedirect(route('platform.dashboard'));
    }

    public function test_wrong_credentials_and_business_users_get_the_same_message(): void
    {
        $this->superAdmin();
        $business = $this->business('Alpha Suits');
        $this->userWithRole($business, RoleTemplates::BUSINESS_ADMIN, ['email' => 'owner@example.com']);

        $message = 'These credentials do not match our records.';

        $this->post(route('platform.login.store'), ['login' => 'root@example.com', 'password' => 'wrong-pass'])
            ->assertSessionHasErrors(['login' => $message]);
        $this->post(route('platform.login.store'), ['login' => 'nobody@example.com', 'password' => 'secret-pass'])
            ->assertSessionHasErrors(['login' => $message]);
        $this->post(route('platform.login.store'), ['login' => 'owner@example.com', 'password' => 'secret-pass'])
            ->assertSessionHasErrors(['login' => $message]);

        $this->assertGuest();
    }

    public function test_a_disabled_super_admin_cannot_sign_in(): void
    {
        $admin = $this->superAdmin();
        $admin->forceFill(['is_active' => false])->save();

        $this->post(route('platform.login.store'), ['login' => 'root@example.com', 'password' => 'secret-pass'])
            ->assertSessionHasErrors(['login' => 'This account has been disabled.']);
        $this->assertGuest();
    }

    public function test_sign_in_attempts_are_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('platform.login.store'), ['login' => 'root@example.com', 'password' => 'wrong-pass'])
                ->assertSessionHasErrors('login');
        }

        $this->post(route('platform.login.store'), ['login' => 'root@example.com', 'password' => 'wrong-pass'])
            ->assertStatus(429);
    }

    public function test_business_users_cannot_open_the_dashboard(): void
    {
        $business = $this->business('Alpha Suits');
        $admin = $this->userWithRole($business, RoleTemplates::BUSINESS_ADMIN);

        foreach (['/admin', '/admin/businesses', '/admin/users'] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }

        $this->actingAs($admin)
            ->post(route('platform.businesses.suspend', $business))
            ->assertForbidden();
    }

    public function test_the_dashboard_shows_the_figures_and_businesses_without_an_admin(): void
    {
        $alpha = $this->business('Alpha Suits');
        $beta = $this->business('Beta Suits');
        $this->userWithRole($alpha, RoleTemplates::BUSINESS_ADMIN);
        $this->userWithRole($alpha, RoleTemplates::WAREHOUSE, ['is_active' => false]);

        $this->actingAs($this->superAdmin())
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertViewHas('figures', [
                'businesses_active' => 2,
                'businesses_suspended' => 0,
                'users_active' => 1,
                'users_disabled' => 1,
            ])
            ->assertViewHas('withoutAdmin', fn ($list) => $list->pluck('id')->all() === [$beta->id]);
    }

    public function test_the_super_admin_is_not_counted_as_a_business_user(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('platform.dashboard'))
            ->assertViewHas('figures', fn ($figures) => $figures['users_active'] === 0);

        $this->assertSame(1, User::query()->where('is_super_admin', true)->count());
    }
}
