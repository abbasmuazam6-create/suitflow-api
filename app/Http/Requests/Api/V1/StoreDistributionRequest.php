<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\TenantRules;
use App\Models\Distribution;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDistributionRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can(Permissions::DISTRIBUTION_ISSUE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'representative_id' => ['required', 'integer', $this->existsInBusiness('representatives')],
            'type' => ['required', Rule::in([Distribution::ISSUE, Distribution::RETURN])],
            'distributed_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'stock_item_ids' => ['sometimes', 'array', 'max:500'],
            'stock_item_ids.*' => ['integer'],
            'barcodes' => ['sometimes', 'array', 'max:500'],
            'barcodes.*' => ['string', 'max:64'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (empty($this->input('stock_item_ids')) && empty($this->input('barcodes'))) {
                    $validator->errors()->add('items', 'Choose at least one suit.');
                }
            },
        ];
    }
}
