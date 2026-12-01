<?php

namespace App\Policies;

use App\Models\User;
use App\Services\RoleService;
use App\Support\Access\Permissions;

/**
 * Users of a business are visible and editable only by users of that same
 * business who hold the matching permission. The super admin has no business
 * and is handled by Gate::before.
 *
 * Managing a Business Admin takes a Business Admin: a user who merely holds
 * users.manage cannot edit, disable or re-role an admin, so the permission
 * cannot be used to take over a business.
 */
class UserPolicy
{
    public function __construct(private readonly RoleService $roles) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can(Permissions::USERS_VIEW);
    }

    public function view(User $actor, User $target): bool
    {
        return $this->sameBusiness($actor, $target) && $actor->can(Permissions::USERS_VIEW);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permissions::USERS_MANAGE);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->canManage($actor, $target);
    }

    public function disable(User $actor, User $target): bool
    {
        return $this->canManage($actor, $target);
    }

    public function enable(User $actor, User $target): bool
    {
        return $this->canManage($actor, $target);
    }

    public function assignRoles(User $actor, User $target): bool
    {
        return $this->canManage($actor, $target);
    }

    private function canManage(User $actor, User $target): bool
    {
        return $this->sameBusiness($actor, $target)
            && $actor->can(Permissions::USERS_MANAGE)
            && ($this->roles->isBusinessAdmin($actor) || ! $this->roles->isBusinessAdmin($target));
    }

    private function sameBusiness(User $actor, User $target): bool
    {
        return $actor->business_id !== null
            && (int) $actor->business_id === (int) $target->business_id;
    }
}
