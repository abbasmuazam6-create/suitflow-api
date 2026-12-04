<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCommissionRuleRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::COMMISSION_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', 'in:percent,fixed_per_suit'],
            'value' => ['sometimes', 'required', 'integer', 'min:0', 'max:9000000000000'],
            'basis' => ['sometimes', 'required', 'in:on_sale,on_collection'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
