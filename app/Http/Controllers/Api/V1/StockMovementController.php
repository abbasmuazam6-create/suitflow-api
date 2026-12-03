<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StockMovementResource;
use App\Services\StockService;
use App\Support\Access\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMovementController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly StockService $stock) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        $filters = $request->validate([
            'stock_item_id' => ['sometimes', 'integer'],
            'fabric_id' => ['sometimes', 'integer'],
            'type' => ['sometimes', 'string', 'max:30'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return StockMovementResource::collection($this->stock->movements(
            collect($filters)->except('per_page')->all(),
            (int) ($filters['per_page'] ?? 25),
        ));
    }
}
