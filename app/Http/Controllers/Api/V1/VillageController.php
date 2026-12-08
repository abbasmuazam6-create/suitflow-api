<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListVillagesRequest;
use App\Http\Requests\Api\V1\StoreVillageRequest;
use App\Http\Requests\Api\V1\UpdateVillageRequest;
use App\Http\Resources\Api\V1\VillageResource;
use App\Services\VillageService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class VillageController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly VillageService $service) {}

    public function index(ListVillagesRequest $request): AnonymousResourceCollection
    {
        return VillageResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreVillageRequest $request): JsonResponse
    {
        return (new VillageResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $village): VillageResource
    {
        $this->allow($request, Permissions::VILLAGES_VIEW);

        return new VillageResource($this->service->find($village));
    }

    public function update(UpdateVillageRequest $request, int $village): VillageResource
    {
        return new VillageResource($this->service->update($this->service->find($village), $request->validated()));
    }

    public function destroy(Request $request, int $village): Response
    {
        $this->allow($request, Permissions::VILLAGES_MANAGE);
        $this->service->delete($this->service->find($village));

        return response()->noContent();
    }
}
