<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'expense_date' => $this->expense_date?->toDateString(),
            'category' => $this->category,
            'amount' => $this->amount,
            'description' => $this->description,
            'representative_id' => $this->representative_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
