<?php

namespace Tests\Concerns;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use App\Services\AccessProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * Test helpers: businesses with their template roles, and users holding a role.
 */
trait CreatesBusinesses
{
    protected function business(string $name): Business
    {
        $business = Business::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'status' => BusinessStatus::Active,
        ]);

        app(AccessProvisioner::class)->provisionRoles($business);

        return $business;
    }

    protected function templateRole(Business $business, string $key): Role
    {
        return app(AccessProvisioner::class)->templateRole($business, $key);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function userWithRole(Business $business, string $roleKey, array $attributes = []): User
    {
        $user = new User(array_merge([
            'name' => 'Test User',
            'email' => Str::lower(Str::random(10)).'@example.com',
            'password' => 'secret-pass',
        ], $attributes));
        $user->business_id = $business->id;
        $user->save();

        $role = $this->templateRole($business, $roleKey);

        app(TenantContext::class)->runAs($business, fn () => $user->assignRole($role));

        return User::query()->findOrFail($user->id);
    }

    protected function superAdmin(): User
    {
        $admin = new User([
            'name' => 'Root',
            'email' => 'root@example.com',
            'password' => 'secret-pass',
        ]);
        $admin->is_super_admin = true;
        $admin->save();

        // Reload so column defaults (is_active) are present, as they are for a
        // user loaded from the database in a real request.
        return User::query()->findOrFail($admin->id);
    }

    /**
     * Sign in as a fresh copy of the user, the way a new request would load
     * them (so business options changed in the test are seen).
     */
    protected function as(User $user): static
    {
        Sanctum::actingAs(User::query()->findOrFail($user->id));

        return $this;
    }

    protected function feature(Business $business, string $key, bool $enabled): void
    {
        $business->setFeature($key, $enabled);
        $business->save();
    }
}
