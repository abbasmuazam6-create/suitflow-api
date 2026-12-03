<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::INVENTORY_MANAGE);
    }

    /**
     * Prices, size, colour and notes only. Status changes go through
     * distribution, sales and write-offs so the history stays correct.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'selling_price' => ['sometimes', 'integer', 'min:0'],
            'cost_price' => ['sometimes', 'integer', 'min:0'],
            'size' => ['sometimes', 'nullable', 'string', 'max:30'],
            'color' => ['sometimes', 'nullable', 'string', 'max:50'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
