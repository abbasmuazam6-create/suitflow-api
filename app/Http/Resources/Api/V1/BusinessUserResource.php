<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as the business admin sees them in user management. Lighter than
 * UserResource: roles come from the eager-loaded relation, with no permission
 * lookups per user, so lists stay fast.
 *
 * @mixin User
 */
class BusinessUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'roles' => $this->whenLoaded(
                'roles',
                fn () => $this->roles
                    ->map(fn ($role) => ['id' => $role->id, 'name' => $role->name, 'key' => $role->key])
                    ->sortBy('name')
                    ->values(),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
