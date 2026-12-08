<?php

namespace App\Services;

use App\Models\Village;
use App\Services\Concerns\CrudService;

/**
 * @extends CrudService<Village>
 */
class VillageService extends CrudService
{
    protected function model(): string
    {
        return Village::class;
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    /**
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [
            'customers' => 'village_id',
        ];
    }
}
