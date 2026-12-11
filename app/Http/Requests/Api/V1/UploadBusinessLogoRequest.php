<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Access\Permissions;
use Illuminate\Foundation\Http\FormRequest;

class UploadBusinessLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permissions::SETTINGS_MANAGE);
    }

    /**
     * A PNG or JPEG up to 1 MB (SVG is refused: it can carry scripts and the
     * PDF library cannot draw it).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
        ];
    }
}
