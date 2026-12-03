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
}
