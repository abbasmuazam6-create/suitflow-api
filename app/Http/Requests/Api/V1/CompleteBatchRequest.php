<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class CompleteBatchRequest extends FormRequest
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
            'good_quantity' => ['sometimes', 'integer', 'min:1'],
            'selling_price' => ['sometimes', 'integer', 'min:0'],
            'size' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'string', 'max:50'],
            'completed_on' => ['sometimes', 'date'],
            'barcodes' => ['nullable', 'array', 'max:1000'],
            'barcodes.*' => ['nullable', 'string', 'max:64', $this->uniqueInBusiness('stock_items', 'barcode'), 'distinct'],
        ];
    }
}
