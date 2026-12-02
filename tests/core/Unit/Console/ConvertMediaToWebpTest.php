<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Lunar\Console\Commands\ConvertMediaToWebp;
use Lunar\Jobs\Media\ConvertMediaToWebp as ConvertMediaToWebpJob;
use Lunar\Models\Product;
use Lunar\Tests\Core\TestCase;

uses(TestCase::class);

uses(RefreshDatabase::class);

it('registers the convert webp command', function () {
    expect(collect(Artisan::all())->keys())->toContain('lunar:media:convert-webp');
});

it('dispatches a job per media item', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $media = $product->addMedia(UploadedFile::fake()->image('avatar.jpg'))
        ->toMediaCollection(config('lunar.media.collection'));

    $this->artisan(ConvertMediaToWebp::class, [
        '--ids' => [$media->id],
    ])->assertSuccessful();

    Bus::assertDispatched(ConvertMediaToWebpJob::class, function (ConvertMediaToWebpJob $job) use ($media) {
        return $job->media->is($media)
            && $job->onlyMissing === false
            && $job->onlyConversions === [];
    });
});

it('passes the requested conversions to the job', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $media = $product->addMedia(UploadedFile::fake()->image('avatar.jpg'))
        ->toMediaCollection(config('lunar.media.collection'));

    $this->artisan(ConvertMediaToWebp::class, [
        '--ids' => [$media->id],
        '--conversions' => ['small'],
    ])->assertSuccessful();

    Bus::assertDispatched(ConvertMediaToWebpJob::class, function (ConvertMediaToWebpJob $job) {
        return $job->onlyConversions === ['small'];
    });
});

it('does not dispatch jobs for media belonging to a soft deleted product', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $media = $product->addMedia(UploadedFile::fake()->image('avatar.jpg'))
        ->toMediaCollection(config('lunar.media.collection'));

    $product->delete();

    expect($product->fresh()->trashed())->toBeTrue();

    $this->artisan(ConvertMediaToWebp::class, [
        '--ids' => [$media->id],
    ])->assertSuccessful();

    Bus::assertNotDispatched(ConvertMediaToWebpJob::class);
});

it('does not dispatch jobs for media whose model no longer exists', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $media = $product->addMedia(UploadedFile::fake()->image('avatar.jpg'))
        ->toMediaCollection(config('lunar.media.collection'));

    $product->forceDelete();

    $this->artisan(ConvertMediaToWebp::class, [
        '--ids' => [$media->id],
    ])->assertSuccessful();

    Bus::assertNotDispatched(ConvertMediaToWebpJob::class);
});

it('does not dispatch jobs for media already converted to webp', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $media = $product->addMedia(UploadedFile::fake()->image('avatar.webp'))
        ->toMediaCollection(config('lunar.media.collection'));

    expect($media->mime_type)->toBe('image/webp');

    $this->artisan(ConvertMediaToWebp::class, [
        '--ids' => [$media->id],
    ])->assertSuccessful();

    Bus::assertNotDispatched(ConvertMediaToWebpJob::class);
});

it('does not dispatch jobs for product videos', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $image = $product->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->toMediaCollection(config('lunar.media.collection'));
    $video = $product->addMedia(videoUpload('clip.mp4'))
        ->toMediaCollection(config('lunar.media.videos.collection'));

    $this->artisan(ConvertMediaToWebp::class)->assertSuccessful();

    Bus::assertDispatchedTimes(ConvertMediaToWebpJob::class, 1);
    Bus::assertDispatched(ConvertMediaToWebpJob::class, fn (ConvertMediaToWebpJob $job) => $job->media->is($image));
    expect($video->fresh()->only(['file_name', 'mime_type']))->toBe(['file_name' => 'clip.mp4', 'mime_type' => 'video/mp4']);
});

it('does not dispatch jobs when mime_type is webp even if file_name is not', function () {
    Bus::fake([ConvertMediaToWebpJob::class]);

    $product = Product::factory()->create();
    $media = $product->addMedia(UploadedFile::fake()->image('avatar.jpg'))
        ->toMediaCollection(config('lunar.media.collection'));

    $media->update([
        'mime_type' => 'image/webp',
    ]);

    $this->artisan(ConvertMediaToWebp::class, [
        '--ids' => [$media->id],
    ])->assertSuccessful();

    Bus::assertNotDispatched(ConvertMediaToWebpJob::class);
});
