<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Services\AccessProvisioner;
use App\Support\LoginIdentifiers;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(LoginIdentifiers::normalize($this->only(['email', 'phone'])));
    }

    /**
     * business_id and is_super_admin are not accepted: a user is always created
     * in the business of the person creating them.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $businessId = (int) app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                'required_without:phone',
                Rule::unique('users', 'email'),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:32',
                'required_without:email',
                Rule::unique('users', 'phone'),
            ],
            'password' => ['required', 'string', Password::min(8)],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['sometimes', 'array'],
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
