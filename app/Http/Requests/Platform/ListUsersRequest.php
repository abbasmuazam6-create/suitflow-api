<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Access is enforced by the super_admin route middleware.
        return true;
    }

    /**
     * Every filter is nullable: the filter form submits empty fields, which
     * mean "no filter".
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'business' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('businesses', 'id')->whereNull('deleted_at'),
            ],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'disabled'])],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
