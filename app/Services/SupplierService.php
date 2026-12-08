<?php

namespace App\Services;

use App\Models\Supplier;
use App\Services\Concerns\CrudService;

/**
 * @extends CrudService<Supplier>
 */
class SupplierService extends CrudService
{
    protected function model(): string
    {
        return Supplier::class;
    }

    protected function searchable(): array
    {
        return ['name', 'phone'];
    }

    /**
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [
            'purchases' => 'supplier_id',
            'supplier_payments' => 'supplier_id',
            'supplier_returns' => 'supplier_id',
        ];
    }
}
