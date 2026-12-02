<?php

namespace App\Http\Requests\Platform;

use App\Services\AccessProvisioner;
use App\Support\LoginIdentifiers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Access is enforced by the super_admin route middleware.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(LoginIdentifiers::normalize($this->only(['email', 'phone'])));
    }

    /**
     * The business comes from the form (the super admin chooses it), and the
     * roles must belong to that same business.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'business_id' => [
                'required',
                'integer',
                Rule::exists('businesses', 'id')->whereNull('deleted_at'),
            ],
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
            'roles' => ['sometimes', 'array'],
            'roles.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where('business_id', (int) $this->input('business_id'))
                    ->where('guard_name', AccessProvisioner::GUARD),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'business_id.required' => 'Choose the business this user belongs to.',
            'roles.*.exists' => 'That role does not belong to the chosen business.',
        ];
    }
}
