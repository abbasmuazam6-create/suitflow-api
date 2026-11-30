<?php

namespace App\Http\Requests\Api\V1;

use App\Services\AccessProvisioner;
use App\Services\RoleService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Resolving the role first gives a 404 for a role of another business
        // before anything about it (such as validation errors) is revealed.
        $role = app(RoleService::class)->find(
            (int) app(TenantContext::class)->id(),
            (int) $this->route('role'),
        );

        return $this->user()->can('update', $role);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $businessId = (int) app(TenantContext::class)->id();

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:64',
                Rule::unique('roles', 'name')
                    ->where('business_id', $businessId)
                    ->where('guard_name', AccessProvisioner::GUARD)
                    ->ignore((int) $this->route('role')),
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
