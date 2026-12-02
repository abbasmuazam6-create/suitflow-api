<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListBusinessesRequest;
use App\Http\Requests\Api\V1\StoreBusinessRequest;
use App\Http\Requests\Api\V1\UpdateBusinessRequest;
use App\Http\Resources\Api\V1\BusinessResource;
use App\Models\Business;
use App\Services\BusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Platform administration of businesses. Routes are behind
 * ['auth:sanctum', 'super_admin'] and run without a tenant.
 */
class BusinessController extends Controller
{
    public function __construct(private readonly BusinessService $businesses) {}

    public function index(ListBusinessesRequest $request): AnonymousResourceCollection
    {
        return BusinessResource::collection($this->businesses->paginate(
            $request->validated('status'),
            $request->validated('q'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreBusinessRequest $request): JsonResponse
    {
        $created = $this->businesses->create(
            $request->safe()->only(['name', 'phone', 'address', 'manufacturing_enabled', 'features']),
            $request->validated('admin'),
        );

        return (new BusinessResource($created['business']))
            ->additional(['admin' => [
                'id' => $created['admin']->id,
                'name' => $created['admin']->name,
                'email' => $created['admin']->email,
                'phone' => $created['admin']->phone,
            ]])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Business $business): BusinessResource
    {
        return new BusinessResource($business->loadCount('users'));
    }

    public function update(UpdateBusinessRequest $request, Business $business): BusinessResource
    {
        return new BusinessResource($this->businesses->update($business, $request->validated()));
    }

    public function suspend(Business $business): BusinessResource
    {
        return new BusinessResource($this->businesses->suspend($business));
    }

    public function activate(Business $business): BusinessResource
    {
        return new BusinessResource($this->businesses->activate($business));
    }
}
