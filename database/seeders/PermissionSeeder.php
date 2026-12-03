<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Services\AccessProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Creates the global permissions from the code catalogue. Safe to run again
 * after adding a permission to App\Support\Access\Permissions; it also
 * refreshes the Business Admin role of every business.
 */
class PermissionSeeder extends Seeder
{
    public function run(AccessProvisioner $access, TenantContext $tenant): void
    {
        $access->syncPermissions();

        // Give every existing business admin role the new permissions.
        $tenant->withoutTenancy(function () use ($access): void {
            Business::query()->each(fn (Business $business) => $access->provisionRoles($business));
        });
    }
}
