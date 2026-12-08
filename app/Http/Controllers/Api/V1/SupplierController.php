<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListSuppliersRequest;
use App\Http\Requests\Api\V1\StoreSupplierRequest;
use App\Http\Requests\Api\V1\UpdateSupplierRequest;
use App\Http\Resources\Api\V1\SupplierResource;
use App\Services\SupplierService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SupplierController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly SupplierService $service) {}

    public function index(ListSuppliersRequest $request): AnonymousResourceCollection
    {
        return SupplierResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        return (new SupplierResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $supplier): SupplierResource
    {
        $this->allow($request, Permissions::SUPPLIERS_VIEW);

        return new SupplierResource($this->service->find($supplier));
    }

    public function update(UpdateSupplierRequest $request, int $supplier): SupplierResource
    {
        return new SupplierResource($this->service->update($this->service->find($supplier), $request->validated()));
    }

    public function destroy(Request $request, int $supplier): Response
    {
        $this->allow($request, Permissions::SUPPLIERS_MANAGE);
        $this->service->delete($this->service->find($supplier));

        return response()->noContent();
    }
}
