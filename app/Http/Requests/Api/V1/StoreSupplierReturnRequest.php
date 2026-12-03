<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierReturnRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::PURCHASES_CREATE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', $this->existsInBusiness('suppliers')],
            'returned_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'amount' => ['sometimes', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.stock_item_id' => ['nullable', 'integer', 'required_without:items.*.fabric_id', $this->existsInBusiness('stock_items')],
            'items.*.fabric_id' => ['nullable', 'integer', 'required_without:items.*.stock_item_id', $this->existsInBusiness('fabrics')],
            'items.*.quantity' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,3})?$/'],
        ];
    }
}
