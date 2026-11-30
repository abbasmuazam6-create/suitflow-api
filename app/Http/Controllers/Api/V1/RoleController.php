<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreRoleRequest;
use App\Http\Requests\Api\V1\UpdateRoleRequest;
use App\Http\Resources\Api\V1\RoleResource;
use App\Services\RoleService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly TenantContext $tenant,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Role::class);

        return RoleResource::collection($this->roles->paginate($this->businessId()));
    }

    public function show(int $role): RoleResource
    {
        $model = $this->roles->find($this->businessId(), $role);

        Gate::authorize('view', $model);

        return new RoleResource($model);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->roles->create(
            $this->businessId(),
            $request->validated('name'),
            $request->validated('permissions', []),
        );

        return (new RoleResource($role))->response()->setStatusCode(201);
    }

    public function update(UpdateRoleRequest $request, int $role): RoleResource
    {
        $model = $this->roles->find($this->businessId(), $role);

        $updated = $this->roles->update(
            $model,
            $request->validated('name'),
            $request->validated('permissions'),
        );

        return new RoleResource($updated);
    }

    public function destroy(int $role): JsonResponse
    {
        $model = $this->roles->find($this->businessId(), $role);

        Gate::authorize('delete', $model);

        $this->roles->delete($model);

        return response()->json(null, 204);
    }

    private function businessId(): int
    {
        return (int) $this->tenant->id();
    }
}
