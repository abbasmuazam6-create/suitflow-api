<?php

namespace App\Http\Requests\Api\V1;

class UpdateRepresentativeRequest extends StoreRepresentativeRequest
{
    public function rules(): array
    {
        return $this->baseRules((int) $this->route('representative'));
    }
}
