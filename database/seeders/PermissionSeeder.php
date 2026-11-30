<?php

namespace Database\Seeders;

use App\Services\AccessProvisioner;
use Illuminate\Database\Seeder;

/**
 * Creates the global permissions from the code catalogue. Safe to run again
 * after adding a permission to App\Support\Access\Permissions.
 */
class PermissionSeeder extends Seeder
{
    public function run(AccessProvisioner $access): void
    {
        $access->syncPermissions();
    }
}
