<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListCommissionRulesRequest;
use App\Http\Requests\Api\V1\StoreCommissionRuleRequest;
use App\Http\Requests\Api\V1\UpdateCommissionRuleRequest;
use App\Http\Resources\Api\V1\CommissionRuleResource;
use App\Services\CommissionRuleService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CommissionRuleController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly CommissionRuleService $service) {}

    public function index(ListCommissionRulesRequest $request): AnonymousResourceCollection
    {
        return CommissionRuleResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreCommissionRuleRequest $request): JsonResponse
    {
        return (new CommissionRuleResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $rule): CommissionRuleResource
    {
        $this->allow($request, Permissions::COMMISSION_VIEW);

        return new CommissionRuleResource($this->service->find($rule));
    }

    public function update(UpdateCommissionRuleRequest $request, int $rule): CommissionRuleResource
    {
        return new CommissionRuleResource($this->service->update($this->service->find($rule), $request->validated()));
    }

    public function destroy(Request $request, int $rule): Response
    {
        $this->allow($request, Permissions::COMMISSION_MANAGE);
        $this->service->delete($this->service->find($rule));

        return response()->noContent();
    }
}
