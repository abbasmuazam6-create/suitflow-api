<?php

namespace App\Services;

use App\Models\Business;
use App\Support\Access\Permissions;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the global permissions and a business's starting roles.
 *
 * Both operations are idempotent: running them again never duplicates rows and
 * never overwrites changes a business made to its own roles (except the
 * business admin role, which always keeps every permission).
 */
class AccessProvisioner
{
    public const GUARD = 'web';

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * Make sure every permission in the code catalogue exists.
     */
    public function syncPermissions(): void
    {
        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, self::GUARD);
        }

        $this->registrar->forgetCachedPermissions();
    }

    /**
     * Create the template roles for a business. Call this when the business
     * is created (and again after new permissions are added, to refresh the
     * business admin role).
     */
    public function provisionRoles(Business $business): void
    {
        $this->syncPermissions();

        $this->tenant->runAs($business, function () use ($business): void {
            foreach (RoleTemplates::all() as $key => $template) {
                $role = Role::query()->firstOrCreate(
                    [
                        'business_id' => $business->getKey(),
                        'key' => $key,
                        'guard_name' => self::GUARD,
                    ],
                    ['name' => $template['name']],
                );

                if ($role->wasRecentlyCreated || $key === RoleTemplates::BUSINESS_ADMIN) {
                    $role->syncPermissions($template['permissions']);
                }
            }
        });

        $this->registrar->forgetCachedPermissions();
    }

    /**
     * The template role of a business, for example the business admin role to
     * give the first user of a new business.
     */
    public function templateRole(Business $business, string $key): Role
    {
        return Role::query()
            ->where('business_id', $business->getKey())
            ->where('key', $key)
            ->where('guard_name', self::GUARD)
            ->firstOrFail();
    }
}
