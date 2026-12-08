<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListExpensesRequest;
use App\Http\Requests\Api\V1\StoreExpenseRequest;
use App\Http\Requests\Api\V1\UpdateExpenseRequest;
use App\Http\Resources\Api\V1\ExpenseResource;
use App\Services\ExpenseService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ExpenseController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly ExpenseService $service) {}

    public function index(ListExpensesRequest $request): AnonymousResourceCollection
    {
        return ExpenseResource::collection($this->service->paginate(
            $request->safe()->except('per_page'),
            (int) ($request->validated('per_page') ?: 25),
        ));
    }

    public function store(StoreExpenseRequest $request): JsonResponse
    {
        return (new ExpenseResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $expense): ExpenseResource
    {
        $this->allow($request, Permissions::EXPENSES_VIEW);

        return new ExpenseResource($this->service->find($expense));
    }

    public function update(UpdateExpenseRequest $request, int $expense): ExpenseResource
    {
        return new ExpenseResource($this->service->update($this->service->find($expense), $request->validated()));
    }

    public function destroy(Request $request, int $expense): Response
    {
        $this->allow($request, Permissions::EXPENSES_MANAGE);
        $this->service->delete($this->service->find($expense));

        return response()->noContent();
    }
}
