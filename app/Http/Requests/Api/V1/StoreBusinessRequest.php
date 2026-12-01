<?php

namespace App\Http\Requests\Api\V1;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreBusinessRequest extends FormRequest
{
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

        if (isset($admin['email']) && is_string($admin['email'])) {
            $email = Str::lower(trim($admin['email']));
            $admin['email'] = $email === '' ? null : $email;
        }

        if (isset($admin['phone']) && is_string($admin['phone'])) {
            $phone = PhoneNumber::normalize($admin['phone']);
            $admin['phone'] = in_array($phone, ['', '+'], true) ? null : $phone;
        }

        $this->merge(['admin' => $admin]);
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
