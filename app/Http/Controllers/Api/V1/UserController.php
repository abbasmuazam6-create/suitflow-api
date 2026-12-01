<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListUsersRequest;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\Api\V1\BusinessUserResource;
use App\Services\UserService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * User management for the business admin. Routes are behind
 * ['auth:sanctum', 'tenant'], so everything happens inside the caller's business.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly UserService $users,
        private readonly TenantContext $tenant,
    ) {}

    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        return BusinessUserResource::collection($this->users->paginate(
            $this->businessId(),
            $request->validated('q'),
            $request->has('is_active') ? $request->boolean('is_active') : null,
            $request->has('role') ? (int) $request->validated('role') : null,
            (int) $request->validated('per_page', 25),
        ));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->users->create(
            $this->businessId(),
            $request->safe()->only(['name', 'email', 'phone', 'password', 'is_active']),
            array_map('intval', $request->validated('roles', [])),
            $request->user(),
        );

        return (new BusinessUserResource($user))->response()->setStatusCode(201);
    }

    public function show(int $user): BusinessUserResource
    {
        $model = $this->users->find($this->businessId(), $user);

        Gate::authorize('view', $model);

        return new BusinessUserResource($model);
    }

    public function update(UpdateUserRequest $request, int $user): BusinessUserResource
    {
        $model = $this->users->find($this->businessId(), $user);

        return new BusinessUserResource(
            $this->users->update($model, $request->validated(), $request->user()),
        );
    }

    public function disable(Request $request, int $user): BusinessUserResource
    {
        $model = $this->users->find($this->businessId(), $user);

        Gate::authorize('disable', $model);

        return new BusinessUserResource($this->users->disable($model, $request->user()));
    }

    public function enable(int $user): BusinessUserResource
    {
        $model = $this->users->find($this->businessId(), $user);

        Gate::authorize('enable', $model);

        return new BusinessUserResource($this->users->enable($model));
    }

    private function businessId(): int
    {
        return (int) $this->tenant->id();
    }
}
