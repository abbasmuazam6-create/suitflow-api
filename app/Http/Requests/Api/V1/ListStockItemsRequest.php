<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Models\StockItem;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListStockItemsRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::INVENTORY_VIEW);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:64'],
            'status' => ['sometimes', 'nullable', Rule::in([
                StockItem::IN_WAREHOUSE,
                StockItem::WITH_REPRESENTATIVE,
                StockItem::SOLD,
                StockItem::WRITTEN_OFF,
                StockItem::RETURNED_TO_SUPPLIER,
            ])],
            'product_id' => ['sometimes', 'nullable', 'integer', $this->existsInBusiness('products')],
            'representative_id' => ['sometimes', 'nullable', 'integer'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
