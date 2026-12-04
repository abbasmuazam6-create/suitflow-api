<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExpenseRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::EXPENSES_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'expense_date' => ['sometimes', 'required', 'date'],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'amount' => ['sometimes', 'required', 'integer', 'min:1', 'max:9000000000000'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'representative_id' => ['sometimes', 'nullable', 'integer', $this->existsInBusiness('representatives')],
        ];
    }
}
