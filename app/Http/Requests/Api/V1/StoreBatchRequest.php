<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class StoreBatchRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::PRODUCTION_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', $this->existsInBusiness('products')],
            'planned_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'started_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'fabrics' => ['sometimes', 'array', 'max:50'],
            'fabrics.*.fabric_id' => ['required', 'integer', $this->existsInBusiness('fabrics')],
            'fabrics.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d+(\.\d{1,3})?$/'],
        ];
    }
}
