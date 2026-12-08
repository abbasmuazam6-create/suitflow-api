<?php

namespace App\Services;

use App\Models\Customer;
use App\Services\Concerns\CrudService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Customers. When `own_representative_id` is in the filters (or passed to
 * find), only that representative's customers are visible.
 *
 * @extends CrudService<Customer>
 */
class CustomerService extends CrudService
{
    public function __construct(private readonly CustomerAccountService $accounts) {}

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

        // Only customers who owe money (used when picking whom to collect from).
        if (! empty($filters['owing'])) {
            $balances = $this->accounts->balances(Customer::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
            $query->whereIn('id', array_keys(array_filter($balances, fn (int $b) => $b > 0)));
        }

        if (($filters['own_representative_id'] ?? null) !== null) {
            $query->where('representative_id', $filters['own_representative_id']);
        }
    }

    public function findFor(int $id, ?int $ownRepresentativeId): Customer
    {
        $customer = $this->query()
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->findOrFail($id);

        return $this->withBalance($customer);
    }

    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $page = parent::paginate($filters, $perPage);
        $balances = $this->accounts->balances($page->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $page->getCollection()->each(fn (Customer $c) => $c->setAttribute('balance', $balances[$c->getKey()] ?? 0));

        return $page;
    }

    public function update(Model $model, array $data): Customer
    {
        $balance = $model->getAttribute('balance');
        $model->offsetUnset('balance');
        $model->fill($data)->save();
        $model->setAttribute('balance', $balance);

        return $model;
    }

    private function withBalance(Customer $customer): Customer
    {
        $customer->setAttribute('balance', $this->accounts->balance($customer->getKey()));

        return $customer;
    }

    /**
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [
            'sales' => 'customer_id',
            'recoveries' => 'customer_id',
            'sale_returns' => 'customer_id',
        ];
    }
}
