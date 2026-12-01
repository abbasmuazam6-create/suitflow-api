<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A tenant. Everything else in the system belongs to exactly one business.
 * Not tenant-scoped itself.
 */
#[Fillable(['name', 'slug', 'phone', 'address', 'status', 'settings'])]
class Business extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
            'settings' => 'array',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === BusinessStatus::Active;
    }

    /**
     * Manufacturing (fabric, cutting, embroidery, finishing) can be switched
     * off for businesses that only trade. On unless the settings say otherwise.
     */
    public function manufacturingEnabled(): bool
    {
        return (bool) ($this->settings['manufacturing_enabled'] ?? true);
    }

    public function setManufacturingEnabled(bool $enabled): void
    {
        $settings = $this->settings ?? [];
        $settings['manufacturing_enabled'] = $enabled;

        $this->settings = $settings;
    }
}
