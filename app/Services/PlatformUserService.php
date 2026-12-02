<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use App\Support\LikePattern;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * User management for the platform super admin, across every business.
 *
 * The super admin has no business of their own, so each operation runs inside
 * the business of the user it touches (TenantContext::runAs) and reuses
 * UserService and RoleService. Super admins themselves are never listed or
 * changed here.
 */
class PlatformUserService
{
    public function __construct(
        private readonly UserService $users,
        private readonly RoleService $roles,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(?int $businessId, ?string $search, ?bool $active, int $perPage = 25): LengthAwarePaginator
    {
        return $this->people()
            ->with('business')
            ->when($businessId !== null, fn ($query) => $query->where('business_id', $businessId))
            ->when($search !== null && $search !== '', function ($query) use ($search) {
                $like = LikePattern::contains($search);

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($active !== null, fn ($query) => $query->where('is_active', $active))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * A business user, or a 404. Super admins are not found here.
     */
    public function find(int $userId): User
    {
        return $this->people()->with('business')->findOrFail($userId);
    }

    /**
     * Role names of many users at once (one query), keyed by user id.
     *
     * @param  iterable<User>  $users
     * @return array<int, list<string>>
     */
    public function roleNames(iterable $users): array
    {
        $ids = collect($users)->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        $pivot = config('permission.table_names.model_has_roles');
        $roles = config('permission.table_names.roles');

        $rows = DB::table($pivot)
            ->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
            ->where("{$pivot}.model_type", (new User)->getMorphClass())
            ->whereIn("{$pivot}.model_id", $ids)
            ->orderBy("{$roles}.name")
            ->get(["{$pivot}.model_id as user_id", "{$roles}.name as role_name"]);

        $names = [];

        foreach ($rows as $row) {
            $names[(int) $row->user_id][] = $row->role_name;
        }

        return $names;
    }

    /**
     * Ids of the roles a user holds in their own business.
     *
     * @return list<int>
     */
    public function roleIds(User $user): array
    {
        $pivot = config('permission.table_names.model_has_roles');
        $team = config('permission.column_names.team_foreign_key');

        return DB::table($pivot)
            ->where("{$pivot}.model_type", (new User)->getMorphClass())
            ->where("{$pivot}.model_id", $user->getKey())
            ->where("{$pivot}.{$team}", $user->business_id)
            ->pluck("{$pivot}.role_id")
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Every business's roles, for the role pickers: [business id => [role, ...]].
     *
     * @return array<int, list<array{id: int, name: string, key: ?string}>>
     */
    public function rolesByBusiness(): array
    {
        return Role::query()
            ->where('guard_name', AccessProvisioner::GUARD)
            ->whereNotNull('business_id')
            ->orderBy('name')
            ->get(['id', 'name', 'key', 'business_id'])
            ->groupBy('business_id')
            ->map(fn ($roles) => $roles
                ->map(fn ($role) => ['id' => (int) $role->id, 'name' => $role->name, 'key' => $role->key])
                ->values()
                ->all())
            ->all();
    }

    /**
     * Add a user to a business, optionally with roles.
     *
     * @param  array{name: string, email?: ?string, phone?: ?string, password: string}  $data
     * @param  list<int>  $roleIds
     */
    public function create(Business $business, array $data, array $roleIds, User $actor): User
    {
        return $this->tenant->runAs(
            $business,
            fn () => $this->users->create((int) $business->getKey(), $data, $roleIds, $actor),
        );
    }

    /**
     * Change a user's details and replace their roles. A blank password keeps
     * the current one.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $roleIds
     */
    public function update(User $user, array $data, array $roleIds, User $actor): User
    {
        if (($data['password'] ?? null) === null) {
            unset($data['password']);
        }

        $businessId = (int) $user->business_id;

        return $this->tenant->runAs($businessId, function () use ($user, $data, $roleIds, $actor, $businessId): User {
            return DB::transaction(function () use ($user, $data, $roleIds, $actor, $businessId): User {
                $this->users->update($user, $data, $actor);
                $this->roles->assign($user, $roleIds, $businessId, $actor);

                return $user->load('business');
            });
        });
    }

    public function disable(User $user, User $actor): User
    {
        return $this->tenant->runAs(
            (int) $user->business_id,
            fn () => $this->users->disable($user, $actor),
        );
    }

    public function enable(User $user): User
    {
        return $this->tenant->runAs(
            (int) $user->business_id,
            fn () => $this->users->enable($user),
        );
    }

    /**
     * Assign a user to a different business.
     *
     * Roles belong to a business, so the old roles are removed and the chosen
     * roles of the new business are given instead. The user is signed out
     * everywhere. The only active Business Admin of a business cannot be moved
     * away, so a business is never left without one by accident.
     *
     * @param  list<int>  $roleIds  roles of the new business
     */
    public function move(User $user, Business $target, array $roleIds, User $actor): User
    {
        $fromId = (int) $user->business_id;

        if ($fromId === (int) $target->getKey()) {
            throw ValidationException::withMessages([
                'target_business_id' => ['This user already belongs to that business.'],
            ]);
        }

        if ($user->is_active && $this->roles->isBusinessAdmin($user) && ! $this->roles->hasOtherActiveBusinessAdmin($user)) {
            throw ValidationException::withMessages([
                'target_business_id' => ['This user is the only active Business Admin of their current business. Make someone else an admin there first.'],
            ]);
        }

        DB::transaction(function () use ($user, $target, $roleIds, $actor, $fromId): void {
            $this->tenant->runAs($fromId, fn () => $user->syncRoles([]));
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->tokens()->delete();

            $user->business_id = $target->getKey();
            $user->save();

            $this->roles->assign($user, $roleIds, (int) $target->getKey(), $actor);
        });

        return $user->load('business');
    }

    /**
     * Business users only: the super admin is not managed from this screen.
     *
     * @return Builder<User>
     */
    private function people(): Builder
    {
        return User::query()->where('is_super_admin', false)->whereNotNull('business_id');
    }
}
