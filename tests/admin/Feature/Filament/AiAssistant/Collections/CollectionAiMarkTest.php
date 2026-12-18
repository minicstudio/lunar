<?php

use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();
    $this->group = CollectionGroup::query()->sole();
});

/**
 * A collection created as the admin tree's create root collection action creates it.
 */
function aiMarkTestCollection(CollectionGroup $group, string $name): Collection
{
    return Collection::create([
        'collection_group_id' => $group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text($name), 'ro' => new Text($name)])],
    ]);
}

it('leaves collections created in the admin unmarked', function () {
    expect(aiMarkTestCollection($this->group, 'Men')->refresh()->created_by_ai)->toBeFalse();
});

it('stores the mark as a boolean', function () {
    $collection = aiMarkTestCollection($this->group, 'Men');
    $collection->created_by_ai = true;
    $collection->save();

    expect($collection->refresh()->created_by_ai)->toBeTrue()
        ->and(Collection::query()->whereKey($collection->id)->value('created_by_ai'))->toBeIn([1, true]);
});

it('keeps the mark when the collection is moved in the tree', function () {
    $parent = aiMarkTestCollection($this->group, 'Men');
    $marked = aiMarkTestCollection($this->group, 'Shirts');
    $marked->created_by_ai = true;
    $marked->save();

    $parent->appendNode($marked);
    $appended = $marked->refresh();

    expect($appended->parent_id)->toBe($parent->id)
        ->and($appended->created_by_ai)->toBeTrue();

    $appended->makeRoot()->save();

    expect($appended->refresh()->created_by_ai)->toBeTrue()
        ->and($appended->isRoot())->toBeTrue()
        ->and($parent->refresh()->created_by_ai)->toBeFalse();
});
