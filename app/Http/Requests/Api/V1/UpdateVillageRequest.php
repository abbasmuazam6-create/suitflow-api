<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateVillageRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::VILLAGES_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
