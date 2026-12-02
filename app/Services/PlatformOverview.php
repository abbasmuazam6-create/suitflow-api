<?php

namespace App\Services;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use App\Support\Access\RoleTemplates;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * What the platform super admin sees on the overview page: a few figures and
 * the things that need attention.
 */
class PlatformOverview
{
    /**
     * @return array{businesses_active: int, businesses_suspended: int, users_active: int, users_disabled: int}
     */
    public function figures(): array
    {
        return [
            'businesses_active' => Business::query()->where('status', BusinessStatus::Active->value)->count(),
            'businesses_suspended' => Business::query()->where('status', BusinessStatus::Suspended->value)->count(),
            'users_active' => User::query()->where('is_super_admin', false)->where('is_active', true)->count(),
            'users_disabled' => User::query()->where('is_super_admin', false)->where('is_active', false)->count(),
        ];
    }

    /**
     * Businesses where nobody can sign in as Business Admin: no user holds the
     * admin role, or every holder is disabled. The super admin can fix these by
     * adding an admin.
     *
     * @return Collection<int, Business>
     */
    public function businessesWithoutActiveAdmin(int $limit = 8): Collection
    {
        $pivot = config('permission.table_names.model_has_roles');
        $roles = config('permission.table_names.roles');
        $team = config('permission.column_names.team_foreign_key');

        return Business::query()
            ->whereNotExists(function (QueryBuilder $query) use ($pivot, $roles, $team): void {
                $query->selectRaw('1')
                    ->from('users')
                    ->join($pivot, "{$pivot}.model_id", '=', 'users.id')
                    ->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
                    ->whereColumn('users.business_id', 'businesses.id')
                    ->where('users.is_active', true)
                    ->where("{$pivot}.model_type", (new User)->getMorphClass())
                    ->whereColumn("{$pivot}.{$team}", 'businesses.id')
                    ->where("{$roles}.key", RoleTemplates::BUSINESS_ADMIN);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, Business>
     */
    public function newestBusinesses(int $limit = 5): Collection
    {
        return Business::query()
            ->withCount('users')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
