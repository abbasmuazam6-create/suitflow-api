<?php

namespace App\Http\Requests\Platform;

use App\Models\User;
use App\Services\AccessProvisioner;
use App\Support\LoginIdentifiers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    private ?User $target = null;

    public function authorize(): bool
    {
        // Access is enforced by the super_admin route middleware; an unknown
        // user (or a super admin) is a 404 before anything else happens.
        $this->target();

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(LoginIdentifiers::normalize($this->only(['email', 'phone'])));
    }

    /**
     * A blank password keeps the current one. Roles must belong to the user's
     * own business (moving between businesses has its own form).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $target = $this->target();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->getKey())],
            'phone' => ['nullable', 'string', 'max:32', Rule::unique('users', 'phone')->ignore($target->getKey())],
            'password' => ['nullable', 'string', Password::min(8)],
            'roles' => ['sometimes', 'array'],
            'roles.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where('business_id', (int) $target->business_id)
                    ->where('guard_name', AccessProvisioner::GUARD),
            ],
        ];
    }

    /**
     * A user must always keep a way to sign in: an email or a phone number.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $email = $this->input('email');
                $phone = $this->input('phone');

                if (($email === null || $email === '') && ($phone === null || $phone === '')) {
                    $validator->errors()->add('email', 'Enter an email address or a phone number.');
                }
            },
        ];
    }

    private function target(): User
    {
        return $this->target ??= User::query()
            ->where('is_super_admin', false)
            ->whereNotNull('business_id')
            ->findOrFail((int) $this->route('user'));
    }
}
