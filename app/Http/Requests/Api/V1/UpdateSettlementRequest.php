<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::ACCOUNTS_MANAGE);
    }

    /**
     * The representative cannot be changed: delete the settlement and record a new one.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'settled_on' => ['sometimes', 'required', 'date'],
            'cash_received' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'commission_paid' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
