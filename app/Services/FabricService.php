<?php

namespace App\Services;

use App\Models\Fabric;
use App\Services\Concerns\CrudService;

/**
 * @extends CrudService<Fabric>
 */
class FabricService extends CrudService
{
    protected function model(): string
    {
        return Fabric::class;
    }

    protected function searchable(): array
    {
        return ['name'];
    }
}
