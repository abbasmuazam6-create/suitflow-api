<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListFabricsRequest;
use App\Http\Requests\Api\V1\StoreFabricRequest;
use App\Http\Requests\Api\V1\UpdateFabricRequest;
use App\Http\Resources\Api\V1\FabricResource;
use App\Services\FabricService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class FabricController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly FabricService $service) {}

    public function index(ListFabricsRequest $request): AnonymousResourceCollection
    {
        return FabricResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreFabricRequest $request): JsonResponse
    {
        return (new FabricResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $fabric): FabricResource
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        return new FabricResource($this->service->find($fabric));
    }

    public function update(UpdateFabricRequest $request, int $fabric): FabricResource
    {
        return new FabricResource($this->service->update($this->service->find($fabric), $request->validated()));
    }

    public function destroy(Request $request, int $fabric): Response
    {
        $this->allow($request, Permissions::INVENTORY_MANAGE);
        $this->service->delete($this->service->find($fabric));

        return response()->noContent();
    }
}
