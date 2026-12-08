<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListProductionStagesRequest;
use App\Http\Requests\Api\V1\StoreProductionStageRequest;
use App\Http\Requests\Api\V1\UpdateProductionStageRequest;
use App\Http\Resources\Api\V1\ProductionStageResource;
use App\Services\ProductionStageService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductionStageController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly ProductionStageService $service) {}

    public function index(ListProductionStagesRequest $request): AnonymousResourceCollection
    {
        return ProductionStageResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreProductionStageRequest $request): JsonResponse
    {
        return (new ProductionStageResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $stage): ProductionStageResource
    {
        $this->allow($request, Permissions::PRODUCTION_VIEW);

        return new ProductionStageResource($this->service->find($stage));
    }

    public function update(UpdateProductionStageRequest $request, int $stage): ProductionStageResource
    {
        return new ProductionStageResource($this->service->update($this->service->find($stage), $request->validated()));
    }

    public function destroy(Request $request, int $stage): Response
    {
        $this->allow($request, Permissions::PRODUCTION_CONFIGURE);
        $this->service->delete($this->service->find($stage));

        return response()->noContent();
    }
}
