<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Services\AccessProvisioner;
use App\Services\ProductionStageService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Creates the global permissions from the code catalogue. Safe to run again
 * after adding a permission to App\Support\Access\Permissions; it also
 * refreshes the Business Admin role of every business.
 */
class PermissionSeeder extends Seeder
{
    public function run(AccessProvisioner $access, TenantContext $tenant, ProductionStageService $stages): void
    {
        $access->syncPermissions();

        // Give every existing business the new permissions and its starting stages.
        $tenant->withoutTenancy(function () use ($access, $stages): void {
            Business::query()->each(function (Business $business) use ($access, $stages): void {
                $access->provisionRoles($business);
                $stages->seedDefaults($business);
            });
        });
    }
}
