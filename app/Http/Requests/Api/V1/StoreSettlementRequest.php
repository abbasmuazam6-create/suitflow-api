<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSettlementRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::ACCOUNTS_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'representative_id' => ['required', 'integer', $this->existsInBusiness('representatives')],
            'settled_on' => ['required', 'date'],
            'cash_received' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'commission_paid' => ['sometimes', 'integer', 'min:0', 'max:9000000000000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ((int) $this->input('cash_received', 0) + (int) $this->input('commission_paid', 0) <= 0) {
                    $validator->errors()->add('cash_received', 'Enter the cash received or the commission paid.');
                }
            },
        ];
    }
}
