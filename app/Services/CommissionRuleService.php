<?php

namespace App\Services;

use App\Models\CommissionRule;
use App\Services\Concerns\CrudService;

/**
 * @extends CrudService<CommissionRule>
 */
class CommissionRuleService extends CrudService
{
    protected function model(): string
    {
        return CommissionRule::class;
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    /**
     * @return array<string, string>
     */
    protected function dependents(): array
    {
        return [
            'representatives' => 'commission_rule_id',
        ];
    }
}
