<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StoreRepresentativeRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::REPRESENTATIVES_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone')) && $this->input('phone') !== '') {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->baseRules(null);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function baseRules(?int $ignoreId): array
    {
        $required = $ignoreId === null ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'opening_balance' => ['sometimes', 'integer', 'between:-9000000000000,9000000000000'],
            'user_id' => ['nullable', 'integer', $this->existsInBusinessUsers(), $this->uniqueInBusiness('representatives', 'user_id', $ignoreId)],
            'commission_rule_id' => ['nullable', 'integer', $this->existsInBusiness('commission_rules')],
            'village_ids' => ['sometimes', 'array'],
            'village_ids.*' => ['integer', 'distinct', $this->existsInBusiness('villages')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function existsInBusinessUsers(): Exists
    {
        return Rule::exists('users', 'id')->where('business_id', $this->businessId());
    }
}
