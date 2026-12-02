<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access\RoleTemplates;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Role management inside one business.
 *
 * Spatie's Role model is not tenant-scoped (it has to see every business's
 * roles when it builds its permission cache), so every lookup here filters on
 * business_id explicitly. Always load and assign roles through this service,
 * never with Role::find() or $user->assignRole() on an id that came from a
 * request.
 */
class RoleService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return LengthAwarePaginator<int, Role>
     */
    public function paginate(int $businessId, int $perPage = 25): LengthAwarePaginator
    {
        return $this->query($businessId)
            ->with('permissions')
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * Find a role of this business or fail with a 404 (also for roles of any
     * other business).
     */
    public function find(int $businessId, int $roleId): Role
    {
        return $this->query($businessId)
            ->with('permissions')
            ->findOrFail($roleId);
    }

    /**
     * @param  list<string>  $permissions
     */
    public function create(int $businessId, string $name, array $permissions = []): Role
    {
        return $this->tenant->runAs($businessId, function () use ($businessId, $name, $permissions): Role {
            $role = Role::create([
                'name' => $name,
                'guard_name' => AccessProvisioner::GUARD,
                'business_id' => $businessId,
            ]);

            $role->syncPermissions($permissions);

            return $role->load('permissions');
        });
    }

    /**
     * @param  list<string>|null  $permissions  null leaves the permissions as they are
     */
    public function update(Role $role, ?string $name, ?array $permissions): Role
    {
        if ($permissions !== null && $role->key === RoleTemplates::BUSINESS_ADMIN) {
            throw ValidationException::withMessages([
                'permissions' => ['The Business Admin role always keeps every permission.'],
            ]);
        }

        $this->tenant->runAs((int) $role->business_id, function () use ($role, $name, $permissions): void {
            if ($name !== null) {
                $role->update(['name' => $name]);
            }

            if ($permissions !== null) {
                $role->syncPermissions($permissions);
            }
        });

        return $role->load('permissions');
    }

    public function delete(Role $role): void
    {
        if ($role->key === RoleTemplates::BUSINESS_ADMIN) {
            throw ValidationException::withMessages([
                'role' => ['The Business Admin role cannot be deleted.'],
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => ['This role is still assigned to users. Move them to another role first.'],
            ]);
        }

        $role->delete();
    }

    /**
     * Replace the roles of a user of this business.
     *
     * Every role id must belong to the same business as the user; a role of
     * another business is rejected, never silently ignored.
     *
     * When the person making the change is given, only a Business Admin (or the
     * platform super admin) may grant or remove the Business Admin role
     * (otherwise anyone who can manage users could make themselves an admin).
     *
     * @param  list<int>  $roleIds
     */
    public function assign(User $user, array $roleIds, int $businessId, ?User $actor = null): void
    {
        if ((int) $user->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'user' => ['This user does not belong to your business.'],
            ]);
        }

        $ids = array_values(array_unique(array_map('intval', $roleIds)));
        $roles = $this->query($businessId)->whereIn('id', $ids)->get();

        if ($roles->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'roles' => ['One or more roles do not belong to this business.'],
            ]);
        }

        $this->guardAdminRole($user, $roles, $businessId, $actor);

        $this->tenant->runAs($businessId, function () use ($user, $roles): void {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->syncRoles($roles->all());
            $user->unsetRelation('roles')->unsetRelation('permissions');
        });
    }

    /**
     * Does this user hold the Business Admin role of their business?
     */
    public function isBusinessAdmin(User $user): bool
    {
        if ($user->business_id === null) {
            return false;
        }

        return $this->adminHolders((int) $user->business_id)
            ->whereKey($user->getKey())
            ->exists();
    }

    /**
     * Is there an active Business Admin in the user's business besides them?
     */
    public function hasOtherActiveBusinessAdmin(User $user): bool
    {
        return $this->adminHolders((int) $user->business_id)
            ->where('is_active', true)
            ->whereKeyNot($user->getKey())
            ->exists();
    }

    /**
     * Rules for changing who is a Business Admin:
     * - only a Business Admin can grant or remove the role;
     * - an active business must keep at least one active Business Admin, so
     *   the last one cannot give the role up.
     *
     * @param  Collection<int, Role>  $newRoles
     */
    private function guardAdminRole(User $user, Collection $newRoles, int $businessId, ?User $actor): void
    {
        $adminRoleId = $this->query($businessId)
            ->where('key', RoleTemplates::BUSINESS_ADMIN)
            ->value('id');

        if ($adminRoleId === null) {
            return;
        }

        $willBeAdmin = $newRoles->contains('id', $adminRoleId);
        $isAdmin = $this->isBusinessAdmin($user);

        if ($willBeAdmin === $isAdmin) {
            return;
        }

        if ($actor !== null && ! $actor->is_super_admin && ! $this->isBusinessAdmin($actor)) {
            throw ValidationException::withMessages([
                'roles' => ['Only a Business Admin can grant or remove the Business Admin role.'],
            ]);
        }

        if ($isAdmin && $user->is_active && ! $this->hasOtherActiveBusinessAdmin($user)) {
            throw ValidationException::withMessages([
                'roles' => ['A business must keep at least one active Business Admin.'],
            ]);
        }
    }

    /**
     * Users of a business that hold its Business Admin role.
     *
     * @return Builder<User>
     */
    private function adminHolders(int $businessId): Builder
    {
        $pivot = config('permission.table_names.model_has_roles');
        $roles = config('permission.table_names.roles');
        $team = config('permission.column_names.team_foreign_key');

        return User::query()
            ->forBusiness($businessId)
            ->whereExists(function (QueryBuilder $query) use ($pivot, $roles, $team, $businessId): void {
                $query->selectRaw('1')
                    ->from($pivot)
                    ->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
                    ->whereColumn("{$pivot}.model_id", 'users.id')
                    ->where("{$pivot}.model_type", (new User)->getMorphClass())
                    ->where("{$pivot}.{$team}", $businessId)
                    ->where("{$roles}.key", RoleTemplates::BUSINESS_ADMIN);
            });
    }

    /**
     * @return Builder<Role>
     */
    private function query(int $businessId): Builder
    {
        return Role::query()
            ->where('business_id', $businessId)
            ->where('guard_name', AccessProvisioner::GUARD);
    }
}
