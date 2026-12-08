<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class ListSettlementsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::ACCOUNTS_VIEW) || $this->user()->can(Permissions::ACCOUNTS_VIEW_OWN);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'representative_id' => ['sometimes', 'nullable', 'integer'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
