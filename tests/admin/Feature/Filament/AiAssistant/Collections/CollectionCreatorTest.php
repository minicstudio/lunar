<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Lunar\Admin\Events\ModelChannelsUpdated;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionCreator;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraftFactory;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();

    $this->group = CollectionGroup::query()->sole();
    $this->webstore = Channel::query()->sole();
    $this->retail = CustomerGroup::query()->sole();
    $this->creator = app(CollectionCreator::class);
    $this->men = ['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Ingek', '1.1:ro=Cămăși', '1.2:hu=Cipők', '1.2:ro=Pantofi', '1.2.1:hu=Tornacipők', '1.2.1:ro=Adidași']];
});

/**
 * The draft the tool would build for the arguments.
 *
 * @param  array<string, mixed>  $params
 */
function creatorTestCollectionDraft(array $params): CollectionDraft
{
    return app(CollectionDraftFactory::class)->make($params);
}

/**
 * The group's collections as "name < parent name", in tree order.
 *
 * @return array<int, string>
 */
function creatorTestTree(CollectionGroup $group): array
{
    return Collection::query()
        ->where('collection_group_id', $group->id)
        ->with('parent')
        ->defaultOrder()
        ->get()
        ->map(fn (Collection $collection): string => $collection->translateAttribute('name', 'hu').' < '.($collection->parent?->translateAttribute('name', 'hu') ?? '-'))
        ->all();
}

/**
 * The given columns of a pivot table's rows for a collection, ordered by the first column.
 *
 * @param  array<int, string>  $columns
 * @param  array<string, mixed>  $where
 * @return array<int, array<string, mixed>>
 */
function creatorTestPivot(string $table, array $columns, array $where): array
{
    return DB::table(config('lunar.database.table_prefix').$table)
        ->where($where)
        ->orderBy($columns[0])
        ->get($columns)
        ->map(fn (object $row): array => (array) $row)
        ->all();
}

/**
 * The IDs of the collections the storefront shows now in the channel to the session's customer
 * groups, as lunar-frontend queries them. The storefront session needs a default currency.
 *
 * @return array<int, int>
 */
function creatorTestShownIds(Channel $channel): array
{
    return Collection::query()->channel($channel)->availableCustomerGroups()->orderBy('id')->pluck('id')->all();
}

it('creates a root tree after the existing roots of the group, each collection under its parent in order', function () {
    Collection::create([
        'collection_group_id' => $this->group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text('Női'), 'ro' => new Text('Femei')])],
    ]);

    $created = $this->creator->create(creatorTestCollectionDraft($this->men));

    expect(creatorTestTree($this->group))->toBe([
        'Női < -',
        'Férfi < -',
        'Ingek < Férfi',
        'Cipők < Férfi',
        'Tornacipők < Cipők',
    ])
        ->and(array_map(fn (Collection $collection): string => $collection->translateAttribute('name', 'hu'), $created))->toBe(['Férfi', 'Ingek', 'Cipők', 'Tornacipők'])
        ->and(Collection::scoped(['collection_group_id' => $this->group->id])->isBroken())->toBeFalse();
});

it('creates a tree as the last children of an existing parent, in its group', function () {
    $women = Collection::create([
        'collection_group_id' => $this->group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text('Women'), 'ro' => new Text('Femei')])],
    ]);
    $women->appendNode(Collection::create([
        'collection_group_id' => $this->group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text('Ruhák'), 'ro' => new Text('Rochii')])],
    ]));

    $this->creator->create(creatorTestCollectionDraft([
        'names' => ['1:hu=Akció', '1:ro=Reduceri', '1.1:hu=Táskák', '1.1:ro=Genți', '2:hu=Újdonságok', '2:ro=Noutăți'],
        'parent' => "id:{$women->id}",
    ]));

    expect(creatorTestTree($this->group))->toBe([
        'Women < -',
        'Ruhák < Women',
        'Akció < Women',
        'Táskák < Akció',
        'Újdonságok < Women',
    ])
        ->and(Collection::query()->where('collection_group_id', '!=', $this->group->id)->count())->toBe(0)
        ->and(Collection::scoped(['collection_group_id' => $this->group->id])->isBroken())->toBeFalse();
});

it('stores the names and descriptions per language and marks the collections, as the admin stores texts', function () {
    [$gifts] = $this->creator->create(creatorTestCollectionDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => ['1:description:hu=**Ajándék** minden alkalomra', '1:description:ro=Cadouri pentru orice ocazie'],
    ]));

    $gifts = $gifts->refresh();

    expect($gifts->created_by_ai)->toBeTrue()
        ->and($gifts->attribute_data->keys()->all())->toBe(['name', 'description'])
        ->and($gifts->attribute_data->get('name'))->toBeInstanceOf(TranslatedText::class)
        ->and($gifts->attribute_data->get('name')->getValue()->map->getValue()->all())->toBe(['hu' => 'Ajándékok', 'ro' => 'Cadouri'])
        ->and($gifts->attribute_data->get('description')->getValue()->map->getValue()->all())->toBe([
            'hu' => '<p><strong>Ajándék</strong> minden alkalomra</p>',
            'ro' => '<p>Cadouri pentru orice ocazie</p>',
        ]);
});

