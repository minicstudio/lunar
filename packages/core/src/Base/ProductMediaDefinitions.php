<?php

namespace Lunar\Base;

use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Product media: the standard image collection plus a video collection (`lunar.media.videos.collection`).
 */
class ProductMediaDefinitions extends StandardMediaDefinitions
{
    /**
     * Name of the conversion holding a video's uploaded poster image.
     */
    public const POSTER_CONVERSION = 'poster';

    public function registerMediaConversions(HasMedia $model, ?Media $media = null): void
    {
        if ($media?->collection_name === config('lunar.media.videos.collection')) {
            return;
        }

        parent::registerMediaConversions($model, $media);
    }

    public function registerMediaCollections(HasMedia $model): void
    {
        parent::registerMediaCollections($model);

        $model->addMediaCollection(config('lunar.media.videos.collection'))
            ->acceptsMimeTypes(config('lunar.media.videos.accepted_file_types', []))
            ->registerMediaConversions(function () use ($model): void {
                $model->addMediaConversion(self::POSTER_CONVERSION)->format('webp');
            });
    }

    public function getMediaCollectionTitles(): array
    {
        return [
            ...parent::getMediaCollectionTitles(),
            config('lunar.media.videos.collection') => __('lunar::base.product-media-definitions.collection-titles.videos'),
        ];
    }

    public function getMediaCollectionDescriptions(): array
    {
        return [
            ...parent::getMediaCollectionDescriptions(),
            config('lunar.media.videos.collection') => __('lunar::base.product-media-definitions.collection-descriptions.videos', [
                'formats' => Str::upper(implode(', ', config('lunar.media.videos.allowed_file_extensions', []))),
                'size' => Number::fileSize(config('lunar.media.videos.max_file_size') * 1024, maxPrecision: 1),
            ]),
        ];
    }
}
