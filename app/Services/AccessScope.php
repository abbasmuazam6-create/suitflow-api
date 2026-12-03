<?php

namespace App\Services;

use App\Models\Representative;
use App\Models\User;

/**
 * Representatives see only their own stock, customers and accounts, unless
 * their permissions say they may see everyone's. People who are not linked to
 * a representative record (warehouse, accountant, admin) are not restricted
 * by this; their permissions alone decide.
 */
class AccessScope
{
    /**
     * The representative whose records this user is limited to, or null when
     * the user is not limited. Must run inside a request or `runAs`, so the
     * lookup stays inside the user's business.
     */
    public function representativeId(User $user, string ...$seeAllPermissions): ?int
    {
        foreach ($seeAllPermissions as $permission) {
            if ($user->can($permission)) {
                return null;
            }
        }

        $id = Representative::query()->where('user_id', $user->getKey())->value('id');

        return $id === null ? null : (int) $id;
    }
}