it('stores the heading, the SEO texts and a rich text description per language, and leaves the Fixed URL toggle unset as the admin does', function () {
    $this->setUpLunarFrontendCollectionAttributes();

    $texts = [
        'heading' => ['hu' => 'Ajándékok minden alkalomra', 'ro' => 'Cadouri pentru orice ocazie'],
        'collection-meta-title' => ['hu' => mb_str_pad('Ajándékok minden alkalomra', 40, '!'), 'ro' => mb_str_pad('Cadouri pentru orice ocazie', 40, '!')],
        'collection-meta-description' => ['hu' => mb_str_pad('Ajándékötletek', 130, '!'), 'ro' => mb_str_pad('Idei de cadouri', 130, '!')],
        'collection-meta-keywords' => ['hu' => 'ajándék, ajándékötlet', 'ro' => 'cadouri, idei de cadouri'],
    ];
    $entries = collect($texts)->flatMap(fn (array $byCode, string $handle): array => collect($byCode)->map(fn (string $text, string $code): string => "1:{$handle}:{$code}={$text}")->values()->all())->all();

    [$gifts] = $this->creator->create(creatorTestCollectionDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => [...$entries, '1:description:hu=*Ajándék* minden alkalomra', '1:description:ro=Cadouri pentru **orice** ocazie'],
    ]));

    $attributeData = $gifts->refresh()->attribute_data;

    expect($attributeData->keys()->all())->toBe(['name', 'heading', 'description', 'collection-meta-title', 'collection-meta-description', 'collection-meta-keywords'])
        ->and(collect($texts)->keys()->mapWithKeys(fn (string $handle): array => [$handle => $attributeData->get($handle)->getValue()->map->getValue()->all()])->all())->toBe($texts)
        ->and($attributeData->get('description')->getValue()->map->getValue()->all())->toBe([
            'hu' => '<p><em>Ajándék</em> minden alkalomra</p>',
            'ro' => '<p>Cadouri pentru <strong>orice</strong> ocazie</p>',
        ])
        ->and($gifts->translateAttribute('fixed-url'))->toBeNull();
});

it('generates a URL for each language from the names', function () {
    [$men] = $this->creator->create(creatorTestCollectionDraft(['names' => ['1:hu=Férfi ruhák', '1:ro=Haine bărbați']]));

    expect($men->urls()->with('language')->get()->mapWithKeys(fn ($url): array => [$url->language->code => $url->slug])->all())
        ->toEqual(['hu' => 'ferfi-ruhak', 'ro' => 'haine-barbati']);
});

it('makes the collections visible as the admin does, from creation with no end and with Display in header on, by default', function () {
    $marketplace = Channel::factory()->create(['name' => 'Marketplace', 'handle' => 'marketplace', 'default' => false]);
    $wholesale = CustomerGroup::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale', 'default' => false]);

    [$gifts] = $this->creator->create(creatorTestCollectionDraft(['names' => ['1:hu=Ajándékok', '1:ro=Cadouri']]));

    $now = now()->toDateTimeString();

    expect(creatorTestPivot('channelables', ['channel_id', 'enabled', 'starts_at', 'ends_at'], ['channelable_type' => $gifts->getMorphClass(), 'channelable_id' => $gifts->id]))->toEqual([
        ['channel_id' => $this->webstore->id, 'enabled' => 1, 'starts_at' => $now, 'ends_at' => null],
        ['channel_id' => $marketplace->id, 'enabled' => 0, 'starts_at' => null, 'ends_at' => null],
    ])
        ->and(creatorTestPivot('collection_customer_group', ['customer_group_id', 'enabled', 'visible', 'display_in_header', 'starts_at', 'ends_at'], ['collection_id' => $gifts->id]))->toEqual([
            ['customer_group_id' => $this->retail->id, 'enabled' => 1, 'visible' => 1, 'display_in_header' => 1, 'starts_at' => $now, 'ends_at' => null],
            ['customer_group_id' => $wholesale->id, 'enabled' => 0, 'visible' => 0, 'display_in_header' => 1, 'starts_at' => $now, 'ends_at' => null],
        ]);
});

