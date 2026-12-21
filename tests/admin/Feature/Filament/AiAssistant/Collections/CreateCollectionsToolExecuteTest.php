<?php

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Lunar\Admin\Filament\Resources\CollectionResource;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Spatie\Activitylog\Models\Activity;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();

    $this->group = CollectionGroup::query()->sole();
    $this->women = executeToolTestCollection($this->group, 'Women');

    $this->tool = $this->createCollectionsTool();
    $this->staff = $this->makeCollectionStaff();
    $this->params = [
        'names' => ['1:hu=Akció', '1:ro=Reduceri', '1.1:hu=Cipők', '1.1:ro=Pantofi', '1.2:hu=Táskák', '1.2:ro=Genți'],
        'attributes' => ['1:description:hu=Minden *akció*', '1:description:ro=Toate *reducerile*'],
        'parent' => 'Women',
    ];
    $this->summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
});

/**
 * A collection of the group with the same name in Hungarian and Romanian, under the parent when one is given.
 */
function executeToolTestCollection(CollectionGroup $group, string $name, ?Collection $parent = null): Collection
{
    $collection = Collection::create([
        'collection_group_id' => $group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text($name), 'ro' => new Text($name)])],
    ]);

    $parent?->appendNode($collection);

    return $collection->refresh();
}

/**
 * The start and end of each of the collection's channel and customer group pivots, channels first.
 *
 * @return array<int, array{0: string|null, 1: string|null}>
 */
function executeToolTestPeriods(Collection $collection): array
{
    return $collection->channels()->orderBy('id')->get()
        ->concat($collection->customerGroups()->orderBy('id')->get())
        ->map(fn (Model $record): array => [$record->pivot->starts_at, $record->pivot->ends_at])
        ->all();
}

/**
 * The ai-assistant log entries, oldest first.
 *
 * @return EloquentCollection<int, Activity>
 */
function executeToolTestEntries(): EloquentCollection
{
    return Activity::query()->where('log_name', 'ai-assistant')->orderBy('id')->get();
}

it('creates the approved tree exactly as summarized and links every collection', function () {
    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    $sale = Collection::query()->get()->first(fn (Collection $collection): bool => $collection->translateAttribute('name', 'hu') === 'Akció');
    [$shoes, $bags] = $sale->children()->defaultOrder()->get()->all();
    $url = fn (Collection $collection): string => CollectionResource::getUrl('edit', ['record' => $collection], panel: 'lunar');

    expect($result)->toBe(implode("\n", [
        'Created 3 collections:',
        "- Main > Women > Akció (id:{$sale->id}): {$url($sale)}",
        "- Main > Women > Akció > Cipők (id:{$shoes->id}): {$url($shoes)}",
        "- Main > Women > Akció > Táskák (id:{$bags->id}): {$url($bags)}",
    ]))
        ->and($sale->parent_id)->toBe($this->women->id)
        ->and($sale->created_by_ai && $shoes->created_by_ai && $bags->created_by_ai)->toBeTrue()
        ->and($sale->translateAttribute('description', 'ro'))->toBe('<p>Toate <em>reducerile</em></p>')
        ->and($shoes->translateAttribute('name', 'ro'))->toBe('Pantofi')
        ->and($shoes->translateAttribute('description', 'hu'))->toBeNull()
        ->and(Collection::query()->count())->toBe(4);
});

it('creates a collection with its heading and SEO texts exactly as summarized', function () {
    $this->setUpLunarFrontendCollectionAttributes();

    $texts = [
        'heading' => ['hu' => 'Ajándékok minden alkalomra', 'ro' => 'Cadouri pentru orice ocazie'],
        'collection-meta-title' => ['hu' => 'Ajándékok minden alkalomra a webáruházban', 'ro' => 'Cadouri pentru orice ocazie în magazinul nostru'],
        'collection-meta-description' => [
            'hu' => 'Ajándékötletek születésnapra, névnapra, évfordulóra és karácsonyra: válogass kedvenceink közül, és találd meg a tökéletes meglepetést.',
            'ro' => 'Idei de cadouri pentru zile de naștere, aniversări și Crăciun: alege dintre preferatele noastre și găsește surpriza perfectă pentru cei dragi.',
        ],
        'collection-meta-keywords' => ['hu' => 'ajándék, ajándékötlet, meglepetés', 'ro' => 'cadouri, idei de cadouri, surprize'],
    ];
    $params = [
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => collect($texts)->flatMap(fn (array $byCode, string $handle): array => collect($byCode)->map(fn (string $text, string $code): string => "1:{$handle}:{$code}={$text}")->values()->all())->all(),
        'parent' => 'Women',
    ];

    $summary = $this->tool->prepare($params, $this->toolContext($this->staff, toolCallId: 'call_2'));
    $result = $this->tool->executeApproved($params, $this->toolContext($this->staff, $summary, 'call_2'));

    $gifts = $this->women->children()->sole();

    expect($summary)->toContain("\n  SEO › Title (hu): Ajándékok minden alkalomra a webáruházban\n")
        ->and($result)->toStartWith("Created 1 collection:\n- Main > Women > Ajándékok (id:{$gifts->id}): ")
        ->and(collect($texts)->keys()->mapWithKeys(fn (string $handle): array => [$handle => $gifts->attribute_data->get($handle)->getValue()->map->getValue()->all()])->all())->toBe($texts);
});

