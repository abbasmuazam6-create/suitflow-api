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

    /**
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [
            'purchase_items' => 'fabric_id',
            'batch_fabric_issues' => 'fabric_id',
            'stock_movements' => 'fabric_id',
            'supplier_return_items' => 'fabric_id',
        ];
    }
}
