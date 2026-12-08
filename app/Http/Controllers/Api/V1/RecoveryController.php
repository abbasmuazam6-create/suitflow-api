<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListRecoveriesRequest;
use App\Http\Requests\Api\V1\StoreRecoveryRequest;
use App\Http\Requests\Api\V1\UpdateRecoveryRequest;
use App\Http\Resources\Api\V1\RecoveryResource;
use App\Services\AccessScope;
use App\Services\RecoveryService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RecoveryController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly RecoveryService $service,
        private readonly AccessScope $scope,
    ) {}

    private function own(Request $request): ?int
    {
        return $this->scope->representativeId($request->user(), Permissions::RECOVERIES_VIEW_ALL);
    }

    public function index(ListRecoveriesRequest $request): AnonymousResourceCollection
    {
        return RecoveryResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            $this->own($request),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreRecoveryRequest $request): JsonResponse
    {
        [$recovery, $created] = $this->service->create($request->validated(), $request->user(), $this->own($request));

        return (new RecoveryResource($recovery))->response()->setStatusCode($created ? 201 : 200);
    }

    public function show(Request $request, int $recovery): RecoveryResource
    {
        $this->allow($request, Permissions::RECOVERIES_VIEW_ALL, Permissions::RECOVERIES_VIEW_OWN);

        return new RecoveryResource($this->service->find($recovery, $this->own($request)));
    }

    public function update(UpdateRecoveryRequest $request, int $recovery): RecoveryResource
    {
        return new RecoveryResource($this->service->update($recovery, $request->validated(), $this->own($request)));
    }

    public function destroy(Request $request, int $recovery): Response
    {
        $this->allow($request, Permissions::ACCOUNTS_MANAGE);
        $this->service->delete($recovery, $this->own($request));

        return response()->noContent();
    }
}
