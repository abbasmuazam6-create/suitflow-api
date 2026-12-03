<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Services\AccessScope;
use App\Services\CustomerAccountService;
use App\Services\CustomerService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerLedgerController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomerAccountService $accounts,
        private readonly AccessScope $scope,
    ) {}

    public function show(Request $request, int $customer): JsonResponse
    {
        $this->allow($request, Permissions::ACCOUNTS_VIEW, Permissions::ACCOUNTS_VIEW_OWN);

        $own = $this->scope->representativeId($request->user(), Permissions::ACCOUNTS_VIEW);
        $model = $this->customers->findFor($customer, $own);

        return response()->json(['data' => ['customer' => ['id' => $model->id, 'name' => $model->name]] + $this->accounts->ledger($model)]);
    }
}
