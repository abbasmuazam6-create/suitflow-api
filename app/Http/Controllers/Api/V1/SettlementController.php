<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListSettlementsRequest;
use App\Http\Requests\Api\V1\StoreSettlementRequest;
use App\Http\Requests\Api\V1\UpdateSettlementRequest;
use App\Http\Resources\Api\V1\SettlementResource;
use App\Services\AccessScope;
use App\Services\SettlementService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SettlementController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly SettlementService $service,
        private readonly AccessScope $scope,
    ) {}

    private function own(Request $request): ?int
    {
        return $this->scope->representativeId($request->user(), Permissions::ACCOUNTS_VIEW);
    }

    public function index(ListSettlementsRequest $request): AnonymousResourceCollection
    {
        return SettlementResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            $this->own($request),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreSettlementRequest $request): JsonResponse
    {
        return (new SettlementResource($this->service->create($request->validated(), $request->user())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $settlement): SettlementResource
    {
        $this->allow($request, Permissions::ACCOUNTS_VIEW, Permissions::ACCOUNTS_VIEW_OWN);

        return new SettlementResource($this->service->find($settlement, $this->own($request)));
    }

    public function update(UpdateSettlementRequest $request, int $settlement): SettlementResource
    {
        return new SettlementResource($this->service->update($settlement, $request->validated()));
    }

    public function destroy(Request $request, int $settlement): Response
    {
        $this->allow($request, Permissions::ACCOUNTS_MANAGE);
        $this->service->delete($settlement);

        return response()->noContent();
    }
}
