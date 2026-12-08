<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ProductionStage;
use App\Services\Concerns\CrudService;
use App\Support\Tenancy\TenantContext;

/**
 * @extends CrudService<ProductionStage>
 */
class ProductionStageService extends CrudService
{
    /**
     * The usual steps of making a suit. A business can rename, reorder or
     * remove them; they are only a starting point.
     */
    public const DEFAULTS = [
        ['name' => 'Cutting', 'is_quality_check' => false],
        ['name' => 'Embroidery', 'is_quality_check' => false],
        ['name' => 'Finishing', 'is_quality_check' => false],
        ['name' => 'Quality check', 'is_quality_check' => true],
    ];

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Give a business its starting stages, once.
     */
    public function seedDefaults(Business $business): void
    {
        $this->tenant->runAs($business, function (): void {
            if (ProductionStage::query()->exists()) {
                return;
            }

            foreach (self::DEFAULTS as $index => $stage) {
                ProductionStage::query()->create($stage + ['position' => ($index + 1) * 10]);
            }
        });
    }

    protected function model(): string
    {
        return ProductionStage::class;
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    protected function orderColumn(): string
    {
        return 'position';
    }

    /**
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [
            'batch_stage_entries' => 'production_stage_id',
        ];
    }
}
