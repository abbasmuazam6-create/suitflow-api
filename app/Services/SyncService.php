<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Recovery;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Village;
use App\Support\Access\Permissions;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Offline support for the phone app. The app keeps its own copy of what a
 * representative needs (pull) and later uploads what was done offline (push).
 * The server decides: a sale of a suit that is no longer available is
 * refused for that one entry and reported back, and the others still save.
 */
class SyncService
{
    public const TYPES = ['sale', 'recovery', 'sale_return'];

    public function __construct(
        private readonly SaleService $sales,
        private readonly RecoveryService $recoveries,
        private readonly AccessScope $scope,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Everything a phone needs to work offline, changed since `$since`.
     *
     * @return array<string, mixed>
     */
    public function pull(User $user, ?string $since): array
    {
        $own = $this->scope->representativeId($user, Permissions::SALES_VIEW_ALL);
        $changed = fn (Builder $q) => $q->when($since, fn (Builder $q2, $v) => $q2->where('updated_at', '>=', $v));

        $customers = Customer::query()->tap($changed)
            ->when($own !== null, fn (Builder $q) => $q->where('representative_id', $own))->orderBy('id')->get();
        $balances = app(CustomerAccountService::class)->balances($customers->pluck('id')->map(fn ($id) => (int) $id)->all());

        $stock = StockItem::query()->with('product')->tap($changed)
            ->when(
                $own !== null,
                fn (Builder $q) => $q->where('representative_id', $own),
                fn (Builder $q) => $q->whereIn('status', [StockItem::IN_WAREHOUSE, StockItem::WITH_REPRESENTATIVE]),
            )->orderBy('id')->limit(5000)->get();

        return [
            'server_time' => now()->toIso8601String(),
            'products' => Product::query()->tap($changed)->orderBy('id')->get()->map(fn (Product $p) => [
                'id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'category' => $p->category,
                'selling_price' => $p->selling_price, 'is_active' => $p->is_active,
            ])->all(),
            'villages' => Village::query()->tap($changed)->orderBy('id')->get(['id', 'name', 'is_active'])->all(),
            'customers' => $customers->map(fn (Customer $c) => [
                'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'address' => $c->address,
                'village_id' => $c->village_id, 'representative_id' => $c->representative_id,
                'credit_limit' => $c->credit_limit, 'balance' => $balances[$c->id] ?? 0, 'is_active' => $c->is_active,
            ])->all(),
            'stock_items' => $stock->map(fn (StockItem $i) => [
                'id' => $i->id, 'barcode' => $i->barcode, 'product_id' => $i->product_id, 'product' => $i->product?->name,
                'selling_price' => $i->selling_price, 'status' => $i->status, 'representative_id' => $i->representative_id,
                'size' => $i->size, 'color' => $i->color,
            ])->all(),
        ];
    }

    /**
     * Save what was done offline. Each entry succeeds or fails on its own.
     *
     * @param  list<array<string, mixed>>  $operations
     * @return list<array<string, mixed>>
     */
    public function push(User $user, array $operations): array
    {
        $own = $this->scope->representativeId($user, Permissions::SALES_VIEW_ALL);
        $results = [];

        foreach ($operations as $operation) {
            $uuid = $operation['client_uuid'] ?? null;
            $type = $operation['type'];

            try {
                $results[] = ['client_uuid' => $uuid, 'type' => $type] + $this->apply($user, $own, $type, $operation['data'] + ['client_uuid' => $uuid]);
            } catch (ValidationException $e) {
                $results[] = ['client_uuid' => $uuid, 'type' => $type, 'status' => 'error', 'errors' => $e->errors()];
            } catch (HttpException $e) {
                $results[] = ['client_uuid' => $uuid, 'type' => $type, 'status' => 'error', 'errors' => ['operation' => [$e->getMessage() ?: 'Not allowed.']]];
            }
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function apply(User $user, ?int $own, string $type, array $data): array
    {
        $business = $this->tenant->id();
        $inBusiness = fn (string $table) => Rule::exists($table, 'id')->where('business_id', $business);

        if ($type === 'sale') {
            abort_unless($user->can(Permissions::SALES_CREATE), 403, 'You do not have permission to sell.');
            $data = Validator::make($data, [
                'client_uuid' => ['required', 'string', 'max:64'],
                'customer_id' => ['required', 'integer', $inBusiness('customers')],
                'representative_id' => ['nullable', 'integer', $inBusiness('representatives')],
                'sold_on' => ['required', 'date'],
                'payment_type' => ['required', Rule::in([Sale::CASH, Sale::CREDIT])],
                'discount' => ['sometimes', 'integer', 'min:0'],
                'paid' => ['sometimes', 'integer', 'min:0'],
                'note' => ['nullable', 'string', 'max:1000'],
                'stock_item_ids' => ['required_without:barcodes', 'array', 'max:200'],
                'stock_item_ids.*' => ['integer'],
                'barcodes' => ['required_without:stock_item_ids', 'array', 'max:200'],
                'barcodes.*' => ['string', 'max:64'],
            ])->validate();
            [$sale, $created] = $this->sales->create($data, $user, $own);

            return ['status' => $created ? 'created' : 'duplicate', 'id' => $sale->id];
        }

        if ($type === 'recovery') {
            abort_unless($user->can(Permissions::RECOVERIES_CREATE), 403, 'You do not have permission to record recoveries.');
            $data = Validator::make($data, [
                'client_uuid' => ['required', 'string', 'max:64'],
                'customer_id' => ['required', 'integer', $inBusiness('customers')],
                'representative_id' => ['nullable', 'integer', $inBusiness('representatives')],
                'amount' => ['required', 'integer', 'min:1'],
                'received_on' => ['required', 'date'],
                'note' => ['nullable', 'string', 'max:1000'],
            ])->validate();
            [$recovery, $created] = $this->recoveries->create($data, $user, $own);

            return ['status' => $created ? 'created' : 'duplicate', 'id' => $recovery->id];
        }

        abort_unless($user->can(Permissions::SALES_RETURN), 403, 'You do not have permission to take returns.');
        $data = Validator::make($data, [
            'client_uuid' => ['required', 'string', 'max:64'],
            'sale_id' => ['required_without:sale_client_uuid', 'nullable', 'integer'],
            'sale_client_uuid' => ['required_without:sale_id', 'nullable', 'string', 'max:64'],
            'returned_on' => ['required', 'date'],
            'sale_item_ids' => ['required', 'array', 'min:1', 'max:200'],
            'sale_item_ids.*' => ['integer', 'distinct'],
            'refund_amount' => ['sometimes', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $saleId = $data['sale_id'] ?? Sale::query()->where('client_uuid', $data['sale_client_uuid'])->value('id');

        if ($saleId === null) {
            throw ValidationException::withMessages(['sale_client_uuid' => ['That sale has not been uploaded yet.']]);
        }

        [$return, $created] = $this->sales->recordReturn((int) $saleId, $data, $user, $own);

        return ['status' => $created ? 'created' : 'duplicate', 'id' => $return->id];
    }
}
