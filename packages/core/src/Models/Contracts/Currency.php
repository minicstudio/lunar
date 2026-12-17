<?php

namespace Lunar\Models\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property float $exchange_rate
 * @property int $decimal_places
 * @property bool $enabled
 * @property bool $default
 */
interface Currency
{
    public function scopeEnabled(Builder $query, $enabled = true): Builder;

    /**
     * Return the prices relationship
     */
    public function prices(): HasMany;

    /**
     * Returns the amount we need to multiply or divide the price
     * for the cents/pence.
     */
    public function getFactorAttribute(): string;
}
