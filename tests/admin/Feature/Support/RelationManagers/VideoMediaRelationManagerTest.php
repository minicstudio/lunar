<?php

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Lunar\Admin\Events\ModelMediaUpdated;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductMedia;
use Lunar\Admin\Support\RelationManagers\VideoMediaRelationManager;
use Lunar\Base\ProductMediaDefinitions;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Tests\Admin\Feature\Filament\TestCase;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

uses(TestCase::class)
    ->group('support.relation-managers');

beforeEach(function () {
    Storage::fake(config('media-library.disk_name'));
    Event::fake([ModelMediaUpdated::class]);

    $this->asStaff();

    Language::factory()->create(['default' => true]);

    $this->product = Product::factory()->create([
        'attribute_data' => collect(['name' => new TranslatedText(['en' => 'Nyári ruha'])]),
    ]);
});

afterEach(function () {
    Event::assertNotDispatched(ModelMediaUpdated::class);
});

function videoMediaManager(Product $product): Testable
{
    return Livewire::test(VideoMediaRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ManageProductMedia::class,
        'mediaCollection' => 'videos',
    ]);
}

function addVideoTestPrimaryImage(Product $product): Media
{
    return $product->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->withCustomProperties(['name' => 'Photo', 'primary' => true])
        ->toMediaCollection('images');
}

/**
 * Upload a video through the table's create action and return it.
 *
 * @param  array<string, mixed>  $data
 */
function uploadTestVideo(Product $product, array $data = []): Media
{
    videoMediaManager($product)
        ->callTableAction(CreateAction::class, data: [
            'custom_properties.name' => 'Unboxing',
            'video' => videoUpload('clip.mp4'),
            ...$data,
        ])->assertHasNoTableActionErrors();

    return $product->fresh()->videos()->latest('id')->firstOrFail();
}

function videoTestDisk(): Filesystem
{
    return Storage::disk(config('media-library.disk_name'));
}

it('renders for a product', function () {
    $video = uploadTestVideo($this->product);
    $image = addVideoTestPrimaryImage($this->product);

    videoMediaManager($this->product)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$video])
        ->assertCanNotSeeTableRecords([$image]);
});

it('stores an uploaded video under a slugified name with a webp poster and never as primary', function () {
    $image = addVideoTestPrimaryImage($this->product);

    $video = uploadTestVideo($this->product, [
        'custom_properties.name' => 'Árvíztűrő bemutató',
        'video' => videoUpload('IMG_0042.MP4'),
        'poster' => UploadedFile::fake()->image('poster.jpg', 40, 30),
    ]);

    expect($video->collection_name)->toBe('videos')
        ->and($video->file_name)->toBe('arvizturo-bemutato.mp4')
        ->and($video->mime_type)->toBe('video/mp4')
        ->and($video->getCustomProperty('name'))->toBe('Árvíztűrő bemutató')
        ->and($video->getCustomProperty('primary'))->toBeFalse()
        ->and(videoTestDisk()->get($video->getPathRelativeToRoot()))->toBe(file_get_contents(__DIR__.'/../../../Stubs/media/video.mp4'))
        ->and($video->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION))->toBeTrue()
        ->and(videoTestDisk()->mimeType($video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION)))->toBe('image/webp')
        ->and($image->fresh()->getCustomProperty('primary'))->toBeTrue()
        ->and($this->product->fresh()->images->modelKeys())->toBe([$image->id]);

    videoMediaManager($this->product)
        ->assertTableColumnStateSet('poster', $video->getUrl(ProductMediaDefinitions::POSTER_CONVERSION), $video);
});

it('names a video without a name after the product and shows a placeholder without a poster', function () {
    $video = uploadTestVideo($this->product, ['custom_properties.name' => null]);

    expect($video->file_name)->toBe('nyari-ruha.mp4')
        ->and($video->getCustomProperty('name'))->toBe('Nyári ruha')
        ->and($video->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION))->toBeFalse();

    videoMediaManager($this->product)
        ->assertTableColumnStateSet('poster', null, $video);
});

it('keeps video file names unique among the product media', function () {
    uploadTestVideo($this->product);
    $second = uploadTestVideo($this->product, ['video' => videoUpload('other.webm')]);
    $third = uploadTestVideo($this->product);

    expect($second->file_name)->toBe('unboxing.webm')
        ->and($third->file_name)->toBe('unboxing-2.mp4');
});

it('does not make the first media of a product primary when it is a video', function () {
    $variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);

    $video = uploadTestVideo($this->product);

    expect($video->getCustomProperty('primary'))->toBeFalse()
        ->and($this->product->fresh()->thumbnail)->toBeNull()
        ->and($variant->fresh()->getThumbnail())->toBeNull();
});

it('stores nothing for an invalid video or poster', function (array $data, string $field) {
    videoMediaManager($this->product)
        ->callTableAction(CreateAction::class, data: [
            'custom_properties.name' => 'Unboxing',
            'video' => videoUpload('clip.mp4'),
            ...$data,
        ])->assertHasTableActionErrors([$field]);

    expect(Media::count())->toBe(0)
        ->and(videoTestDisk()->allFiles())->toBe([]);
})->with([
    'text file named .mp4' => fn () => [['video' => videoUpload('clip.mp4', 'not a video')], 'video'],
    'image as video' => fn () => [['video' => videoUpload('clip.mp4', UploadedFile::fake()->image('photo.jpg')->get())], 'video'],
    'mov file' => fn () => [['video' => videoUpload('clip.mov', file_get_contents(__DIR__.'/../../../Stubs/media/video.mp4'))], 'video'],
    'double extension' => fn () => [['video' => videoUpload('clip.php.mp4')], 'video'],
    'invalid poster' => fn () => [['poster' => UploadedFile::fake()->create('poster.jpg', 10, 'image/jpeg')], 'poster'],
    'poster of another type' => fn () => [['poster' => UploadedFile::fake()->create('poster.gif', 10, 'image/gif')], 'poster'],
]);

