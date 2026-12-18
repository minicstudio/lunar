<?php

use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\CollectionGroupResource\Widgets\CollectionTreeView;
use Lunar\Admin\Filament\Resources\CollectionResource\Pages\EditCollection;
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
 * A root collection of the group, marked as created by the AI assistant when asked.
 */
function aiBadgeTestCollection(CollectionGroup $group, string $name, bool $createdByAi): Collection
{
    return Collection::create([
        'collection_group_id' => $group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text($name), 'ro' => new Text($name)])],
        'created_by_ai' => $createdByAi,
    ]);
}

it('shows the AI badge next to a marked root collection in the group tree, and not next to an unmarked one', function () {
    aiBadgeTestCollection($this->group, 'Gifts', createdByAi: true);
    aiBadgeTestCollection($this->group, 'Clearance', createdByAi: false);

    $html = Livewire::test(CollectionTreeView::class, ['record' => $this->group])
        ->assertSeeInOrder(['Gifts', 'Created by the AI assistant', 'Clearance'])
        ->html();

    expect(substr_count($html, 'Created by the AI assistant'))->toBe(1);
});

it('shows the AI badge next to a marked subcollection once its parent is expanded', function () {
    $parent = aiBadgeTestCollection($this->group, 'Men', createdByAi: false);
    $parent->appendNode(aiBadgeTestCollection($this->group, 'Shirts', createdByAi: true));

    $html = Livewire::test(CollectionTreeView::class, ['record' => $this->group])
        ->assertDontSee('Created by the AI assistant')
        ->call('toggleChildren', $parent->id)
        ->assertSeeInOrder(['Men', 'Shirts', 'Created by the AI assistant'])
        ->html();

    expect(substr_count($html, 'Created by the AI assistant'))->toBe(1);
});

it('shows the AI badge on the edit page of a marked collection only', function (bool $createdByAi) {
    $this->asStaff(admin: true);
    $collection = aiBadgeTestCollection($this->group, 'Gifts', $createdByAi);

    $page = Livewire::test(EditCollection::class, ['record' => $collection->getRouteKey()]);

    $createdByAi
        ? $page->assertSee('Created by the AI assistant')
        : $page->assertDontSee('Created by the AI assistant');
})->with([
    'created by the assistant' => true,
    'created in the admin' => false,
]);
