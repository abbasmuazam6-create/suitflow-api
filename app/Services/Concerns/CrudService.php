<?php

namespace App\Services\Concerns;

use App\Support\LikePattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Plain create, read, update and list for a tenant model. Every query goes
 * through the model's BusinessScope, so another business's rows do not exist.
 *
 * @template TModel of Model
 */
abstract class CrudService
{
    /**
     * @return class-string<TModel>
     */
    abstract protected function model(): string;

    /**
     * Columns the `q` search looks in.
     *
     * @return list<string>
     */
    protected function searchable(): array
    {
        return ['name'];
    }

    protected function orderColumn(): string
    {
        return 'name';
    }

    protected function orderDirection(): string
    {
        return 'asc';
    }

    /**
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyFilters(Builder $query, array $filters): void {}

    /**
     * @return Builder<TModel>
     */
    protected function query(): Builder
    {
        return ($this->model())::query();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = $this->query();

        $term = $filters['q'] ?? null;
        if (is_string($term) && $term !== '') {
            $like = LikePattern::contains($term);
            $columns = $this->searchable();

            $query->where(function (Builder $inner) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $inner->orWhere($column, 'like', $like);
                }
            });
        }

        if (($filters['is_active'] ?? null) !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $this->applyFilters($query, $filters);

        return $query->orderBy($this->orderColumn(), $this->orderDirection())->orderBy('id')->paginate($perPage);
    }

    /**
     * @return TModel
     */
    public function find(int $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TModel
     */
    public function create(array $data): Model
    {
        // Reload so columns left to their database default are filled in.
        return ($this->model())::query()->create($data)->refresh();
    }

    /**
     * Other tables that point at this record, as `table => column`. A record
     * that is already used cannot be deleted (it can be disabled instead).
     *
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [];
    }

    /**
     * @param  TModel  $model
     */
    public function delete(Model $model): void
    {
        $this->guardDelete($model, $this->dependents());
        $model->delete();
    }

    /**
     * @param  array<string, string>  $dependents
     */
    protected function guardDelete(Model $model, array $dependents): void
    {
        foreach ($dependents as $table => $column) {
            if (DB::table($table)->where($column, $model->getKey())->exists()) {
                throw ValidationException::withMessages(['id' => ['This record is already used elsewhere, so it cannot be deleted. Disable it instead if you no longer need it.']]);
            }
        }
    }

    /**
     * @param  TModel  $model
     * @param  array<string, mixed>  $data
     * @return TModel
     */
    public function update(Model $model, array $data): Model
    {
        $model->fill($data)->save();

        return $model;
    }
}
