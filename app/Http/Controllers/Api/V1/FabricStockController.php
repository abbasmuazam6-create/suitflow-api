<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdjustFabricRequest;
use App\Http\Resources\Api\V1\FabricResource;
use App\Services\FabricService;
use App\Services\StockService;
use App\Support\Quantity;

class FabricStockController extends Controller
{
    public function __construct(
        private readonly FabricService $fabrics,
        private readonly StockService $stock,
    ) {}

    public function adjust(AdjustFabricRequest $request, int $fabric): FabricResource
    {
        $text = (string) $request->validated('quantity');
        $delta = ($text[0] ?? '') === '-' ? -Quantity::fromInput(substr($text, 1)) : Quantity::fromInput($text);

        return new FabricResource($this->stock->adjustFabric(
            $this->fabrics->find($fabric),
            $delta,
            $request->validated('reason'),
            $request->user()->getKey(),
        ));
    }
}
