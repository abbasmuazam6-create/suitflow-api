<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDistributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::DISTRIBUTION_ISSUE);
    }

    /**
     * The suits and the representative cannot change: delete and record again.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'distributed_on' => ['sometimes', 'required', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