it('rejects a video above the configured maximum size', function () {
    config()->set('lunar.media.videos.max_file_size', 20480);

    videoMediaManager($this->product)
        ->callTableAction(CreateAction::class, data: [
            'video' => UploadedFile::fake()->create('clip.mp4', 30720, 'video/mp4'),
        ])->assertHasTableActionErrors(['video']);

    expect(Media::count())->toBe(0);
});

it('replaces the poster of a video and deletes the old poster file', function () {
    $image = addVideoTestPrimaryImage($this->product);
    $video = uploadTestVideo($this->product, ['poster' => UploadedFile::fake()->image('poster.jpg', 40, 30)]);
    $posterPath = $video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION);
    $oldPoster = videoTestDisk()->get($posterPath);

    videoMediaManager($this->product)
        ->mountTableAction(EditAction::class, $video)
        ->setTableActionData(['poster' => UploadedFile::fake()->image('new.png', 80, 60)])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $video->refresh();

    expect($video->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION))->toBeTrue()
        ->and(videoTestDisk()->allFiles(dirname($posterPath)))->toBe([$posterPath])
        ->and(videoTestDisk()->mimeType($posterPath))->toBe('image/webp')
        ->and(getimagesizefromstring(videoTestDisk()->get($posterPath))[0])->toBe(80)
        ->and(videoTestDisk()->get($posterPath))->not->toBe($oldPoster)
        ->and($image->fresh()->getCustomProperty('primary'))->toBeTrue();
});

it('removes the poster of a video', function () {
    $video = uploadTestVideo($this->product, ['poster' => UploadedFile::fake()->image('poster.jpg')]);
    $posterPath = $video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION);

    videoMediaManager($this->product)
        ->mountTableAction(EditAction::class, $video)
        ->setTableActionData(['poster' => null])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($video->refresh()->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION))->toBeFalse()
        ->and(videoTestDisk()->exists($posterPath))->toBeFalse()
        ->and(videoTestDisk()->exists($video->getPathRelativeToRoot()))->toBeTrue();
});

it('keeps the poster of a video saved without changing it', function () {
    $video = uploadTestVideo($this->product, ['poster' => UploadedFile::fake()->image('poster.jpg')]);
    $posterPath = $video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION);
    $poster = videoTestDisk()->get($posterPath);

    videoMediaManager($this->product)
        ->mountTableAction(EditAction::class, $video)
        ->setTableActionData(['custom_properties' => ['name' => 'Új név']])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($video->refresh()->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION))->toBeTrue()
        ->and(videoTestDisk()->get($posterPath))->toBe($poster);
});

it('shows the current poster in the poster field of a video', function () {
    $withPoster = uploadTestVideo($this->product, ['poster' => UploadedFile::fake()->image('poster.jpg')]);
    $withoutPoster = uploadTestVideo($this->product);

    $manager = videoMediaManager($this->product)
        ->mountTableAction(EditAction::class, $withPoster)
        ->assertTableActionDataSet(['poster' => $withPoster->uuid])
        ->assertFormFieldIsHidden('video');

    $posterField = $manager->instance()->{$manager->instance()->getMountedActionSchemaName()}
        ->getFlatComponents(withHidden: true)['poster'];

    expect(array_values($posterField->getUploadedFiles()))->toBe([[
        'name' => 'unboxing-poster.webp',
        'size' => videoTestDisk()->size($withPoster->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION)),
        'type' => 'image/webp',
        'url' => $withPoster->getUrl(ProductMediaDefinitions::POSTER_CONVERSION),
    ]]);

    videoMediaManager($this->product)
        ->mountTableAction(EditAction::class, $withoutPoster)
        ->assertTableActionDataSet(['poster' => null]);
});

it('renames a video without changing its file', function () {
    $video = uploadTestVideo($this->product);

    videoMediaManager($this->product)
        ->mountTableAction(EditAction::class, $video)
        ->setTableActionData(['custom_properties' => ['name' => 'Új név']])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $video->refresh();

    expect($video->getCustomProperty('name'))->toBe('Új név')
        ->and($video->getCustomProperty('primary'))->toBeFalse()
        ->and($video->file_name)->toBe('unboxing.mp4');
});

it('reorders the product videos', function () {
    $first = uploadTestVideo($this->product);
    $second = uploadTestVideo($this->product);

    videoMediaManager($this->product)
        ->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($this->product->fresh()->videos->sortBy('order_column')->values()->modelKeys())
        ->toBe([$second->id, $first->id]);
});

it('deletes a video with its poster file and variant links', function () {
    $image = addVideoTestPrimaryImage($this->product);
    $variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);
    $video = uploadTestVideo($this->product, ['poster' => UploadedFile::fake()->image('poster.jpg')]);
    $variant->videos()->attach($video->id, ['position' => 0, 'primary' => false]);
    $paths = [$video->getPathRelativeToRoot(), $video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION)];

    videoMediaManager($this->product)
        ->callTableAction(DeleteAction::class, $video);

    expect(Media::find($video->id))->toBeNull()
        ->and(videoTestDisk()->exists($paths[0]))->toBeFalse()
        ->and(videoTestDisk()->exists($paths[1]))->toBeFalse()
        ->and($variant->fresh()->videos)->toBeEmpty()
        ->and($image->fresh()->getCustomProperty('primary'))->toBeTrue();
});
