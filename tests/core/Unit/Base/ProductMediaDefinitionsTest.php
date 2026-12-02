<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Lunar\Base\ProductMediaDefinitions;
use Lunar\Models\Product;
use Lunar\Tests\Core\TestCase;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\Conversions\ConversionCollection;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

uses(TestCase::class);

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(config('media-library.disk_name'));
});

/**
 * Names of the conversions Spatie applies to the media item's collection.
 *
 * @return list<string>
 */
function productMediaConversionNames(Media $media): array
{
    return ConversionCollection::createForMedia($media)
        ->getConversions($media->collection_name)
        ->map(fn (Conversion $conversion): string => $conversion->getName())
        ->values()
        ->all();
}

it('is the product media definition', function () {
    expect(config('lunar.media.definitions.product'))->toBe(ProductMediaDefinitions::class);
});

it('registers the image and video collections for products', function () {
    $product = Product::factory()->create();

    expect(collect($product->getRegisteredMediaCollections())->pluck('name')->all())
        ->toBe(['images', 'videos']);
});

it('gives a video only the poster conversion, stored as webp and not generated on upload', function () {
    $product = Product::factory()->create();

    $video = $product->addMedia(videoUpload('clip.mp4'))
        ->toMediaCollection('videos');

    expect($video->mime_type)->toBe('video/mp4')
        ->and(productMediaConversionNames($video))->toBe([ProductMediaDefinitions::POSTER_CONVERSION])
        ->and($video->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION))->toBeFalse()
        ->and($video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION))->toEndWith('/conversions/clip-poster.webp');
});

it('keeps the image conversions', function () {
    $product = Product::factory()->create();

    $image = $product->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->toMediaCollection('images');

    expect(productMediaConversionNames($image))->toEqualCanonicalizing(['zoom', 'large', 'medium', 'small']);
});

it('accepts only video files in the video collection', function () {
    $product = Product::factory()->create();

    $product->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->toMediaCollection('videos');
})->throws(FileUnacceptableForCollection::class);

it('accepts webm videos', function () {
    $product = Product::factory()->create();

    $video = $product->addMedia(videoUpload('clip.webm'))
        ->toMediaCollection('videos');

    expect($video->mime_type)->toBe('video/webm');
});

it('describes the video collection with the limits shipped in the media config', function () {
    expect((new ProductMediaDefinitions)->getMediaCollectionDescriptions()['videos'])
        ->toContain('MP4, WEBM')
        ->toContain('50 MB');
});

it('describes the video collection with the configured limits', function () {
    config()->set('lunar.media.videos.max_file_size', 20480);
    config()->set('lunar.media.videos.allowed_file_extensions', ['mp4']);

    expect((new ProductMediaDefinitions)->getMediaCollectionDescriptions()['videos'])
        ->toContain('MP4')
        ->not->toContain('WEBM')
        ->toContain('20 MB');
});

it('accepts only the configured video types', function () {
    config()->set('lunar.media.videos.accepted_file_types', ['video/mp4']);

    $product = Product::factory()->create();

    $product->addMedia(videoUpload('clip.webm'))
        ->toMediaCollection('videos');
})->throws(FileUnacceptableForCollection::class);

it('uses the configured video collection name', function () {
    config()->set('lunar.media.videos.collection', 'product_videos');

    $product = Product::factory()->create();

    $video = $product->addMedia(videoUpload('clip.mp4'))
        ->toMediaCollection('product_videos');

    expect(collect($product->getRegisteredMediaCollections())->pluck('name')->all())->toBe(['images', 'product_videos'])
        ->and(productMediaConversionNames($video))->toBe([ProductMediaDefinitions::POSTER_CONVERSION])
        ->and($product->videos()->pluck('id')->all())->toBe([$video->id])
        ->and((new ProductMediaDefinitions)->getMediaCollectionTitles())->toBe(['images' => 'Images', 'product_videos' => 'Videos']);
});

it('titles the video collection', function () {
    expect((new ProductMediaDefinitions)->getMediaCollectionTitles())
        ->toBe(['images' => 'Images', 'videos' => 'Videos']);
});
