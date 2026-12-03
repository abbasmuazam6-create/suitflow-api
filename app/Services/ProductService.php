<?php

namespace App\Services;

use App\Models\Product;
use App\Services\Concerns\CrudService;

/**
 * @extends CrudService<Product>
 */
class ProductService extends CrudService
{
    protected function model(): string
    {
        return Product::class;
    }

    protected function searchable(): array
    {
        return ['name', 'code', 'category'];
    }
}
