<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Access\Permissions;
use Spatie\Permission\Models\Role;

/**
 * Roles of a business are visible and editable only by users of that business
 * who hold the matching permission. The super admin bypasses this through
 * Gate::before.
 */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::ROLES_VIEW);
    }

    public function view(User $user, Role $role): bool
    {
        return $this->sameBusiness($user, $role) && $user->can(Permissions::ROLES_VIEW);
    }

    public function create(User $user): bool
    {
        return $user->can(Permissions::ROLES_MANAGE);
    }

    public function update(User $user, Role $role): bool
    {
        return $this->sameBusiness($user, $role) && $user->can(Permissions::ROLES_MANAGE);
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->sameBusiness($user, $role) && $user->can(Permissions::ROLES_MANAGE);
    }

    private function sameBusiness(User $user, Role $role): bool
    {
        return $user->business_id !== null
            && (int) $user->business_id === (int) $role->business_id;
    }
}
