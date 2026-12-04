<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PeriodRequest;
use App\Services\ReportService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly ReportService $reports) {}

    public function sales(PeriodRequest $request): JsonResponse
    {
        $this->allow($request, Permissions::REPORTS_VIEW);

        return response()->json(['data' => $this->reports->sales($request->validated('from'), $request->validated('to'))]);
    }

    public function stock(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::REPORTS_VIEW);

        return response()->json(['data' => $this->reports->stock()]);
    }

    public function receivables(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::REPORTS_VIEW);
        $filters = $request->validate(['village_id' => ['sometimes', 'nullable', 'integer'], 'representative_id' => ['sometimes', 'nullable', 'integer']]);

        return response()->json(['data' => $this->reports->receivables($filters['village_id'] ?? null, $filters['representative_id'] ?? null)]);
    }

    public function representatives(PeriodRequest $request): JsonResponse
    {
        $this->allow($request, Permissions::REPORTS_VIEW);

        return response()->json(['data' => $this->reports->representatives($request->validated('from'), $request->validated('to'))]);
    }
}
