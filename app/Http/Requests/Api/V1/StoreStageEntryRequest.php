<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class StoreStageEntryRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::PRODUCTION_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'production_stage_id' => ['required', 'integer', $this->existsInBusiness('production_stages')],
            'quantity_in' => ['required', 'integer', 'min:1'],
            'quantity_out' => ['required', 'integer', 'min:0'],
            'rejected' => ['sometimes', 'integer', 'min:0'],
            'worker_name' => ['nullable', 'string', 'max:255'],
            'cost' => ['sometimes', 'integer', 'min:0'],
            'done_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
