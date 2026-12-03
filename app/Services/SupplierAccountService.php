<?php

namespace App\Services;

use App\Models\Fabric;
use App\Models\Purchase;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\SupplierReturnItem;
use App\Models\User;
use App\Support\Features;
use App\Support\Quantity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the business owes a supplier: purchases, payments and returns.
 * A positive balance means the business owes the supplier.
 */
class SupplierAccountService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @return array{balance: int, entries: list<array<string, mixed>>}
     */
    public function ledger(Supplier $supplier): array
    {
        $entries = [];

        if ($supplier->opening_balance !== 0) {
            $entries[] = ['date' => $supplier->created_at->toDateString(), 'sort' => 0, 'type' => 'opening', 'reference' => null, 'debit' => $supplier->opening_balance, 'credit' => 0];
        }

        foreach (Purchase::query()->where('supplier_id', $supplier->id)->get() as $purchase) {
            $entries[] = ['date' => $purchase->purchased_on->toDateString(), 'sort' => $purchase->id, 'type' => 'purchase', 'reference' => $purchase->reference ?? "#{$purchase->id}", 'debit' => $purchase->total, 'credit' => 0];
        }

        foreach (SupplierPayment::query()->where('supplier_id', $supplier->id)->get() as $payment) {
            $entries[] = ['date' => $payment->paid_on->toDateString(), 'sort' => $payment->id, 'type' => 'payment', 'reference' => $payment->method, 'debit' => 0, 'credit' => $payment->amount];
        }

        foreach (SupplierReturn::query()->where('supplier_id', $supplier->id)->get() as $return) {
            $entries[] = ['date' => $return->returned_on->toDateString(), 'sort' => $return->id, 'type' => 'return', 'reference' => $return->note, 'debit' => 0, 'credit' => $return->amount];
        }

        $rank = ['opening' => 0, 'purchase' => 1, 'payment' => 2, 'return' => 3];
        usort($entries, fn ($a, $b) => [$a['date'], $rank[$a['type']], $a['sort']] <=> [$b['date'], $rank[$b['type']], $b['sort']]);

        $balance = 0;
        foreach ($entries as &$entry) {
            $balance += $entry['debit'] - $entry['credit'];
            $entry['balance'] = $balance;
            unset($entry['sort']);
        }
        unset($entry);

        return ['balance' => $balance, 'entries' => $entries];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data, User $user): SupplierPayment
    {
        $this->tenant->requireFeature(Features::SUPPLIER_CREDIT);

        return DB::transaction(function () use ($data, $user): SupplierPayment {
            $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
            $amount = (int) $data['amount'];
            $purchaseId = isset($data['purchase_id']) ? (int) $data['purchase_id'] : null;

            if ($purchaseId !== null) {
                $purchase = Purchase::query()->lockForUpdate()->where('supplier_id', $supplier->id)->find($purchaseId);

                if ($purchase === null) {
                    throw ValidationException::withMessages(['purchase_id' => ['That purchase is not from this supplier.']]);
                }

                if ($amount > $purchase->total - $purchase->paid) {
                    throw ValidationException::withMessages(['amount' => ['This is more than is still owed on the purchase.']]);
                }

                $purchase->increment('paid', $amount);
            }

            return SupplierPayment::query()->create([
                'supplier_id' => $supplier->getKey(),
                'purchase_id' => $purchaseId,
                'amount' => $amount,
                'paid_on' => $data['paid_on'],
                'method' => $data['method'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $user->getKey(),
            ]);
        });
    }

    /**
     * Send goods back to a supplier for credit.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordReturn(array $data, User $user): SupplierReturn
    {
        $this->tenant->requireFeature(Features::SUPPLIER_RETURNS);

        return DB::transaction(function () use ($data, $user): SupplierReturn {
            $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);

            $return = SupplierReturn::query()->create([
                'supplier_id' => $supplier->getKey(),
                'returned_on' => $data['returned_on'],
                'amount' => 0,
                'note' => $data['note'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            $total = 0;

            foreach ($data['items'] as $index => $line) {
                if (! empty($line['stock_item_id'])) {
                    $item = StockItem::query()->lockForUpdate()->findOrFail((int) $line['stock_item_id']);

                    if ($item->status !== StockItem::IN_WAREHOUSE) {
                        throw ValidationException::withMessages(["items.$index.stock_item_id" => ["Suit {$item->barcode} is not in the warehouse."]]);
                    }

                    $item->update(['status' => StockItem::RETURNED_TO_SUPPLIER]);
                    $this->stock->record('supplier_returned', $item, ['reference_type' => 'supplier_return', 'reference_id' => $return->getKey(), 'user_id' => $user->getKey()]);

                    $amount = $item->cost_price;
                    SupplierReturnItem::query()->create(['supplier_return_id' => $return->getKey(), 'stock_item_id' => $item->getKey(), 'quantity' => Quantity::SCALE, 'amount' => $amount]);
                } else {
                    $fabric = Fabric::query()->findOrFail((int) $line['fabric_id']);
                    $quantity = Quantity::fromInput($line['quantity'] ?? 0);

                    if ($quantity <= 0) {
                        throw ValidationException::withMessages(["items.$index.quantity" => ['Enter a quantity above zero.']]);
                    }

                    $this->stock->removeFabric($fabric, $quantity, 'supplier_returned', 'supplier_return', $return->getKey(), null, $user->getKey());

                    $amount = Quantity::times($quantity, $fabric->average_cost);
                    SupplierReturnItem::query()->create(['supplier_return_id' => $return->getKey(), 'fabric_id' => $fabric->getKey(), 'quantity' => $quantity, 'amount' => $amount]);
                }

                $total += $amount;
            }

            $return->update(['amount' => isset($data['amount']) ? (int) $data['amount'] : $total]);

            return $return->load('items');
        });
    }
}
