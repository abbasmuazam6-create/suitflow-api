<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Recovery;
use App\Models\User;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Money collected from customers against what they owe.
 */
class RecoveryService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CustomerAccountService $accounts,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Recovery>
     */
    public function paginate(array $filters, ?int $ownRepresentativeId, int $perPage = 25): LengthAwarePaginator
    {
        return Recovery::query()
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->when($filters['customer_id'] ?? null, fn (Builder $q, $v) => $q->where('customer_id', $v))
            ->when($filters['representative_id'] ?? null, fn (Builder $q, $v) => $q->where('representative_id', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('received_on', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('received_on', '<=', $v))
            ->orderByDesc('received_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id, ?int $ownRepresentativeId): Recovery
    {
        return Recovery::query()
            ->when($ownRepresentativeId !== null, fn (Builder $q) => $q->where('representative_id', $ownRepresentativeId))
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Recovery, 1: bool}
     */
    public function create(array $data, User $user, ?int $own): array
    {
        $this->tenant->requireFeature(Features::CREDIT_SALES);

        if (($uuid = $data['client_uuid'] ?? null) !== null && ($existing = Recovery::query()->where('client_uuid', $uuid)->first())) {
            return [$existing, false];
        }

        $customer = Customer::query()->findOrFail((int) $data['customer_id']);

        if ($own !== null && (int) $customer->representative_id !== $own) {
            throw ValidationException::withMessages(['customer_id' => ['This customer is not yours.']]);
        }

        $due = $this->accounts->balance($customer->getKey());

        if ($due <= 0) {
            throw ValidationException::withMessages(['customer_id' => ['This customer owes nothing, so there is nothing to recover.']]);
        }

        if ((int) $data['amount'] > $due) {
            throw ValidationException::withMessages(['amount' => ["The amount is more than the customer owes ({$due})."]]);
        }

        try {
            $recovery = Recovery::query()->create([
                'client_uuid' => $uuid,
                'customer_id' => $customer->getKey(),
                'representative_id' => $own ?? ($data['representative_id'] ?? $customer->representative_id),
                'amount' => (int) $data['amount'],
                'received_on' => $data['received_on'],
                'note' => $data['note'] ?? null,
                'created_by' => $user->getKey(),
            ]);
        } catch (QueryException $e) {
            $existing = $uuid === null ? null : Recovery::query()->where('client_uuid', $uuid)->first();

            if ($existing === null) {
                throw $e;
            }

            return [$existing, false];
        }

        return [$recovery, true];
    }

    /**
     * Change the amount, date or note of a recovery. The new amount cannot be
     * more than the customer owed before this recovery was taken.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data, ?int $own): Recovery
    {
        $recovery = $this->find($id, $own);

        if (isset($data['amount'])) {
            $owedBefore = $this->accounts->balance((int) $recovery->customer_id) + $recovery->amount;

            if ((int) $data['amount'] > $owedBefore) {
                throw ValidationException::withMessages(['amount' => ["The amount is more than the customer owed ({$owedBefore})."]]);
            }
        }

        $recovery->fill($data)->save();

        return $recovery;
    }

    public function delete(int $id, ?int $own): void
    {
        $this->find($id, $own)->delete();
    }
}
