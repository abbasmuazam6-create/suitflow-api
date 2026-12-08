<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListPurchasesRequest;
use App\Http\Requests\Api\V1\StorePurchaseRequest;
use App\Http\Requests\Api\V1\UpdatePurchaseRequest;
use App\Http\Resources\Api\V1\PurchaseResource;
use App\Services\PurchaseService;
use App\Services\ReversalService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly PurchaseService $purchases,
        private readonly ReversalService $reversals,
    ) {}

    public function index(ListPurchasesRequest $request): AnonymousResourceCollection
    {
        return PurchaseResource::collection($this->purchases->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StorePurchaseRequest $request): JsonResponse
    {
        return (new PurchaseResource($this->purchases->create($request->validated(), $request->user())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $purchase): PurchaseResource
    {
        $this->allow($request, Permissions::PURCHASES_VIEW);

        return new PurchaseResource($this->purchases->find($purchase));
    }

    public function impact(Request $request, int $purchase): JsonResponse
    {
        $this->allow($request, Permissions::PURCHASES_CREATE);

        return response()->json(['data' => $this->reversals->purchaseImpact($purchase)]);
    }

    public function update(UpdatePurchaseRequest $request, int $purchase): PurchaseResource
    {
        $this->reversals->updatePurchase($purchase, $request->validated());

        return new PurchaseResource($this->purchases->find($purchase));
    }

    public function destroy(Request $request, int $purchase): JsonResponse
    {
        $this->allow($request, Permissions::PURCHASES_CREATE);

        return response()->json($this->reversals->deletePurchase($purchase, $request->user()));
    }
}
