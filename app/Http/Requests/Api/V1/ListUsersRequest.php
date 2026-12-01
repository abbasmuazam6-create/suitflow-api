<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Services\AccessProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', User::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $businessId = (int) app(TenantContext::class)->id();

        return [
            'q' => ['sometimes', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'role' => [
                'sometimes',
                'integer',
                Rule::exists('roles', 'id')
                    ->where('business_id', $businessId)
                    ->where('guard_name', AccessProvisioner::GUARD),
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
