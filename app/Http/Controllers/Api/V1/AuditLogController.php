<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAuditLogsRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class AuditLogController extends Controller
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function index(ListAuditLogsRequest $request): JsonResponse
    {
        $f = $request->validated();
        $page = AuditLog::query()
            ->when($f['event'] ?? null, fn (Builder $q, $v) => $q->where('event', $v))
            ->when($f['subject_type'] ?? null, fn (Builder $q, $v) => $q->where('subject_type', $v))
            ->when($f['subject_id'] ?? null, fn (Builder $q, $v) => $q->where('subject_id', $v))
            ->when($f['user_id'] ?? null, fn (Builder $q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('created_at', '<=', $v))
            ->orderByDesc('id')
            ->paginate((int) ($f['per_page'] ?? 25));

        // Names come from the business's own users only.
        $names = User::forBusiness((int) $this->tenant->id())
            ->whereIn('id', $page->getCollection()->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'user_id' => $log->user_id,
                'user' => $names[$log->user_id] ?? null,
                'meta' => $log->meta,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
