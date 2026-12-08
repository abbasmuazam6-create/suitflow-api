<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListProductsRequest;
use App\Http\Requests\Api\V1\StoreProductRequest;
use App\Http\Requests\Api\V1\UpdateProductRequest;
use App\Http\Resources\Api\V1\ProductResource;
use App\Services\ProductService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly ProductService $service) {}

    public function index(ListProductsRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        return (new ProductResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $product): ProductResource
    {
        $this->allow($request, Permissions::INVENTORY_VIEW);

        return new ProductResource($this->service->find($product));
    }

    public function update(UpdateProductRequest $request, int $product): ProductResource
    {
        return new ProductResource($this->service->update($this->service->find($product), $request->validated()));
    }

    public function destroy(Request $request, int $product): Response
    {
        $this->allow($request, Permissions::INVENTORY_MANAGE);
        $this->service->delete($this->service->find($product));

        return response()->noContent();
    }
}
