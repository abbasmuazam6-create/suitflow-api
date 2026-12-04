<?php

namespace Tests\Feature\Seeding;

use App\Models\ProductionStage;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBusinesses;
use Tests\TestCase;

class SeedersTest extends TestCase
{
    use CreatesBusinesses, RefreshDatabase;

    public function test_permission_seeder_updates_existing_businesses(): void
    {
        $business = $this->business('Alpha Suits');

        $this->seed(PermissionSeeder::class);

        $count = app(TenantContext::class)->runAs($business, fn () => ProductionStage::query()->count());
        $this->assertGreaterThan(0, $count);

        // running it again changes nothing
        $this->seed(PermissionSeeder::class);
        $this->assertSame($count, app(TenantContext::class)->runAs($business, fn () => ProductionStage::query()->count()));
    }

    public function test_plain_db_seed_creates_the_super_admin_and_no_test_user(): void
    {
        config(['suitflow.super_admin' => ['name' => 'Root', 'email' => 'Root@Example.com', 'password' => 'a-long-password']]);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(User::query()->where('email', 'root@example.com')->firstOrFail()->is_super_admin);
        $this->assertSame(1, User::query()->count());
    }
}
