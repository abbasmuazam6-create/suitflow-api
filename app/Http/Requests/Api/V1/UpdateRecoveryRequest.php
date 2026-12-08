<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::ACCOUNTS_MANAGE);
    }

    /**
     * The customer cannot be changed: delete the recovery and record a new one.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['sometimes', 'required', 'integer', 'min:1', 'max:9000000000000'],
            'received_on' => ['sometimes', 'required', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
