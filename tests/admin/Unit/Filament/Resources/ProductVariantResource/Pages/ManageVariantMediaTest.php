<?php

use Awcodes\Shout\Components\Shout;
use Filament\Forms\Components\Select;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Lunar\Admin\Events\ModelMediaUpdated;
use Lunar\Admin\Filament\Resources\ProductVariantResource\Pages\ManageVariantMedia;
use Lunar\Admin\Filament\Resources\ProductVariantResource\RelationManagers\VariantVideosRelationManager;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Tests\Admin\Unit\Filament\TestCase;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

uses(TestCase::class)
    ->group('resource.product-variant');

beforeEach(function () {
    Storage::fake(config('media-library.disk_name'));
    Event::fake([ModelMediaUpdated::class]);

    $this->asStaff();

    Language::factory()->create(['default' => true]);

    $this->product = Product::factory()->create();
    $this->variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);
});

afterEach(function () {
    Event::assertNotDispatched(ModelMediaUpdated::class);
});

function addVariantMediaTestImage(Product $product, string $name): Media
{
    return $product->addMedia(UploadedFile::fake()->image($name.'.jpg'))
        ->withCustomProperties(['name' => $name])
        ->toMediaCollection('images');
}

function addVariantMediaTestVideo(Product $product, string $name): Media
{
    return $product->addMedia(videoUpload($name.'.mp4'))
        ->withCustomProperties(['name' => $name, 'primary' => false])
        ->toMediaCollection('videos');
}

function variantVideosManager(ProductVariant $variant): Testable
{
    return Livewire::test(VariantVideosRelationManager::class, [
        'ownerRecord' => $variant,
        'pageClass' => ManageVariantMedia::class,
    ]);
}

/**
 * Keys of the attach form's Select options, as strings.
 *
 * @return list<string>
 */
function attachOptionKeys(Select $field): array
{
    return array_map(strval(...), array_keys($field->getOptions()));
}

it('renders the variant videos table below the images', function () {
    $video = addVariantMediaTestVideo($this->product, 'video');
    $image = addVariantMediaTestImage($this->product, 'image');
    $this->variant->videos()->attach($video->id, ['position' => 0, 'primary' => false]);
    $this->variant->images()->attach($image->id, ['position' => 0, 'primary' => true]);

    $page = Livewire::test(ManageVariantMedia::class, ['record' => $this->variant->getRouteKey()])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$image])
        ->assertCanNotSeeTableRecords([$video])
        ->assertSeeLivewire(VariantVideosRelationManager::class);

    expect($page->instance()->getRelationManagers())->toBe([VariantVideosRelationManager::class]);

    variantVideosManager($this->variant)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$video])
        ->assertCanNotSeeTableRecords([$image]);
});

it('offers only the unattached product images in the image attach form', function () {
    $attached = addVariantMediaTestImage($this->product, 'attached');
    $free = addVariantMediaTestImage($this->product, 'free');
    addVariantMediaTestVideo($this->product, 'video');
    $this->variant->images()->attach($attached->id, ['position' => 0, 'primary' => true]);

    Livewire::test(ManageVariantMedia::class, ['record' => $this->variant->getRouteKey()])
        ->mountTableAction('attach')
        ->assertFormFieldExists('media_id', fn (Select $field): bool => attachOptionKeys($field) === [(string) $free->id])
        ->assertFormFieldIsEnabled('media_id')
        ->assertFormFieldIsVisible('primary');
});

it('reports no images left when only videos are not attached', function () {
    $attached = addVariantMediaTestImage($this->product, 'attached');
    addVariantMediaTestVideo($this->product, 'video');
    $this->variant->images()->attach($attached->id, ['position' => 0, 'primary' => true]);

    Livewire::test(ManageVariantMedia::class, ['record' => $this->variant->getRouteKey()])
        ->mountTableAction('attach')
        ->assertFormFieldExists('media_id', fn (Select $field): bool => attachOptionKeys($field) === [])
        ->assertFormFieldIsDisabled('media_id')
        ->assertFormFieldIsHidden('primary');
});

