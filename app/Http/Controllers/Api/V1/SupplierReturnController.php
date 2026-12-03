<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSupplierReturnRequest;
use App\Http\Resources\Api\V1\SupplierReturnResource;
use App\Services\SupplierAccountService;
use Illuminate\Http\JsonResponse;

class SupplierReturnController extends Controller
{
    public function __construct(private readonly SupplierAccountService $accounts) {}

    public function store(StoreSupplierReturnRequest $request): JsonResponse
    {
        return (new SupplierReturnResource($this->accounts->recordReturn($request->validated(), $request->user())))
            ->response()
            ->setStatusCode(201);
    }
}
