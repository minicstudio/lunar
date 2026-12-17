<?php

namespace Lunar\Content\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Lunar\Base\Traits\HasMedia;
use Lunar\Base\Traits\HasTranslations;
use Lunar\Models\Language;
use Spatie\MediaLibrary\HasMedia as SpatieHasMedia;
use Tiptap\Editor;

/**
 * @property int $id
 * @property string $type
 * @property ?string $key
 * @property ?array $data
 * @property bool $is_active
 * @property int $sort_order
 * @property ?int $channel_id
 * @property ?Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property bool $created_by_ai
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class ContentBlock extends Model implements SpatieHasMedia
{
    use HasMedia;
    use HasTranslations;

    protected $fillable = [
        'type',
        'key',
        'data',
        'is_active',
        'sort_order',
        'channel_id',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'data' => 'array',
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'created_by_ai' => 'boolean',
    ];

    /**
     * Scope to filter by type.
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to filter by key.
     */
    public function scopeForKey(Builder $query, string $key): Builder
    {
        return $query->where('key', $key);
    }

    /**
     * Scope to only active records, respecting optional schedule.
     */
    public function scopeActive(Builder $query): Builder
    {
        $now = Carbon::now();

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }

    /**
     * Scope to order by sort_order ascending.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Translate a locale-keyed value nested in the `data` JSON column.
     *
     * `HasTranslations::translate()` reads a model column; translatable copy
     * lives under keys inside `data` (including dotted paths like `address.street`).
     */
    public function translateData(string $key, ?string $locale = null): ?string
    {
        $instance = $this->newInstance();
        $instance->setRawAttributes([
            'value' => Arr::get($this->data ?? [], $key),
        ]);

        $translated = $instance->translate('value', $locale);

        if (is_array($translated)) {
            $translated = (new Editor)->setContent($translated)->getHTML();
        }

        return filled($translated) ? (string) $translated : null;
    }

    /**
     * Convert legacy plain-string data fields into locale maps for admin forms.
     *
     * Keys may be dotted paths (e.g. `address.street`) for nested JSON.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function wrapPlainStringsAsTranslations(array $data, array $keys): array
    {
        $locale = Language::getDefault()?->code ?? app()->getLocale();

        foreach ($keys as $key) {
            $value = Arr::get($data, $key);

            if (is_string($value)) {
                Arr::set($data, $key, [$locale => $value]);
            }
        }

        return $data;
    }

    /**
     * Resolve the storefront URL for the hero image.
     */
    public function heroImageUrl(?string $conversion = null): ?string
    {
        $media = $this->getFirstMedia('heroes');

        if (! $media) {
            return null;
        }

        if ($conversion && $media->hasGeneratedConversion($conversion)) {
            return $media->getUrl($conversion);
        }

        if (! $conversion && $media->hasGeneratedConversion('large')) {
            return $media->getUrl('large');
        }

        return $media->getUrl();
    }
}
