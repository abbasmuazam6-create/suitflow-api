<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompleteBatchRequest;
use App\Http\Requests\Api\V1\IssueFabricRequest;
use App\Http\Requests\Api\V1\ListBatchesRequest;
use App\Http\Requests\Api\V1\StoreBatchRequest;
use App\Http\Requests\Api\V1\StoreStageEntryRequest;
use App\Http\Requests\Api\V1\UpdateBatchRequest;
use App\Http\Resources\Api\V1\ProductionBatchResource;
use App\Services\ProductionService;
use App\Services\ReversalService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductionBatchController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly ProductionService $production,
        private readonly ReversalService $reversals,
    ) {}

    public function index(ListBatchesRequest $request): AnonymousResourceCollection
    {
        return ProductionBatchResource::collection($this->production->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreBatchRequest $request): JsonResponse
    {
        return (new ProductionBatchResource($this->production->create($request->validated(), $request->user())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $batch): ProductionBatchResource
    {
        $this->allow($request, Permissions::PRODUCTION_VIEW);

        return new ProductionBatchResource($this->production->find($batch));
    }

    public function issueFabric(IssueFabricRequest $request, int $batch): ProductionBatchResource
    {
        return new ProductionBatchResource($this->production->issueFabric(
            $this->production->find($batch),
            (int) $request->validated('fabric_id'),
            $request->validated('quantity'),
            $request->user(),
        ));
    }

    public function addStage(StoreStageEntryRequest $request, int $batch): ProductionBatchResource
    {
        return new ProductionBatchResource($this->production->addStageEntry(
            $this->production->find($batch),
            $request->validated(),
            $request->user(),
        ));
    }

    public function complete(CompleteBatchRequest $request, int $batch): ProductionBatchResource
    {
        return new ProductionBatchResource($this->production->complete(
            $this->production->find($batch),
            $request->validated(),
            $request->user(),
        ));
    }

    public function cancel(Request $request, int $batch): ProductionBatchResource
    {
        $this->allow($request, Permissions::PRODUCTION_MANAGE);

        return new ProductionBatchResource($this->production->cancel($this->production->find($batch), $request->user()));
    }

    public function impact(Request $request, int $batch): JsonResponse
    {
        $this->allow($request, Permissions::PRODUCTION_MANAGE);

        return response()->json(['data' => $this->reversals->batchImpact($batch)]);
    }

    public function update(UpdateBatchRequest $request, int $batch): ProductionBatchResource
    {
        $this->reversals->updateBatch($batch, $request->validated());

        return new ProductionBatchResource($this->production->find($batch));
    }

    public function destroy(Request $request, int $batch): JsonResponse
    {
        $this->allow($request, Permissions::PRODUCTION_MANAGE);

        return response()->json($this->reversals->deleteBatch($batch, $request->user()));
    }
}
