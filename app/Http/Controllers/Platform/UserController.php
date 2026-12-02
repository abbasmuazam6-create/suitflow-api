<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\ListUsersRequest;
use App\Http\Requests\Platform\MoveUserRequest;
use App\Http\Requests\Platform\StoreUserRequest;
use App\Http\Requests\Platform\UpdateUserRequest;
use App\Models\Business;
use App\Services\PlatformUserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Users of every business, managed by the platform super admin: add, edit,
 * disable, enable and assign to another business.
 */
class UserController extends Controller
{
    public function __construct(private readonly PlatformUserService $users) {}

    public function index(ListUsersRequest $request): View
    {
        $business = $request->validated('business');

        $users = $this->users
            ->paginate(
                $business !== null ? (int) $business : null,
                $request->validated('q'),
                match ($request->validated('status')) {
                    'active' => true,
                    'disabled' => false,
                    default => null,
                },
                (int) ($request->validated('per_page') ?: 25),
            )
            ->withQueryString();

        return view('platform.users.index', [
            'users' => $users,
            'roleNames' => $this->users->roleNames($users->items()),
            'businesses' => Business::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('platform.users.create', [
            'businesses' => Business::query()->orderBy('name')->get(['id', 'name']),
            'rolesByBusiness' => $this->users->rolesByBusiness(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $business = Business::query()->findOrFail((int) $request->validated('business_id'));

        $this->users->create(
            $business,
            $request->safe()->only(['name', 'email', 'phone', 'password']),
            array_map('intval', $request->validated('roles', [])),
            $request->user(),
        );

        return redirect()
            ->route('platform.users.index', ['business' => $business->getKey()])
            ->with('status', 'User added.');
    }

    public function edit(int $user): View
    {
        $model = $this->users->find($user);
        $rolesByBusiness = $this->users->rolesByBusiness();

        return view('platform.users.edit', [
            'user' => $model,
            'roleIds' => $this->users->roleIds($model),
            'rolesByBusiness' => $rolesByBusiness,
            'ownRoles' => $rolesByBusiness[(int) $model->business_id] ?? [],
            'otherBusinesses' => Business::query()
                ->whereKeyNot($model->business_id)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function update(UpdateUserRequest $request, int $user): RedirectResponse
    {
        $this->users->update(
            $this->users->find($user),
            $request->safe()->only(['name', 'email', 'phone', 'password']),
            array_map('intval', $request->validated('roles', [])),
            $request->user(),
        );

        return redirect()
            ->route('platform.users.edit', $user)
            ->with('status', 'Changes saved.');
    }

    public function disable(Request $request, int $user): RedirectResponse
    {
        $this->users->disable($this->users->find($user), $request->user());

        return redirect()
            ->route('platform.users.edit', $user)
            ->with('status', 'User disabled. They are signed out and cannot sign in.');
    }

    public function enable(int $user): RedirectResponse
    {
        $this->users->enable($this->users->find($user));

        return redirect()
            ->route('platform.users.edit', $user)
            ->with('status', 'User enabled.');
    }

    public function move(MoveUserRequest $request, int $user): RedirectResponse
    {
        $target = Business::query()->findOrFail((int) $request->validated('target_business_id'));

        try {
            $this->users->move(
                $this->users->find($user),
                $target,
                array_map('intval', $request->validated('target_roles', [])),
                $request->user(),
            );
        } catch (ValidationException $exception) {
            // Show these next to the move form, not the edit form.
            throw $exception->errorBag('move');
        }

        return redirect()
            ->route('platform.users.edit', $user)
            ->with('status', "User moved to {$target->name}. Their roles there are listed below.");
    }
}
