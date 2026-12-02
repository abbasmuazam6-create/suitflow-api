<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use App\Support\Features;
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
        return $this->featureEnabled(Features::MANUFACTURING);
    }

    public function setManufacturingEnabled(bool $enabled): void
    {
        $this->setFeature(Features::MANUFACTURING, $enabled);
    }

    /**
     * Is an option (see App\Support\Features) on for this business? Every
     * option is on unless the super admin turned it off.
     */
    public function featureEnabled(string $key): bool
    {
        if ($key === Features::MANUFACTURING) {
            // Stored under its original key, kept for existing businesses.
            return (bool) ($this->settings['manufacturing_enabled'] ?? true);
        }

        return (bool) ($this->settings['features'][$key] ?? true);
    }

    public function setFeature(string $key, bool $enabled): void
    {
        $settings = $this->settings ?? [];

        if ($key === Features::MANUFACTURING) {
            $settings['manufacturing_enabled'] = $enabled;
        } else {
            $settings['features'][$key] = $enabled;
        }

        $this->settings = $settings;
    }

    /**
     * Every option with its current state.
     *
     * @return array<string, bool>
     */
    public function features(): array
    {
        $all = [];

        foreach (Features::keys() as $key) {
            $all[$key] = $this->featureEnabled($key);
        }

        return $all;
    }
}
