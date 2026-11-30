<?php

namespace App\Http\Requests\Api\V1;

use App\Services\AccessProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Role::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $businessId = (int) app(TenantContext::class)->id();

        return [
            'name' => [
                'required',
                'string',
                'max:64',
                Rule::unique('roles', 'name')
                    ->where('business_id', $businessId)
                    ->where('guard_name', AccessProvisioner::GUARD),
            ],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => [
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', AccessProvisioner::GUARD),
            ],
        ];
    }
}
