<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListSalesRequest;
use App\Http\Requests\Api\V1\StoreSaleRequest;
use App\Http\Requests\Api\V1\StoreSaleReturnRequest;
use App\Http\Resources\Api\V1\SaleResource;
use App\Http\Resources\Api\V1\SaleReturnResource;
use App\Services\AccessScope;
use App\Services\SaleService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SaleController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly SaleService $service,
        private readonly AccessScope $scope,
    ) {}

    private function own(Request $request): ?int
    {
        return $this->scope->representativeId($request->user(), Permissions::SALES_VIEW_ALL);
    }

    public function index(ListSalesRequest $request): AnonymousResourceCollection
    {
        return SaleResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            $this->own($request),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        [$sale, $created] = $this->service->create($request->validated(), $request->user(), $this->own($request));

        return (new SaleResource($sale))->response()->setStatusCode($created ? 201 : 200);
    }

    public function show(Request $request, int $sale): SaleResource
    {
        $this->allow($request, Permissions::SALES_VIEW_ALL, Permissions::SALES_VIEW_OWN);

        $model = $this->service->find($sale, $this->own($request));
        $model->setAttribute('returns_list', $this->service->returnsOf($model));

        return new SaleResource($model);
    }

    public function storeReturn(StoreSaleReturnRequest $request, int $sale): JsonResponse
    {
        [$return, $created] = $this->service->recordReturn($sale, $request->validated(), $request->user(), $this->own($request));

        return (new SaleReturnResource($return))->response()->setStatusCode($created ? 201 : 200);
    }
}
