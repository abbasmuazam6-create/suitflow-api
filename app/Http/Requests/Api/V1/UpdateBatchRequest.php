<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::PRODUCTION_MANAGE);
    }

    /**
     * Fabric, work and results are changed through their own actions.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'started_on' => ['sometimes', 'required', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
