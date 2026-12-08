<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListDistributionsRequest;
use App\Http\Requests\Api\V1\StoreDistributionRequest;
use App\Http\Resources\Api\V1\DistributionResource;
use App\Http\Requests\Api\V1\UpdateDistributionRequest;
use App\Services\ReversalService;
use App\Services\DistributionService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DistributionController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly DistributionService $service,
        private readonly ReversalService $reversals,
    ) {}

    public function index(ListDistributionsRequest $request): AnonymousResourceCollection
    {
        return DistributionResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreDistributionRequest $request): JsonResponse
    {
        return (new DistributionResource($this->service->create($request->validated(), $request->user())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $distribution): DistributionResource
    {
        $this->allow($request, Permissions::DISTRIBUTION_VIEW);

        return new DistributionResource($this->service->find($distribution));
    }

    public function impact(Request $request, int $distribution): JsonResponse
    {
        $this->allow($request, Permissions::DISTRIBUTION_ISSUE);

        return response()->json(['data' => $this->reversals->distributionImpact($distribution)]);
    }

    public function update(UpdateDistributionRequest $request, int $distribution): DistributionResource
    {
        $this->reversals->updateDistribution($distribution, $request->validated());

        return new DistributionResource($this->service->find($distribution));
    }

    public function destroy(Request $request, int $distribution): JsonResponse
    {
        $this->allow($request, Permissions::DISTRIBUTION_ISSUE);

        return response()->json($this->reversals->deleteDistribution($distribution, $request->user()));
    }
}
