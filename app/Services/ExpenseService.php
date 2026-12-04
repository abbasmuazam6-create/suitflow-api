<?php

namespace App\Services;

use App\Models\Expense;
use App\Services\Concerns\CrudService;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends CrudService<Expense>
 */
class ExpenseService extends CrudService
{
    protected function model(): string
    {
        return Expense::class;
    }

    protected function searchable(): array
    {
        return ['category', 'description'];
    }

    protected function orderColumn(): string
    {
        return 'expense_date';
    }

    protected function orderDirection(): string
    {
        return 'desc';
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['category'] ?? null, fn (Builder $q, $v) => $q->where('category', $v))
            ->when($filters['representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('expense_date', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('expense_date', '<=', $v));
    }
}
