<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListStockItemsRequest;
use App\Http\Requests\Api\V1\UpdateStockItemRequest;
use App\Http\Requests\Api\V1\WriteOffStockRequest;
use App\Http\Resources\Api\V1\StockItemResource;
use App\Services\AccessScope;
use App\Services\StockService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockItemController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly StockService $stock,
        private readonly AccessScope $scope,
    ) {}

    private function own(Request $request): ?int
    {
        return $this->scope->representativeId($request->user(), Permissions::INVENTORY_MANAGE, Permissions::SALES_VIEW_ALL);
    }

    public function index(ListStockItemsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->safe()->except('per_page');
        $filters['own_representative_id'] = $this->own($request);

        return StockItemResource::collection($this->stock->paginateItems(
            $filters,
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function show(Request $request, int $item): StockItemResource
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        return new StockItemResource($this->stock->findItem($item, $this->own($request)));
    }

    public function barcode(Request $request, string $barcode): StockItemResource
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        return new StockItemResource($this->stock->findByBarcode($barcode, $this->own($request)));
    }

    public function update(UpdateStockItemRequest $request, int $item): StockItemResource
    {
        return new StockItemResource($this->stock->updateItem($this->stock->findItem($item), $request->validated()));
    }

    public function writeOff(WriteOffStockRequest $request): AnonymousResourceCollection
    {
        return StockItemResource::collection($this->stock->writeOff(
            array_map('intval', $request->validated('ids')),
            $request->validated('reason'),
            $request->user()->getKey(),
        ));
    }

    public function labels(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        // `ids[]=1&ids[]=2` or `ids=1,2,3`; at most 500 suits per sheet.
        $raw = $request->query('ids');
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = array_slice(array_values(array_unique(array_map('intval', array_filter($list, 'is_numeric')))), 0, 500);

        return response()->json(['data' => $this->stock->labels($ids)]);
    }
}
