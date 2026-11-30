<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Access\Permissions;

/**
 * Only the abilities needed so far; user management (create, edit, disable)
 * adds the rest.
 */
class UserPolicy
{
    public function assignRoles(User $actor, User $target): bool
    {
        return $actor->business_id !== null
            && (int) $actor->business_id === (int) $target->business_id
            && $actor->can(Permissions::USERS_MANAGE);
    }
}
