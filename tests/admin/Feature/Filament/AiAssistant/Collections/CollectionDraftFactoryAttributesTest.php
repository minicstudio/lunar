<?php

use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraftFactory;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\InvalidCollectionRequest;
use Lunar\Models\Attribute;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();
    $this->setUpLunarFrontendCollectionAttributes();
});

/**
 * The draft the factory builds for the arguments.
 *
 * @param  array<string, mixed>  $params
 */
function attributesTestDraft(array $params): CollectionDraft
{
    return app(CollectionDraftFactory::class)->make($params);
}

/**
 * The problems the factory reports for the arguments; fails the test when there are none.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function attributesTestProblems(array $params): array
{
    try {
        app(CollectionDraftFactory::class)->make($params);
    } catch (InvalidCollectionRequest $invalid) {
        return $invalid->problems;
    }

    test()->fail('The request was accepted.');
}

/**
 * A text of exactly the given number of characters, starting with the words.
 */
function attributesTestText(string $words, int $length): string
{
    return mb_str_pad($words, $length, '!');
}

/**
 * Valid heading and SEO texts of one collection in Hungarian and Romanian, as attributes entries.
 *
 * @param  array<string, array<string, string>>  $replace  Handle => language code => the text to give instead.
 * @param  array<int, string>  $except  The handles to leave out.
 * @return array<int, string>
 */
function attributesTestEntries(string $number, array $replace = [], array $except = []): array
{
    $texts = array_replace_recursive([
        'heading' => ['hu' => 'Ajándékok minden alkalomra', 'ro' => 'Cadouri pentru orice ocazie'],
        'collection-meta-title' => ['hu' => attributesTestText('Ajándékok', 40), 'ro' => attributesTestText('Cadouri', 40)],
        'collection-meta-description' => ['hu' => attributesTestText('Ajándékötletek', 130), 'ro' => attributesTestText('Idei de cadouri', 130)],
        'collection-meta-keywords' => ['hu' => 'ajándék, ajándékötlet', 'ro' => 'cadouri, idei de cadouri'],
    ], $replace);

    return collect($texts)
        ->except($except)
        ->flatMap(fn (array $byCode, string $handle): array => collect($byCode)->map(fn (string $text, string $code): string => "{$number}:{$handle}:{$code}={$text}")->values()->all())
        ->all();
}

it('reads the heading and SEO texts of every collection in the edit page\'s order', function () {
    $draft = attributesTestDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri', '1.1:hu=Karácsony', '1.1:ro=Crăciun'],
        'attributes' => [...array_reverse(attributesTestEntries('1')), ...attributesTestEntries('1.1')],
    ]);

    expect(array_keys($draft->collections[0]->attributes))->toBe(['heading', 'collection-meta-title', 'collection-meta-description', 'collection-meta-keywords'])
        ->and($draft->collections[0]->attributes['heading'])->toBe(['hu' => 'Ajándékok minden alkalomra', 'ro' => 'Cadouri pentru orice ocazie'])
        ->and($draft->collections[0]->attributeValues)->toBe($draft->collections[0]->attributes)
        ->and(array_keys($draft->collections[1]->attributes))->toBe(['heading', 'collection-meta-title', 'collection-meta-description', 'collection-meta-keywords'])
        ->and($draft->textAttributes->keys()->all())->toBe(['name', 'heading', 'description', 'collection-meta-title', 'collection-meta-description', 'collection-meta-keywords']);
});

it('refuses a request that leaves a required attribute out of a collection, naming the collection and the attribute', function () {
    expect(attributesTestProblems([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri', '2:hu=Akció', '2:ro=Reduceri'],
        'attributes' => [...attributesTestEntries('1'), ...attributesTestEntries('2', except: ['heading'])],
    ]))->toBe([
        'Collection 2 has no heading, which the shop requires for every collection: write it yourself in every shop language (hu (default), ro), worded from the collection\'s name and what the user asked for and within the limits in the tool description, then call the tool again.',
    ]);
});

it('names every required attribute a collection lacks in one problem', function () {
    expect(attributesTestProblems(['names' => ['1:hu=Ajándékok', '1:ro=Cadouri']]))->toBe([
        'Collection 1 has no heading, collection-meta-title, collection-meta-description, collection-meta-keywords, which the shop requires for every collection: write them yourself in every shop language (hu (default), ro), worded from the collection\'s name and what the user asked for and within the limits in the tool description, then call the tool again.',
    ]);
});

