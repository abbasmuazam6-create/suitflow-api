<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSupplierPaymentRequest;
use App\Http\Resources\Api\V1\SupplierPaymentResource;
use App\Services\SupplierAccountService;
use Illuminate\Http\JsonResponse;

class SupplierPaymentController extends Controller
{
    public function __construct(private readonly SupplierAccountService $accounts) {}

    public function store(StoreSupplierPaymentRequest $request): JsonResponse
    {
        return (new SupplierPaymentResource($this->accounts->pay($request->validated(), $request->user())))
            ->response()
            ->setStatusCode(201);
    }
}
