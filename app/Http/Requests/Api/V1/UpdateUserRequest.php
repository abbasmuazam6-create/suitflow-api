<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Support\LoginIdentifiers;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    private ?User $target = null;

    public function authorize(): bool
    {
        // A user of another business is a 404 before anything else is revealed.
        return $this->user()->can('update', $this->target());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(LoginIdentifiers::normalize($this->only(['email', 'phone'])));
    }

    /**
     * Activation is not changed here (see disable and enable), and roles have
     * their own endpoint.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $id = $this->target()->getKey();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', Rule::unique('users', 'phone')->ignore($id)],
            'password' => ['sometimes', 'required', 'string', Password::min(8)],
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
                $target = $this->target();
                $email = $this->has('email') ? $this->input('email') : $target->email;
                $phone = $this->has('phone') ? $this->input('phone') : $target->phone;

                if (($email === null || $email === '') && ($phone === null || $phone === '')) {
                    $validator->errors()->add('email', 'An email address or a phone number is required.');
                }
            },
        ];
    }

    private function target(): User
    {
        return $this->target ??= User::query()
            ->forBusiness((int) app(TenantContext::class)->id())
            ->findOrFail((int) $this->route('user'));
    }
}
