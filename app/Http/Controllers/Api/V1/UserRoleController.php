<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AssignUserRolesRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\RoleService;
use App\Support\Tenancy\TenantContext;

class UserRoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Replace the roles of a user of the current business.
     */
    public function update(AssignUserRolesRequest $request, int $user): UserResource
    {
        $businessId = (int) $this->tenant->id();

        $target = User::query()->forBusiness($businessId)->findOrFail($user);

        $this->roles->assign($target, $request->validated('roles'), $businessId, $request->user());

        return new UserResource($target->load('business'));
    }
}