it('makes the collections available from the given start in the default channel and customer group, leaving the others as Lunar sets them', function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
    Currency::factory()->create(['default' => true]);
    $marketplace = Channel::factory()->create(['name' => 'Marketplace', 'handle' => 'marketplace', 'default' => false]);
    $wholesale = CustomerGroup::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale', 'default' => false]);

    $created = $this->creator->create(creatorTestCollectionDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri', '1.1:hu=Karácsony', '1.1:ro=Crăciun'],
        'starts_at' => '2026-12-19',
    ]));

    foreach ($created as $collection) {
        expect(creatorTestPivot('channelables', ['channel_id', 'enabled', 'starts_at', 'ends_at'], ['channelable_type' => $collection->getMorphClass(), 'channelable_id' => $collection->id]))->toEqual([
            ['channel_id' => $this->webstore->id, 'enabled' => 1, 'starts_at' => '2026-12-19 00:00:00', 'ends_at' => null],
            ['channel_id' => $marketplace->id, 'enabled' => 0, 'starts_at' => null, 'ends_at' => null],
        ])
            ->and(creatorTestPivot('collection_customer_group', ['customer_group_id', 'enabled', 'visible', 'starts_at', 'ends_at'], ['collection_id' => $collection->id]))->toEqual([
                ['customer_group_id' => $this->retail->id, 'enabled' => 1, 'visible' => 1, 'starts_at' => '2026-12-19 00:00:00', 'ends_at' => null],
                ['customer_group_id' => $wholesale->id, 'enabled' => 0, 'visible' => 0, 'starts_at' => '2026-12-18 10:00:00', 'ends_at' => null],
            ]);
    }

    expect(creatorTestShownIds($this->webstore))->toBe([]);

    Carbon::setTestNow('2026-12-19 00:00:00');

    expect(creatorTestShownIds($this->webstore))->toBe(array_map(fn (Collection $collection): int => $collection->id, $created));
});

it('ends the collections\' availability at the end of the given day', function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
    Currency::factory()->create(['default' => true]);

    [$gifts] = $this->creator->create(creatorTestCollectionDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'starts_at' => '2026-12-19',
        'ends_at' => '2026-12-25',
    ]));

    expect(creatorTestPivot('channelables', ['channel_id', 'starts_at', 'ends_at'], ['channelable_type' => $gifts->getMorphClass(), 'channelable_id' => $gifts->id]))->toEqual([
        ['channel_id' => $this->webstore->id, 'starts_at' => '2026-12-19 00:00:00', 'ends_at' => '2026-12-25 23:59:59'],
    ])
        ->and(creatorTestPivot('collection_customer_group', ['customer_group_id', 'starts_at', 'ends_at'], ['collection_id' => $gifts->id]))->toEqual([
            ['customer_group_id' => $this->retail->id, 'starts_at' => '2026-12-19 00:00:00', 'ends_at' => '2026-12-25 23:59:59'],
        ]);

    Carbon::setTestNow('2026-12-25 12:00:00');
    expect(creatorTestShownIds($this->webstore))->toBe([$gifts->id]);

    Carbon::setTestNow('2026-12-26 00:00:00');
    expect(creatorTestShownIds($this->webstore))->toBe([]);
});

it('creates hidden collections disabled in every channel, and keeps them out of the header when asked', function () {
    $marketplace = Channel::factory()->create(['name' => 'Marketplace', 'handle' => 'marketplace', 'default' => false]);

    $created = $this->creator->create(creatorTestCollectionDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri', '1.1:hu=Karácsony', '1.1:ro=Crăciun'],
        'visible' => false,
        'display_in_header' => false,
    ]));

    foreach ($created as $collection) {
        expect(creatorTestPivot('channelables', ['channel_id', 'enabled', 'starts_at'], ['channelable_type' => $collection->getMorphClass(), 'channelable_id' => $collection->id]))->toEqual([
            ['channel_id' => $this->webstore->id, 'enabled' => 0, 'starts_at' => null],
            ['channel_id' => $marketplace->id, 'enabled' => 0, 'starts_at' => null],
        ])
            ->and(creatorTestPivot('collection_customer_group', ['customer_group_id', 'enabled', 'display_in_header'], ['collection_id' => $collection->id]))->toEqual([
                ['customer_group_id' => $this->retail->id, 'enabled' => 1, 'display_in_header' => 0],
            ]);
    }
});

it('dispatches ModelChannelsUpdated for each collection only after the outermost transaction commits', function () {
    Event::fake([ModelChannelsUpdated::class]);

    $created = DB::transaction(function (): array {
        $created = $this->creator->create(creatorTestCollectionDraft($this->men));

        Event::assertNotDispatched(ModelChannelsUpdated::class);

        return $created;
    });

    Event::assertDispatchedTimes(ModelChannelsUpdated::class, 4);

    foreach ($created as $collection) {
        Event::assertDispatched(ModelChannelsUpdated::class, fn (ModelChannelsUpdated $event): bool => $event->model->is($collection));
    }
});
