<?php

use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraftFactory;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\InvalidCollectionRequest;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\CustomerGroup;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();

    $this->main = CollectionGroup::query()->sole();
    $this->webstore = Channel::query()->sole();
    $this->retail = CustomerGroup::query()->sole();
    $this->sale = ['names' => ['1:hu=Akció', '1:ro=Reduceri']];
});

/**
 * The draft the factory builds for the arguments.
 *
 * @param  array<string, mixed>  $params
 */
function placementTestDraft(array $params): CollectionDraft
{
    return app(CollectionDraftFactory::class)->make($params);
}

/**
 * The problems the factory reports for the arguments; fails the test when there are none.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function placementTestProblems(array $params): array
{
    try {
        app(CollectionDraftFactory::class)->make($params);
    } catch (InvalidCollectionRequest $invalid) {
        return $invalid->problems;
    }

    test()->fail('The request was accepted.');
}

/**
 * A collection of the group with the same name in Hungarian and Romanian, under the parent when one is given.
 */
function placementTestCollection(CollectionGroup $group, string $name, ?Collection $parent = null): Collection
{
    $collection = Collection::create([
        'collection_group_id' => $group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text($name), 'ro' => new Text($name)])],
    ]);

    $parent?->appendNode($collection);

    return $collection->refresh();
}

it('puts the new collections under the parent named, in its group', function () {
    $women = placementTestCollection($this->main, 'Women');

    $draft = placementTestDraft([...$this->sale, 'parent' => 'Women']);

    expect($draft->parent->is($women))->toBeTrue()
        ->and($draft->group->is($this->main))->toBeTrue()
        ->and($draft->isDefault('collection_group'))->toBeFalse()
        ->and(placementTestDraft([...$this->sale, 'parent' => "id:{$women->id}"])->parent->is($women))->toBeTrue();
});

it('refuses a parent that matches several collections, listing their paths and ids', function () {
    $men = placementTestCollection($this->main, 'Men');
    $women = placementTestCollection($this->main, 'Women');
    $menShoes = placementTestCollection($this->main, 'Shoes', $men);
    $womenShoes = placementTestCollection($this->main, 'Shoes', $women);

    expect(placementTestProblems([...$this->sale, 'parent' => 'Shoes']))->toBe([
        "\"Shoes\" matches several collections: Main > Men > Shoes (id:{$menShoes->id}), Main > Women > Shoes (id:{$womenShoes->id}). Ask the user which one they mean and refer to it as id:<n>.",
    ]);
});

it('refuses a parent that matches no collection', function () {
    expect(placementTestProblems([...$this->sale, 'parent' => 'Kitchen']))->toBe(['No collection matches "Kitchen".']);
});

it('uses the shop\'s only collection group by default', function () {
    $draft = placementTestDraft($this->sale);

    expect($draft->parent)->toBeNull()
        ->and($draft->group->is($this->main))->toBeTrue()
        ->and($draft->isDefault('collection_group'))->toBeTrue();
});

it('uses the collection group named by name, handle or id', function (string $reference) {
    $brands = CollectionGroup::factory()->create(['name' => 'Márkák', 'handle' => 'brands']);

    $draft = placementTestDraft([...$this->sale, 'collection_group' => str_replace('{id}', (string) $brands->id, $reference)]);

    expect($draft->group->is($brands))->toBeTrue()
        ->and($draft->isDefault('collection_group'))->toBeFalse();
})->with(['by name' => 'márkák', 'by handle' => 'brands', 'by id' => 'id:{id}']);

it('refuses root collections without a group when the shop has several, listing every group', function () {
    $brands = CollectionGroup::factory()->create(['name' => 'Márkák', 'handle' => 'brands']);

    expect(placementTestProblems($this->sale))->toBe([
        "The shop has several collection groups: Main (id:{$this->main->id}), Márkák (id:{$brands->id}). Ask the user which one the new collections go into, then pass it in collection_group.",
    ]);
});

it('refuses root collections when the shop has no collection group', function () {
    $this->main->delete();

    expect(placementTestProblems($this->sale))->toBe(['The shop has no collection group: tell the user to create a collection group in the admin first.']);
});

it('refuses a collection group that is not the parent\'s group', function () {
    $women = placementTestCollection($this->main, 'Women');
    $brands = CollectionGroup::factory()->create(['name' => 'Márkák', 'handle' => 'brands']);

    expect(placementTestProblems([...$this->sale, 'parent' => 'Women', 'collection_group' => 'brands']))->toBe([
        "The new collections go into the collection group of their parent Main > Women (id:{$women->id}), which is Main (id:{$this->main->id}), not Márkák (id:{$brands->id}): leave collection_group out, or ask the user which parent or group they mean.",
    ])
        ->and(placementTestDraft([...$this->sale, 'parent' => 'Women', 'collection_group' => 'main'])->group->is($this->main))->toBeTrue();
});

it('makes new collections visible in the default channels and customer groups, and in the header, by default', function () {
    Channel::factory()->create(['name' => 'Marketplace', 'handle' => 'marketplace', 'default' => false]);
    CustomerGroup::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale', 'default' => false]);

    $draft = placementTestDraft($this->sale);

    expect($draft->visible)->toBeTrue()
        ->and($draft->displayInHeader)->toBeTrue()
        ->and($draft->isDefault('visible'))->toBeTrue()
        ->and($draft->isDefault('display_in_header'))->toBeTrue()
        ->and($draft->channels->modelKeys())->toBe([$this->webstore->id])
        ->and($draft->customerGroups->modelKeys())->toBe([$this->retail->id]);
});

it('keeps new collections hidden in every channel or out of the header when asked', function () {
    $draft = placementTestDraft([...$this->sale, 'visible' => false, 'display_in_header' => 'false']);

    expect($draft->visible)->toBeFalse()
        ->and($draft->displayInHeader)->toBeFalse()
        ->and($draft->isDefault('visible'))->toBeFalse()
        ->and($draft->isDefault('display_in_header'))->toBeFalse()
        ->and($draft->channels)->toBeEmpty()
        ->and($draft->customerGroups->modelKeys())->toBe([$this->retail->id]);
});

it('refuses a switch that is not true or false', function () {
    expect(placementTestProblems([...$this->sale, 'visible' => 'soon']))->toBe(['visible must be true or false.']);
});

it('notes an existing collection with the same name under the parent, but not under another parent', function () {
    $men = placementTestCollection($this->main, 'Men');
    $women = placementTestCollection($this->main, 'Women');
    $existing = placementTestCollection($this->main, 'AKCIÓ', $women);
    placementTestCollection($this->main, 'Akció', $men);

    $draft = placementTestDraft([
        'names' => ['1:hu=Akció', '1:ro=Reduceri', '1.1:hu=Akció', '1.1:ro=Akció', '2:hu=Újdonságok', '2:ro=Noutăți'],
        'parent' => "id:{$women->id}",
    ]);

    expect($draft->notes)->toBe(["\"Main > Women > AKCIÓ (id:{$existing->id})\" already has the name of new collection 1."]);
});

it('notes an existing root collection of the group with the same name in any language', function () {
    $gifts = placementTestCollection($this->main, 'Cadouri');
    placementTestCollection(CollectionGroup::factory()->create(['name' => 'Márkák', 'handle' => 'brands']), 'Ajándékok');

    $draft = placementTestDraft(['names' => ['1:hu=Ajándékok', '1:ro=Cadouri'], 'collection_group' => 'main']);

    expect($draft->notes)->toBe(["\"Main > Cadouri (id:{$gifts->id})\" already has the name of new collection 1."]);
});
