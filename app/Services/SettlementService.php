<?php

namespace App\Services;

use App\Models\Representative;
use App\Models\Settlement;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Settling up with a representative: the cash they hand over and the
 * commission paid to them.
 */
class SettlementService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Settlement>
     */
    public function paginate(array $filters, ?int $ownRepresentativeId, int $perPage = 25): LengthAwarePaginator
    {
        return Settlement::query()
            ->with('representative')
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->when($filters['representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('settled_on', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('settled_on', '<=', $v))
            ->orderByDesc('settled_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id, ?int $ownRepresentativeId): Settlement
    {
        return Settlement::query()->with('representative')
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): Settlement
    {
        $rep = Representative::query()->findOrFail((int) $data['representative_id']);

        $settlement = Settlement::query()->create([
            'representative_id' => $rep->getKey(),
            'settled_on' => $data['settled_on'],
            'cash_received' => (int) ($data['cash_received'] ?? 0),
            'commission_paid' => (int) ($data['commission_paid'] ?? 0),
            'note' => $data['note'] ?? null,
            'created_by' => $user->getKey(),
        ]);

        return $this->find($settlement->getKey(), null);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data): Settlement
    {
        $settlement = $this->find($id, null);
        $settlement->fill($data);

        if ($settlement->cash_received + $settlement->commission_paid <= 0) {
            throw ValidationException::withMessages(['cash_received' => ['Enter the cash received or the commission paid.']]);
        }

        $settlement->save();

        return $this->find($id, null);
    }

    public function delete(int $id): void
    {
        $this->find($id, null)->delete();
    }
}
