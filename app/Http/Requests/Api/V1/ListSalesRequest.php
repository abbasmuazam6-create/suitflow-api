<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Sale;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListSalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::SALES_VIEW_ALL) || $this->user()->can(Permissions::SALES_VIEW_OWN);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'nullable', 'integer'],
            'representative_id' => ['sometimes', 'nullable', 'integer'],
            'payment_type' => ['sometimes', 'nullable', Rule::in([Sale::CASH, Sale::CREDIT])],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
