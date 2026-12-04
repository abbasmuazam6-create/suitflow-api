<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PeriodRequest;
use App\Models\Representative;
use App\Services\AccessScope;
use App\Services\RepresentativeAccountService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;

class RepresentativeAccountController extends Controller
{
    use ChecksPermissions;

    public function __construct(
        private readonly RepresentativeAccountService $accounts,
        private readonly AccessScope $scope,
    ) {}

    public function show(PeriodRequest $request, int $representative): JsonResponse
    {
        $this->allow($request, Permissions::ACCOUNTS_VIEW, Permissions::ACCOUNTS_VIEW_OWN);

        $own = $this->scope->representativeId($request->user(), Permissions::ACCOUNTS_VIEW);
        $rep = Representative::query()
            ->when($own !== null, fn ($q) => $q->where('id', $own))
            ->findOrFail($representative);

        return response()->json(['data' => $this->accounts->account($rep, $request->validated('from'), $request->validated('to'))]);
    }
}
