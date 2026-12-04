<?php

namespace App\Http\Requests\Api\V1;

use App\Services\SyncService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'operations' => ['required', 'array', 'min:1', 'max:200'],
            'operations.*.type' => ['required', Rule::in(SyncService::TYPES)],
            'operations.*.client_uuid' => ['required', 'string', 'max:64'],
            'operations.*.data' => ['required', 'array'],
        ];
    }
}