it('creates the collections with the summarized availability period', function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
    $params = ['names' => ['1:hu=Ajándékok', '1:ro=Cadouri', '1.1:hu=Karácsony', '1.1:ro=Crăciun'], 'parent' => 'Women', 'starts_at' => '2026-12-19', 'ends_at' => '2026-12-25'];

    $summary = $this->tool->prepare($params, $this->toolContext($this->staff, toolCallId: 'call_2'));
    $result = $this->tool->executeApproved($params, $this->toolContext($this->staff, $summary, 'call_2'));

    $created = Collection::query()->whereKeyNot($this->women->id)->orderBy('id')->get();

    expect($summary)->toContain("\nStart Date: 2026-12-19 00:00:00 UTC\nEnd Date: 2026-12-25 23:59:59 UTC\n")
        ->and($result)->toStartWith('Created 2 collections:')
        ->and($created->map(fn (Collection $collection): array => executeToolTestPeriods($collection))->all())->toBe([
            [['2026-12-19 00:00:00', '2026-12-25 23:59:59'], ['2026-12-19 00:00:00', '2026-12-25 23:59:59']],
            [['2026-12-19 00:00:00', '2026-12-25 23:59:59'], ['2026-12-19 00:00:00', '2026-12-25 23:59:59']],
        ]);
});

it('creates nothing and gives the reason when the approval comes after the given end', function (array $period, string $reason) {
    Carbon::setTestNow('2026-12-18 10:00:00');
    $params = ['names' => ['1:hu=Ajándékok', '1:ro=Cadouri'], 'parent' => 'Women', ...$period];

    $summary = $this->tool->prepare($params, $this->toolContext($this->staff, toolCallId: 'call_2'));

    Carbon::setTestNow('2026-12-26 09:00:00');

    $result = $this->tool->executeApproved($params, $this->toolContext($this->staff, $summary, 'call_2'));

    expect($result)->toBe("No collection was created:\n- {$reason}")
        ->and(Collection::query()->count())->toBe(1)
        ->and(executeToolTestEntries()->last()->only(['event', 'description']))->toBe(['event' => 'execute', 'description' => 'invalid']);
})->with([
    'an end alone' => [['ends_at' => '2026-12-25'], 'The end (2026-12-25 23:59) must be after the start (now, when they are created).'],
    'a start and an end' => [['starts_at' => '2026-12-19', 'ends_at' => '2026-12-25'], 'The end (2026-12-25 23:59) has already passed: ask the user for a later end.'],
]);

it('records the created entry with the first top-level collection as subject and every created id', function () {
    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    [$requested, $created] = executeToolTestEntries()->all();
    $newIds = Collection::query()->whereKeyNot($this->women->id)->orderBy('id')->pluck('id');

    expect($requested->description)->toBe('requested')
        ->and($created->only(['event', 'description']))->toBe(['event' => 'execute', 'description' => 'created'])
        ->and($created->subject->is(Collection::query()->find($newIds->first())))->toBeTrue()
        ->and($created->subject->translateAttribute('name', 'hu'))->toBe('Akció')
        ->and($created->causer->is($this->staff))->toBeTrue()
        ->and($created->properties->only(['tool', 'outcome', 'prompt', 'tool_call_id', 'arguments', 'result'])->all())->toBe([
            'tool' => 'create_collections',
            'outcome' => 'created',
            'prompt' => 'Create a summer discount',
            'tool_call_id' => 'call_1',
            'arguments' => $this->params,
            'result' => $result,
        ])
        ->and($newIds->every(fn (int $id): bool => str_contains($result, "(id:{$id})")))->toBeTrue();
});

it('creates the collections once when the same tool call is executed twice', function () {
    $context = $this->toolContext($this->staff, $this->summary);

    $created = $this->tool->executeApproved($this->params, $context);
    $repeated = $this->tool->executeApproved($this->params, $context);

    expect($repeated)->toBe("This approved request was already carried out, so nothing new was created.\n{$created}")
        ->and(Collection::query()->count())->toBe(4);
});

it('creates nothing and returns the new summary with the note when a sibling took the name after the summary', function () {
    $taken = executeToolTestCollection($this->group, 'Akció', $this->women);

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    expect($result)->toStartWith("No collection was created:\n- It would no longer create what the user approved. Call create_collections again with the same arguments so the user can approve the new summary:\nParent collection: Main > Women (id:{$this->women->id})\n")
        ->toEndWith("\n\nNote: \"Main > Women > Akció (id:{$taken->id})\" already has the name of new collection 1.")
        ->and(Collection::query()->count())->toBe(2)
        ->and(executeToolTestEntries()->last()->only(['event', 'description']))->toBe(['event' => 'execute', 'description' => 'invalid']);
});

it('creates nothing and says the parent no longer matches when it was deleted after the summary', function () {
    $this->women->delete();

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    expect($result)->toBe("No collection was created:\n- No collection matches \"Women\".")
        ->and(Collection::query()->count())->toBe(0);
});

it('refuses staff who lost the permission after the summary', function () {
    $this->staff->revokePermissionTo('catalog:manage-collections');

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff->fresh(), $this->summary));

    expect($result)->toContain('this user may not manage collections')
        ->and(Collection::query()->count())->toBe(1);
});

it('leaves no collection and records the failure when saving the created entry fails', function () {
    Log::spy();
    Event::listen('eloquent.creating: '.Activity::class, function (Activity $entry): void {
        if ($entry->log_name === 'ai-assistant' && $entry->description === 'created') {
            throw new RuntimeException('Disk full');
        }
    });

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    expect($result)->toBe('No collection was created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.')
        ->and(Collection::query()->count())->toBe(1)
        ->and(executeToolTestEntries()->pluck('description')->all())->toBe(['requested', 'failed']);

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $message === 'The AI assistant could not create collections: Disk full'
        && $context['tool_call_id'] === 'call_1'
        && $context['arguments'] === $this->params);
});
