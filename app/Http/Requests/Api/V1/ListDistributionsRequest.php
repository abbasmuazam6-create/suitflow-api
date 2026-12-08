<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Distribution;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListDistributionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::DISTRIBUTION_VIEW);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'representative_id' => ['sometimes', 'nullable', 'integer'],
            'type' => ['sometimes', 'nullable', Rule::in([Distribution::ISSUE, Distribution::RETURN])],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
