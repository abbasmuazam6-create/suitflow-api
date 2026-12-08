<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\StockMovement;
use App\Support\Features;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes an audit trail row when a business record is created or changed, if
 * the business has the audit log option on. Passwords and tokens are never
 * recorded because users are not observed.
 */
class AuditObserver
{
    private const SKIP = ['updated_at', 'created_at', 'business_id'];

    public function __construct(private readonly TenantContext $tenant) {}

    public function created(Model $model): void
    {
        // Of the stock movements only write-offs and manual adjustments are worth a line.
        if ($model instanceof StockMovement && ! in_array($model->type, ['written_off', 'adjusted'], true)) {
            return;
        }

        $this->write($model, 'created', array_diff_key($model->getAttributes(), array_flip(self::SKIP)));
    }

    public function updated(Model $model): void
    {
        $changes = [];

        foreach (array_diff_key($model->getChanges(), array_flip(self::SKIP)) as $key => $new) {
            $changes[$key] = ['from' => $model->getOriginal($key), 'to' => $new];
        }

        if ($changes !== []) {
            $this->write($model, 'updated', $changes);
        }
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', array_diff_key($model->getAttributes(), array_flip(self::SKIP)));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function write(Model $model, string $action, array $meta): void
    {
        if ($this->tenant->id() === null || ! $this->tenant->featureEnabled(Features::AUDIT_LOG)) {
            return;
        }

        AuditLog::query()->create([
            'user_id' => request()->user()?->getKey(),
            'event' => Str::snake(class_basename($model)).'.'.$action,
            'subject_type' => Str::snake(class_basename($model)),
            'subject_id' => $model->getKey(),
            'meta' => $meta,
        ]);
    }
}
