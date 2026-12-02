<?php

namespace App\Http\Requests\Api\V1;

use App\Support\LoginIdentifiers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreBusinessRequest extends FormRequest
{
    /**
     * Never send the first admin's password back into the session when a web
     * form fails validation (the nested key is not covered by the defaults).
     *
     * @var list<string>
     */
    protected $dontFlash = ['password', 'password_confirmation', 'admin.password'];

    public function authorize(): bool
    {
        // Access is enforced by the super_admin route middleware.
        return true;
    }

    /**
     * Emails and phone numbers are stored in one normal form (see User), so
     * uniqueness has to be checked on that same form.
     */
    protected function prepareForValidation(): void
    {
        $admin = $this->input('admin');

        if (! is_array($admin)) {
            return;
        }

        $this->merge(['admin' => LoginIdentifiers::normalize($admin)]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:1000'],
            'manufacturing_enabled' => ['sometimes', 'boolean'],

            'admin' => ['required', 'array'],
            'admin.name' => ['required', 'string', 'max:255'],
            'admin.email' => [
                'nullable',
                'email',
                'max:255',
                'required_without:admin.phone',
                Rule::unique('users', 'email'),
            ],
            'admin.phone' => [
                'nullable',
                'string',
                'max:32',
                'required_without:admin.email',
                Rule::unique('users', 'phone'),
            ],
            'admin.password' => ['required', 'string', Password::min(8)],
        ];
    }
}
