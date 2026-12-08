<?php

namespace App\Services;

use App\Models\Representative;
use App\Models\RepresentativeVillage;
use App\Support\LikePattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RepresentativeService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Representative>
     */
    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return Representative::query()
            ->with(['villageLinks.village'])
            ->when($filters['q'] ?? null, function (Builder $query, $term) {
                $like = LikePattern::contains((string) $term);
                $query->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->when(($filters['is_active'] ?? null) !== null, fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->when($filters['village_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('villageLinks', fn (Builder $l) => $l->where('village_id', $v)))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function find(int $id): Representative
    {
        return Representative::query()->with(['villageLinks.village'])->findOrFail($id);
    }

    /**
     * The representative record of a signed-in user, if they have one.
     */
    public function forUser(int $userId): ?Representative
    {
        return Representative::query()->with(['villageLinks.village'])->where('user_id', $userId)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Representative
    {
        return DB::transaction(function () use ($data): Representative {
            $rep = Representative::query()->create($this->fields($data));
            $this->syncVillages($rep, $data['village_ids'] ?? []);

            return $this->find($rep->getKey());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Representative $rep, array $data): Representative
    {
        return DB::transaction(function () use ($rep, $data): Representative {
            $rep->fill($this->fields($data))->save();

            if (array_key_exists('village_ids', $data)) {
                $this->syncVillages($rep, $data['village_ids'] ?? []);
            }

            return $this->find($rep->getKey());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip([
            'user_id', 'name', 'phone', 'address', 'notes', 'opening_balance', 'commission_rule_id', 'is_active',
        ]));
    }

    /**
     * @param  list<int|string>  $villageIds
     */
    private function syncVillages(Representative $rep, array $villageIds): void
    {
        $wanted = array_map('intval', $villageIds);

        RepresentativeVillage::query()
            ->where('representative_id', $rep->getKey())
            ->whereNotIn('village_id', $wanted)
            ->delete();

        $existing = RepresentativeVillage::query()->where('representative_id', $rep->getKey())->pluck('village_id')->all();

        foreach (array_diff($wanted, $existing) as $villageId) {
            RepresentativeVillage::query()->create(['representative_id' => $rep->getKey(), 'village_id' => $villageId]);
        }
    }

    public function delete(Representative $rep): void
    {
        $uses = [
            'customers' => 'representative_id',
            'sales' => 'representative_id',
            'sale_returns' => 'representative_id',
            'recoveries' => 'representative_id',
            'distributions' => 'representative_id',
            'settlements' => 'representative_id',
            'expenses' => 'representative_id',
            'stock_items' => 'representative_id',
        ];

        foreach ($uses as $table => $column) {
            if (DB::table($table)->where($column, $rep->getKey())->exists()) {
                throw ValidationException::withMessages(['id' => ['This representative already has customers, stock or accounts, so they cannot be deleted. Disable them instead.']]);
            }
        }

        DB::transaction(function () use ($rep): void {
            RepresentativeVillage::query()->where('representative_id', $rep->getKey())->delete();
            $rep->delete();
        });
    }
}
