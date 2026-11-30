<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One module of the permission catalogue: ['group' => 'users', 'permissions' => [...]].
 */
class PermissionGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'group' => $this->resource['group'],
            'permissions' => $this->resource['permissions'],
        ];
    }
}
