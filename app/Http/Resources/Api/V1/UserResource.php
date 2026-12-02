<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Role and permission names inside the user's own business. The app
        // builds its screens from these, so they are data, not hard-coded roles.
        $access = $this->accessInBusiness();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_super_admin' => $this->is_super_admin,
            'business' => $this->whenLoaded(
                'business',
                fn ($business) => [
                    'id' => $business->id,
                    'name' => $business->name,
                    'features' => $business->features(),
                ],
            ),
            'roles' => $access['roles'],
            'permissions' => $access['permissions'],
        ];
    }
}
