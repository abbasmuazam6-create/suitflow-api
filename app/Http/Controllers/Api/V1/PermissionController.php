<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PermissionGroupResource;
use App\Support\Access\Permissions;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class PermissionController extends Controller
{
    /**
     * The permission catalogue grouped by module, for the role editor screen.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Role::class);

        $groups = collect(Permissions::groups())
            ->map(fn (array $permissions, string $group) => [
                'group' => $group,
                'permissions' => $permissions,
            ])
            ->values();

        return PermissionGroupResource::collection($groups);
    }
}
