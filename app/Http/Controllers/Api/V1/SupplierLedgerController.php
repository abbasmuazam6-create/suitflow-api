<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Services\SupplierAccountService;
use App\Services\SupplierService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierLedgerController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly SupplierService $suppliers,
        private readonly SupplierAccountService $accounts,
    ) {}

    public function __invoke(Request $request, int $supplier): JsonResponse
    {
        $this->allow($request, Permissions::SUPPLIERS_VIEW, Permissions::PURCHASES_VIEW);

        $model = $this->suppliers->find($supplier);

        return response()->json(['data' => [
            'supplier' => ['id' => $model->id, 'name' => $model->name],
        ] + $this->accounts->ledger($model)]);
    }
}
