<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Access\RoleTemplates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'key' => $this->key,
            // The business admin role cannot be deleted or have permissions removed.
            'is_protected' => $this->key === RoleTemplates::BUSINESS_ADMIN,
            'permissions' => $this->whenLoaded(
                'permissions',
                fn () => $this->permissions->pluck('name')->sort()->values(),
            ),
        ];
    }
}
