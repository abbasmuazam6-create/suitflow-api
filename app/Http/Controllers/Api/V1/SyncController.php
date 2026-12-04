<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncPushRequest;
use App\Services\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(private readonly SyncService $sync) {}

    public function pull(Request $request): JsonResponse
    {
        $since = $request->validate(['since' => ['sometimes', 'nullable', 'date']])['since'] ?? null;

        return response()->json(['data' => $this->sync->pull($request->user(), $since)]);
    }

    public function push(SyncPushRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->sync->push($request->user(), $request->validated('operations'))]);
    }
}