it('attaches videos after the previously attached ones and never as primary', function () {
    $first = addVariantMediaTestVideo($this->product, 'first');
    $second = addVariantMediaTestVideo($this->product, 'second');
    $image = addVariantMediaTestImage($this->product, 'image');

    variantVideosManager($this->variant)
        ->mountTableAction('attach')
        ->assertFormFieldExists('media_id', fn (Select $field): bool => attachOptionKeys($field) === [(string) $first->id, (string) $second->id])
        ->setTableActionData(['media_id' => $second->id])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    variantVideosManager($this->variant)
        ->callTableAction('attach', data: ['media_id' => $first->id])
        ->assertHasNoTableActionErrors()
        ->assertCanSeeTableRecords([$second, $first], inOrder: true);

    $videos = $this->variant->fresh()->videos;

    expect($videos->modelKeys())->toBe([$second->id, $first->id])
        ->and($videos->pluck('pivot.position')->all())->toBe([0, 1])
        ->and($videos->pluck('pivot.primary')->all())->toBe([false, false])
        ->and($this->variant->fresh()->images)->toBeEmpty()
        ->and($this->variant->fresh()->getThumbnail()?->getKey())->toBe($image->id);
});

it('attaches the same video to several variants', function () {
    $video = addVariantMediaTestVideo($this->product, 'video');
    $otherVariant = ProductVariant::factory()->create(['product_id' => $this->product->id]);

    variantVideosManager($this->variant)
        ->callTableAction('attach', data: ['media_id' => $video->id])
        ->assertHasNoTableActionErrors();

    variantVideosManager($otherVariant)
        ->callTableAction('attach', data: ['media_id' => $video->id])
        ->assertHasNoTableActionErrors();

    expect($this->variant->fresh()->videos->modelKeys())->toBe([$video->id])
        ->and($otherVariant->fresh()->videos->modelKeys())->toBe([$video->id])
        ->and($this->variant->fresh()->generalVideos())->toBeEmpty();
});

it('says no videos are left when every product video is attached', function () {
    $video = addVariantMediaTestVideo($this->product, 'video');
    addVariantMediaTestImage($this->product, 'image');
    $this->variant->videos()->attach($video->id, ['position' => 0, 'primary' => false]);

    variantVideosManager($this->variant)
        ->mountTableAction('attach')
        ->assertSchemaComponentVisible('no_videos_available')
        ->assertSchemaComponentExists(
            'no_videos_available',
            checkComponentUsing: fn (Shout $shout): bool => $shout->getContent() === __('lunarpanel::relationmanagers.videos.all_videos_attached'),
        )
        ->assertFormFieldExists('media_id', fn (Select $field): bool => attachOptionKeys($field) === [])
        ->assertFormFieldIsDisabled('media_id')
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['media_id']);

    expect($this->variant->fresh()->videos->modelKeys())->toBe([$video->id]);
});

it('detaches a video from the variant and keeps it on the product', function () {
    $video = addVariantMediaTestVideo($this->product, 'video');
    $this->variant->videos()->attach($video->id, ['position' => 0, 'primary' => false]);

    variantVideosManager($this->variant)
        ->callTableAction('detach', $video);

    expect($this->variant->fresh()->videos)->toBeEmpty()
        ->and($this->product->fresh()->videos->modelKeys())->toBe([$video->id]);
});

it('reorders the variant videos', function () {
    $first = addVariantMediaTestVideo($this->product, 'first');
    $second = addVariantMediaTestVideo($this->product, 'second');
    $this->variant->videos()->attach([
        $first->id => ['position' => 0, 'primary' => false],
        $second->id => ['position' => 1, 'primary' => false],
    ]);

    variantVideosManager($this->variant)
        ->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($this->variant->fresh()->videos->modelKeys())->toBe([$second->id, $first->id]);
});

it('keeps the attached image as the display image of a variant that also has a video', function () {
    $video = addVariantMediaTestVideo($this->product, 'video');
    $image = addVariantMediaTestImage($this->product, 'image');
    addVariantMediaTestImage($this->product, 'general');

    variantVideosManager($this->variant)
        ->callTableAction('attach', data: ['media_id' => $video->id])
        ->assertHasNoTableActionErrors();

    Livewire::test(ManageVariantMedia::class, ['record' => $this->variant->getRouteKey()])
        ->callTableAction('attach', data: ['media_id' => $image->id])
        ->assertHasNoTableActionErrors();

    $variant = $this->variant->fresh();

    expect($variant->images->modelKeys())->toBe([$image->id])
        ->and($variant->images->first()->pivot->primary)->toBeTrue()
        ->and($variant->getThumbnail()?->getKey())->toBe($image->id);
});
