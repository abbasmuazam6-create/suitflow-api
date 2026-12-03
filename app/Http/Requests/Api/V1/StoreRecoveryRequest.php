<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class StoreRecoveryRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::RECOVERIES_CREATE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'string', 'max:64'],
            'customer_id' => ['required', 'integer', $this->existsInBusiness('customers')],
            'representative_id' => ['nullable', 'integer', $this->existsInBusiness('representatives')],
            'amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
            'received_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
