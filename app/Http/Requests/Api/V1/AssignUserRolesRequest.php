<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Services\AccessProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A user of another business is a 404, same as a role of another business.
        $target = User::query()
            ->forBusiness((int) app(TenantContext::class)->id())
            ->findOrFail((int) $this->route('user'));

        return $this->user()->can('assignRoles', $target);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $businessId = (int) app(TenantContext::class)->id();

        return [
            'roles' => ['present', 'array'],
            'roles.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where('business_id', $businessId)
                    ->where('guard_name', AccessProvisioner::GUARD),
            ],
        ];
    }
}
