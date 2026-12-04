<?php

use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\RelationManagers\RelationManagerConfiguration;
use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductMedia;
use Lunar\Admin\Support\RelationManagers\MediaRelationManager;
use Lunar\Admin\Support\RelationManagers\VideoMediaRelationManager;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Tests\Admin\Unit\Filament\TestCase;

uses(TestCase::class)
    ->group('resource.product');

it('can return configured relation managers', function (string $videoCollection) {
    config()->set('lunar.media.videos.collection', $videoCollection);

    CustomerGroup::factory()->create([
        'default' => true,
    ]);

    Language::factory()->create([
        'default' => true,
    ]);

    $product = Product::factory()->create();

    $this->asStaff(admin: true);

    $component = Livewire::test(ManageProductMedia::class, [
        'record' => $product->id,
        'pageClass' => 'productMediaRelationManager',
    ])->assertSuccessful();

    $managers = $component->instance()->getRelationManagers();

    expect($managers[0])->toBeInstanceOf(RelationGroup::class);

    expect(collect($managers[0]->getManagers())->map(fn (RelationManagerConfiguration $manager): array => [
        $manager->relationManager,
        $manager->getProperties()['mediaCollection'],
    ])->all())->toBe([
        [MediaRelationManager::class, 'images'],
        [VideoMediaRelationManager::class, $videoCollection],
    ]);
})->with(['videos', 'product_videos']);
