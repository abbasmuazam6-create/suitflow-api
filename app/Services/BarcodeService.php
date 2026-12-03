<?php

namespace App\Services;

use App\Models\BusinessCounter;
use Illuminate\Support\Facades\DB;

/**
 * Hands out the next number of a per-business sequence, and barcodes built
 * from it. Barcodes are unique inside a business (see stock_items).
 */
class BarcodeService
{
    public const PREFIX = 'SF';

    public function next(): string
    {
        return self::PREFIX.str_pad((string) $this->nextValue('barcode'), 6, '0', STR_PAD_LEFT);
    }

    /**
     * The next number of a named sequence for the current business.
     */
    public function nextValue(string $key): int
    {
        return DB::transaction(function () use ($key): int {
            $counter = BusinessCounter::query()->where('key', $key)->lockForUpdate()->first()
                ?? BusinessCounter::query()->create(['key' => $key, 'value' => 0]);

            $counter->value = $counter->value + 1;
            $counter->save();

            return $counter->value;
        });
    }
}
