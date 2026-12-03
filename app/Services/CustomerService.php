<?php

namespace App\Services;

use App\Models\Customer;
use App\Services\Concerns\CrudService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Customers. When `own_representative_id` is in the filters (or passed to
 * find), only that representative's customers are visible.
 *
 * @extends CrudService<Customer>
 */
class CustomerService extends CrudService
{
    protected function model(): string
    {
        return Customer::class;
    }

    protected function searchable(): array
    {
        return ['name', 'phone'];
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        foreach (['village_id', 'representative_id'] as $column) {
            if (($filters[$column] ?? null) !== null) {
                $query->where($column, $filters[$column]);
            }
        }

        if (($filters['own_representative_id'] ?? null) !== null) {
            $query->where('representative_id', $filters['own_representative_id']);
        }
    }

    public function findFor(int $id, ?int $ownRepresentativeId): Customer
    {
        return $this->query()
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->findOrFail($id);
    }
}
