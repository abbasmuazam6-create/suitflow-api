<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListCustomersRequest;
use App\Http\Requests\Api\V1\StoreCustomerRequest;
use App\Http\Requests\Api\V1\UpdateCustomerRequest;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Services\AccessScope;
use App\Services\CustomerService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CustomerController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly CustomerService $service,
        private readonly AccessScope $scope,
    ) {}

    private function own(Request $request): ?int
    {
        return $this->scope->representativeId($request->user(), Permissions::SALES_VIEW_ALL);
    }

    public function index(ListCustomersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->safe()->except('per_page');
        $filters['own_representative_id'] = $this->own($request);

        return CustomerResource::collection($this->service->paginate($filters, (int) ($request->validated('per_page') ?: 25)));
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (($own = $this->own($request)) !== null) {
            $data['representative_id'] = $own;
        }

        return (new CustomerResource($this->service->create($data)))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $customer): CustomerResource
    {
        $this->allow($request, Permissions::CUSTOMERS_VIEW);

        return new CustomerResource($this->service->findFor($customer, $this->own($request)));
    }

    public function update(UpdateCustomerRequest $request, int $customer): CustomerResource
    {
        $data = $request->validated();
        $own = $this->own($request);

        if ($own !== null) {
            $data['representative_id'] = $own;
        }

        return new CustomerResource($this->service->update($this->service->findFor($customer, $own), $data));
    }

    public function destroy(Request $request, int $customer): Response
    {
        $this->allow($request, Permissions::CUSTOMERS_MANAGE);
        $this->service->delete($this->service->findFor($customer, $this->own($request)));

        return response()->noContent();
    }
}
