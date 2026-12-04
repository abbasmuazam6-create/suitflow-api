<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PeriodRequest;
use App\Services\ProfitLossService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;

class ProfitLossController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly ProfitLossService $report) {}

    public function show(PeriodRequest $request): JsonResponse
    {
        $this->allow($request, Permissions::ACCOUNTS_VIEW);

        return response()->json(['data' => $this->report->report($request->validated('from'), $request->validated('to'))]);
    }
}
