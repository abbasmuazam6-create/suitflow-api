<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Models\Sale;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::SALES_CREATE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'string', 'max:64'],
            // Left out for a walk-in sale (cash only).
            'customer_id' => ['nullable', 'integer', $this->existsInBusiness('customers')],
            'representative_id' => ['nullable', 'integer', $this->existsInBusiness('representatives')],
            'sold_on' => ['required', 'date'],
            'payment_type' => ['required', Rule::in([Sale::CASH, Sale::CREDIT])],
            'discount' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'paid' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'note' => ['nullable', 'string', 'max:1000'],
            'stock_item_ids' => ['sometimes', 'array', 'max:200'],
            'stock_item_ids.*' => ['integer'],
            'barcodes' => ['sometimes', 'array', 'max:200'],
            'barcodes.*' => ['string', 'max:64'],
            'lines' => ['sometimes', 'array', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', $this->existsInBusiness('products')],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (empty($this->input('stock_item_ids')) && empty($this->input('barcodes')) && empty($this->input('lines'))) {
                    $validator->errors()->add('items', 'Choose at least one suit.');
                }
            },
        ];
    }
}
