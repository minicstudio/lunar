<?php

use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\CollectionResource;
use Lunar\Admin\Filament\Resources\CollectionResource\Pages\EditCollection;
use Lunar\FieldTypes\Toggle;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();
});

it('sets up the collection name and rich text description attributes', function () {
    $attributes = Attribute::query()->where('attribute_type', 'collection')->orderBy('id')->get();

    expect($attributes->pluck('handle')->all())->toBe(['name', 'description'])
        ->and($attributes->pluck('type')->unique()->all())->toBe([TranslatedText::class])
        ->and($attributes->firstWhere('handle', 'description')->configuration->get('richtext'))->toBeTrue();
});

it('adds lunar-frontend\'s collection attributes, which the edit page shows in their order', function () {
    $this->setUpLunarFrontendCollectionAttributes();
    $this->asStaff(admin: true);

    $attributes = Attribute::query()->where('attribute_type', 'collection')->orderBy('id')->get()->keyBy('handle');
    $collection = Collection::factory()->create(['collection_group_id' => CollectionGroup::query()->sole()->id]);

    expect($attributes->filter->required->keys()->all())->toBe(['name', 'heading', 'collection-meta-title', 'collection-meta-description', 'collection-meta-keywords'])
        ->and($attributes['collection-meta-title']->validation_rules)->toBe('min:30|max:60')
        ->and($attributes['collection-meta-description']->validation_rules)->toBe('min:120|max:155')
        ->and($attributes['fixed-url']->type)->toBe(Toggle::class);

    Livewire::test(EditCollection::class, ['record' => $collection->getRouteKey()])
        ->assertSeeHtmlInOrder(collect(['name', 'heading', 'description', 'collection-meta-title', 'collection-meta-description', 'collection-meta-keywords', 'fixed-url'])
            ->map(fn (string $handle): string => "data.attribute_data.{$handle}")
            ->all());
});

it('resolves the admin edit URL of a collection', function () {
    $collection = Collection::factory()->create(['collection_group_id' => CollectionGroup::query()->sole()->id]);

    expect(CollectionResource::getUrl('edit', ['record' => $collection], panel: 'lunar'))
        ->toEndWith("/collections/{$collection->id}/edit");
});

it('gives collection staff the permission and others not', function () {
    expect($this->makeCollectionStaff()->hasPermissionTo('catalog:manage-collections'))->toBeTrue()
        ->and($this->makeCollectionStaff(canManageCollections: false)->hasPermissionTo('catalog:manage-collections'))->toBeFalse();
});