it('refuses a text that breaks its attribute\'s size rule, giving its length and the limit', function (Closure $rules, array $replace, string $problem) {
    $rules();

    expect(attributesTestProblems([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => attributesTestEntries('1', $replace),
    ]))->toBe([$problem]);
})->with([
    'SEO title too long' => [
        fn () => null,
        ['collection-meta-title' => ['hu' => attributesTestText('Ajándékok', 72)]],
        'Collection 1, collection-meta-title (hu): 72 characters, at most 60 allowed. Rewrite it within the limit.',
    ],
    'SEO description too short' => [
        fn () => null,
        ['collection-meta-description' => ['ro' => attributesTestText('Idei de cadouri', 90)]],
        'Collection 1, collection-meta-description (ro): 90 characters, at least 120 required. Rewrite it within the limit.',
    ],
    'heading outside a between rule' => [
        fn () => Attribute::query()->where('handle', 'heading')->update(['validation_rules' => 'between:5,26']),
        [],
        'Collection 1, heading (ro): 27 characters, 5–26 allowed. Rewrite it within the limit.',
    ],
    'name longer than the name attribute allows' => [
        fn () => Attribute::query()->where('handle', 'name')->update(['validation_rules' => 'max:8']),
        [],
        'Collection 1, name (hu): 9 characters, at most 8 allowed. Rewrite it within the limit.',
    ],
]);

it('counts characters, so accented letters count once', function () {
    $title = 'Îmbrăcăminte și încălțăminte pentru bărbați – ținute ușoare.';

    $draft = attributesTestDraft([
        'names' => ['1:hu=Férfi', '1:ro=Bărbați'],
        'attributes' => attributesTestEntries('1', ['collection-meta-title' => ['ro' => $title]]),
    ]);

    expect(mb_strlen($title))->toBe(60)
        ->and(strlen($title))->toBeGreaterThan(60)
        ->and($draft->collections[0]->attributes['collection-meta-title']['ro'])->toBe($title);
});

it('refuses a text that breaks another rule with the validator\'s message', function () {
    Attribute::query()->where('handle', 'collection-meta-keywords')->update(['validation_rules' => 'not_regex:/;/']);

    expect(attributesTestProblems([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => attributesTestEntries('1', ['collection-meta-keywords' => ['ro' => 'cadouri; idei']]),
    ]))->toBe(['Collection 1, collection-meta-keywords (ro): The collection-meta-keywords field format is invalid. Rewrite it so it passes.']);
});

it('refuses an attribute the tool cannot fill once, listing the ones it fills', function (string $handle, string $problem) {
    expect(attributesTestProblems([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => [...attributesTestEntries('1'), "1:{$handle}:hu=Igen", "1:{$handle}:ro=Da"],
    ]))->toBe([$problem]);
})->with([
    'unknown attribute' => ['subtitle', 'attributes: the shop\'s collections have no "subtitle" attribute. Leave it out and tell the user; the attributes this tool fills are: heading, description, collection-meta-title, collection-meta-description, collection-meta-keywords.'],
    'toggle attribute' => ['fixed-url', 'attributes: "fixed-url" is not a translatable text attribute, and this tool fills only text attributes: heading, description, collection-meta-title, collection-meta-description, collection-meta-keywords. Leave it out and tell the user it is set in the admin.'],
]);

it('refuses more than 10 collections at once when attributes are filled', function () {
    $numbers = range(1, 12);
    $names = collect($numbers)->flatMap(fn (int $number): array => ["{$number}:hu=Gyűjtemény {$number}", "{$number}:ro=Colecție {$number}"])->all();
    $attributes = collect($numbers)->flatMap(fn (int $number): array => attributesTestEntries((string) $number))->all();

    expect(attributesTestProblems(['names' => $names, 'attributes' => $attributes]))
        ->toBe(['At most 10 collections can be created at once when attributes are filled, and this request has 12: ask the user which ones to create first.'])
        ->and(attributesTestDraft(['names' => array_slice($names, 0, 20), 'attributes' => array_slice($attributes, 0, 80)])->collections)->toHaveCount(10);
});
