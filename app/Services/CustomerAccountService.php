<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Recovery;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Support\Collection;

/**
 * What customers owe. Balance = opening balance + unpaid part of every sale
 * - recoveries - returned goods (less any cash refunded). Positive means the
 * customer owes the business.
 */
class CustomerAccountService
{
    /**
     * @param  list<int>  $customerIds
     * @return array<int, int>
     */
    public function balances(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $opening = Customer::query()->whereIn('id', $customerIds)->pluck('opening_balance', 'id');
        $owed = Sale::query()->whereIn('customer_id', $customerIds)->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total - paid) as amount')->pluck('amount', 'customer_id');
        $recovered = Recovery::query()->whereIn('customer_id', $customerIds)->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(amount) as amount')->pluck('amount', 'customer_id');
        $returned = SaleReturn::query()->whereIn('customer_id', $customerIds)->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(credit_amount - refund_amount) as amount')->pluck('amount', 'customer_id');

        $balances = [];

        foreach ($customerIds as $id) {
            $balances[$id] = (int) ($opening[$id] ?? 0) + (int) ($owed[$id] ?? 0) - (int) ($recovered[$id] ?? 0) - (int) ($returned[$id] ?? 0);
        }

        return $balances;
    }

    public function balance(int $customerId): int
    {
        return $this->balances([$customerId])[$customerId] ?? 0;
    }

    /**
     * @return array{balance: int, opening_balance: int, entries: list<array<string, mixed>>}
     */
    public function ledger(Customer $customer): array
    {
        /** @var Collection<int, array<string, mixed>> $entries */
        $entries = collect();

        foreach (Sale::query()->where('customer_id', $customer->getKey())->get() as $sale) {
            $entries->push(['date' => $sale->sold_on->toDateString(), 'type' => 'sale', 'id' => $sale->id, 'debit' => $sale->total - $sale->paid, 'credit' => 0, 'note' => $sale->note]);
        }

        foreach (Recovery::query()->where('customer_id', $customer->getKey())->get() as $recovery) {
            $entries->push(['date' => $recovery->received_on->toDateString(), 'type' => 'recovery', 'id' => $recovery->id, 'debit' => 0, 'credit' => $recovery->amount, 'note' => $recovery->note]);
        }

        foreach (SaleReturn::query()->where('customer_id', $customer->getKey())->get() as $return) {
            $entries->push(['date' => $return->returned_on->toDateString(), 'type' => 'return', 'id' => $return->id, 'debit' => 0, 'credit' => $return->credit_amount - $return->refund_amount, 'note' => $return->note]);
        }

        $running = $customer->opening_balance;
        $sorted = $entries->sortBy([['date', 'asc'], ['type', 'asc'], ['id', 'asc']])->values()->map(function (array $entry) use (&$running): array {
            $running += $entry['debit'] - $entry['credit'];
            $entry['balance'] = $running;

            return $entry;
        });

        return ['balance' => $running, 'opening_balance' => $customer->opening_balance, 'entries' => $sorted->all()];
    }
}
