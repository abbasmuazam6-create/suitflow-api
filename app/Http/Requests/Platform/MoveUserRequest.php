<?php

namespace App\Http\Requests\Platform;

use App\Services\AccessProvisioner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveUserRequest extends FormRequest
{
    /**
     * Errors of this form are kept apart from the edit form on the same page.
     */
    protected $errorBag = 'move';

    public function authorize(): bool
    {
        // Access is enforced by the super_admin route middleware.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'target_business_id' => [
                'required',
                'integer',
                Rule::exists('businesses', 'id')->whereNull('deleted_at'),
            ],
            'target_roles' => ['sometimes', 'array'],
            'target_roles.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where('business_id', (int) $this->input('target_business_id'))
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
            'target_business_id.required' => 'Choose the business to move this user to.',
            'target_roles.*.exists' => 'That role does not belong to the business you are moving the user to.',
        ];
    }
}
