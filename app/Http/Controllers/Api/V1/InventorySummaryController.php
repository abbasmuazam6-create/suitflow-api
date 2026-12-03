<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Services\StockService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventorySummaryController extends Controller
{
    use ChecksPermissions;

    public function __invoke(Request $request, StockService $stock): JsonResponse
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        return response()->json(['data' => $stock->summary()]);
    }
}
