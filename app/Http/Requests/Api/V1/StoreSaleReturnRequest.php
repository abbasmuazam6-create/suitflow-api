<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class StoreSaleReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::SALES_RETURN);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'string', 'max:64'],
            'returned_on' => ['required', 'date'],
            'sale_item_ids' => ['required', 'array', 'min:1', 'max:200'],
            'sale_item_ids.*' => ['integer', 'distinct'],
            'refund_amount' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
