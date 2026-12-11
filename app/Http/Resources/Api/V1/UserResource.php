<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Representative;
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
                    ...$business->profile(),
                    'features' => $business->features(),
                ],
            ),
            // Sent where the business is loaded (sign-in and /auth/me, not user
            // lists): the app turns on its offline
            // queue for representatives. Looked up without the tenant scope
            // (sign-in happens before one is set) but inside the user's business.
            'representative_id' => $this->when(
                $this->business_id !== null && $this->resource->relationLoaded('business'),
                fn () => Representative::query()->withoutGlobalScopes()
                    ->where('business_id', $this->business_id)
                    ->where('user_id', $this->id)
                    ->value('id'),
            ),
            'roles' => $access['roles'],
            'permissions' => $access['permissions'],
        ];
    }
}
