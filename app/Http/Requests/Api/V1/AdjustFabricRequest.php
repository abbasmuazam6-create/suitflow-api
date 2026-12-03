<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class AdjustFabricRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::INVENTORY_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // Positive adds, negative removes, up to three decimals.
            'quantity' => ['required', 'numeric', 'regex:/^-?\d+(\.\d{1,3})?$/'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
