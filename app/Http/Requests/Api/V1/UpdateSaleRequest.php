<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSaleRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::SALES_RETURN);
    }

    /**
     * Only details that do not move stock can change.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'sold_on' => ['sometimes', 'required', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'paid' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'customer_id' => ['sometimes', 'nullable', 'integer', $this->existsInBusiness('customers')],
        ];
    }
}
