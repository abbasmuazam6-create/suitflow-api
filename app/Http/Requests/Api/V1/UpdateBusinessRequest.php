<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Features;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Access is enforced by the super_admin route middleware.
        return true;
    }

    /**
     * The status is changed only through the suspend and activate endpoints,
     * and the slug never changes, so neither is accepted here.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'manufacturing_enabled' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array:'.implode(',', Features::keys())],
            'features.*' => ['boolean'],
        ];
    }
}
