<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListRepresentativesRequest;
use App\Http\Requests\Api\V1\StoreRepresentativeRequest;
use App\Http\Requests\Api\V1\UpdateRepresentativeRequest;
use App\Http\Resources\Api\V1\RepresentativeResource;
use App\Services\RepresentativeService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RepresentativeController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly RepresentativeService $service) {}

    public function index(ListRepresentativesRequest $request): AnonymousResourceCollection
    {
        return RepresentativeResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreRepresentativeRequest $request): JsonResponse
    {
        return (new RepresentativeResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $representative): RepresentativeResource
    {
        $this->allow($request, Permissions::REPRESENTATIVES_VIEW);

        return new RepresentativeResource($this->service->find($representative));
    }

    /**
     * The representative record of the signed-in user (404 when they have none).
     */
    public function me(Request $request): RepresentativeResource
    {
        $rep = $this->service->forUser((int) $request->user()->getKey());
        abort_if($rep === null, 404);

        return new RepresentativeResource($rep);
    }

    public function update(UpdateRepresentativeRequest $request, int $representative): RepresentativeResource
    {
        return new RepresentativeResource($this->service->update($this->service->find($representative), $request->validated()));
    }

    public function destroy(Request $request, int $representative): Response
    {
        $this->allow($request, Permissions::REPRESENTATIVES_MANAGE);
        $this->service->delete($this->service->find($representative));

        return response()->noContent();
    }
}
