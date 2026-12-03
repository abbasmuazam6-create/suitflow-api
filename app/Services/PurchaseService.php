<?php

namespace App\Services;

use App\Models\Fabric;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Features;
use App\Support\Quantity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buying fabric (manufacturing) or finished suits (trading). A purchase puts
 * the goods into stock straight away.
 */
class PurchaseService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Purchase>
     */
    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return Purchase::query()
            ->with('supplier')
            ->when($filters['supplier_id'] ?? null, fn (Builder $q, $v) => $q->where('supplier_id', $v))
            ->when($filters['kind'] ?? null, fn (Builder $q, $v) => $q->where('kind', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('purchased_on', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('purchased_on', '<=', $v))
            ->orderByDesc('purchased_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id): Purchase
    {
        return Purchase::query()->with(['supplier', 'items.fabric', 'items.product'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): Purchase
    {
        $kind = (string) $data['kind'];

        if ($kind === Purchase::FABRIC) {
            $this->tenant->requireFeature(Features::MANUFACTURING);
        }

        $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
        if (! $supplier->is_active) {
            throw ValidationException::withMessages(['supplier_id' => ['This supplier is not active.']]);
        }

        $lines = $this->lines($kind, $data['items']);
        $total = array_sum(array_column($lines, 'line_total'));
        $paid = (int) ($data['paid'] ?? 0);

        if ($paid > $total) {
            throw ValidationException::withMessages(['paid' => ['The amount paid cannot be more than the total.']]);
        }

        if ($paid < $total) {
            $this->tenant->requireFeature(Features::SUPPLIER_CREDIT);
        }

        return DB::transaction(function () use ($data, $user, $kind, $supplier, $lines, $total, $paid): Purchase {
            $purchase = Purchase::query()->create([
                'supplier_id' => $supplier->getKey(),
                'kind' => $kind,
                'reference' => $data['reference'] ?? null,
                'purchased_on' => $data['purchased_on'],
                'total' => $total,
                'paid' => $paid,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            foreach ($lines as $line) {
                $item = PurchaseItem::query()->create([
                    'purchase_id' => $purchase->getKey(),
                    'fabric_id' => $line['fabric_id'] ?? null,
                    'product_id' => $line['product_id'] ?? null,
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $line['line_total'],
                    'selling_price' => $line['selling_price'] ?? null,
                    'size' => $line['size'] ?? null,
                    'color' => $line['color'] ?? null,
                ]);

                $kind === Purchase::FABRIC
                    ? $this->receiveFabric($item, $purchase, $user)
                    : $this->receiveSuits($item, $purchase, $line['barcodes'] ?? [], $user);
            }

            if ($paid > 0) {
                SupplierPayment::query()->create([
                    'supplier_id' => $supplier->getKey(),
                    'purchase_id' => $purchase->getKey(),
                    'amount' => $paid,
                    'paid_on' => $data['purchased_on'],
                    'note' => 'Paid with the purchase',
                    'created_by' => $user->getKey(),
                ]);
            }

            return $this->find($purchase->getKey());
        });
    }

    /**
     * Turn request lines into integer quantities and totals.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function lines(string $kind, array $items): array
    {
        $lines = [];

        foreach ($items as $index => $item) {
            $quantity = Quantity::fromInput($item['quantity']);

            if ($quantity <= 0) {
                throw ValidationException::withMessages(["items.$index.quantity" => ['Enter a quantity above zero.']]);
            }

            $line = [
                'quantity' => $quantity,
                'unit_cost' => (int) $item['unit_cost'],
                'line_total' => Quantity::times($quantity, (int) $item['unit_cost']),
            ];

            if ($kind === Purchase::FABRIC) {
                $line['fabric_id'] = (int) $item['fabric_id'];
            } else {
                if ($quantity % Quantity::SCALE !== 0) {
                    throw ValidationException::withMessages(["items.$index.quantity" => ['Suits are counted in whole numbers.']]);
                }

                $barcodes = array_values(array_filter($item['barcodes'] ?? [], fn ($code) => $code !== null && $code !== ''));
                if ($barcodes !== [] && count($barcodes) !== intdiv($quantity, Quantity::SCALE)) {
                    throw ValidationException::withMessages(["items.$index.barcodes" => ['Give one barcode for every suit, or none.']]);
                }

                $line += [
                    'product_id' => (int) $item['product_id'],
                    'selling_price' => isset($item['selling_price']) ? (int) $item['selling_price'] : null,
                    'size' => $item['size'] ?? null,
                    'color' => $item['color'] ?? null,
                    'barcodes' => $barcodes,
                ];
            }

            $lines[] = $line;
        }

        return $lines;
    }

    private function receiveFabric(PurchaseItem $item, Purchase $purchase, User $user): void
    {
        $fabric = Fabric::query()->lockForUpdate()->findOrFail($item->fabric_id);

        $this->stock->addFabric($fabric, $item->quantity, $item->unit_cost, $purchase->getKey(), $user->getKey());
    }

    /**
     * @param  list<string>  $barcodes
     */
    private function receiveSuits(PurchaseItem $item, Purchase $purchase, array $barcodes, User $user): void
    {
        $product = Product::query()->findOrFail($item->product_id);
        $price = $item->selling_price ?? $product->selling_price;

        for ($i = 0; $i < intdiv($item->quantity, Quantity::SCALE); $i++) {
            $this->stock->receive(
                $product,
                $item->unit_cost,
                $price,
                [
                    'size' => $item->size,
                    'color' => $item->color,
                    'barcode' => $barcodes[$i] ?? null,
                    'received_on' => $purchase->purchased_on->toDateString(),
                ],
                'purchase',
                $purchase->getKey(),
                $user->getKey(),
            );
        }
    }
}
