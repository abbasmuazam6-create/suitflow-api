<?php

namespace App\Services;

use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * User management inside one business.
 *
 * User is not tenant-scoped (it is loaded during authentication), so every
 * lookup here goes through User::forBusiness(). A user of another business is
 * simply not found. Roles are always changed through RoleService.
 *
 * Callers run inside the tenant middleware: the roles relation is read for the
 * current business (the permission team).
 */
class UserService
{
    public function __construct(private readonly RoleService $roles) {}

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(
        int $businessId,
        ?string $search = null,
        ?bool $active = null,
        ?int $roleId = null,
        int $perPage = 25,
    ): LengthAwarePaginator {
        return User::query()
            ->forBusiness($businessId)
            ->with('roles')
            ->when($search !== null && $search !== '', function ($query) use ($search) {
                $like = LikePattern::contains($search);

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($active !== null, fn ($query) => $query->where('is_active', $active))
            ->when($roleId !== null, function ($query) use ($roleId) {
                $query->whereHas('roles', fn ($roles) => $roles->where('roles.id', $roleId));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * A user of this business, or a 404 (also for users of any other business).
     */
    public function find(int $businessId, int $userId): User
    {
        return User::query()
            ->forBusiness($businessId)
            ->with('roles')
            ->findOrFail($userId);
    }

    /**
     * Create a user in the business, optionally with roles. Atomic: if the
     * roles are refused, the user is not created.
     *
     * @param  array{name: string, email?: ?string, phone?: ?string, password: string, is_active?: bool}  $data
     * @param  list<int>  $roleIds
     */
    public function create(int $businessId, array $data, array $roleIds, User $actor): User
    {
        return DB::transaction(function () use ($businessId, $data, $roleIds, $actor): User {
            $user = new User(Arr::only($data, ['name', 'email', 'phone', 'password']));
            $user->is_active = (bool) ($data['is_active'] ?? true);
            // Never taken from the request: always the business of the caller.
            $user->business_id = $businessId;
            $user->save();

            if ($roleIds !== []) {
                $this->roles->assign($user, $roleIds, $businessId, $actor);
            }

            return $user->load('roles');
        });
    }

    /**
     * Change name, email, phone or password. Activation is changed only
     * through disable and enable; roles only through RoleService.
     *
     * Setting a new password signs the user out everywhere, unless they are
     * changing their own.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        $user->fill(Arr::only($data, ['name', 'email', 'phone', 'password']));
        $user->save();

        if (isset($data['password']) && ! $user->is($actor)) {
            $user->tokens()->delete();
        }

        return $user->load('roles');
    }

    /**
     * Block a user: they cannot sign in and every token they hold is revoked.
     * Their data is kept.
     */
    public function disable(User $user, User $actor): User
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot disable your own account.'],
            ]);
        }

        if ($user->is_active && $this->roles->isBusinessAdmin($user) && ! $this->roles->hasOtherActiveBusinessAdmin($user)) {
            throw ValidationException::withMessages([
                'user' => ['This is the only active Business Admin. Make someone else an admin first.'],
            ]);
        }

        $user->is_active = false;
        $user->save();
        $user->tokens()->delete();

        return $user->load('roles');
    }

    public function enable(User $user): User
    {
        $user->is_active = true;
        $user->save();

        return $user->load('roles');
    }
}
