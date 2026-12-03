<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Models\Purchase;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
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
        $fabric = $this->input('kind') === Purchase::FABRIC;

        return [
            'supplier_id' => ['required', 'integer', $this->existsInBusiness('suppliers')],
            'kind' => ['required', Rule::in([Purchase::FABRIC, Purchase::FINISHED])],
            'reference' => ['nullable', 'string', 'max:100'],
            'purchased_on' => ['required', 'date'],
            'paid' => ['sometimes', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.fabric_id' => [Rule::requiredIf($fabric), 'nullable', 'integer', $this->existsInBusiness('fabrics')],
            'items.*.product_id' => [Rule::requiredIf(! $fabric), 'nullable', 'integer', $this->existsInBusiness('products')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d+(\.\d{1,3})?$/'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0'],
            'items.*.selling_price' => ['nullable', 'integer', 'min:0'],
            'items.*.size' => ['nullable', 'string', 'max:30'],
            'items.*.color' => ['nullable', 'string', 'max:50'],
            'items.*.barcodes' => ['nullable', 'array', 'max:1000'],
            'items.*.barcodes.*' => ['nullable', 'string', 'max:64', $this->uniqueInBusiness('stock_items', 'barcode'), 'distinct'],
        ];
    }
}
