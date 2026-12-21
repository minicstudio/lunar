<?php

use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraftFactory;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\InvalidCollectionRequest;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\NewCollection;
use Lunar\FieldTypes\Text;
use Lunar\Models\Attribute;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();
});

/**
 * The draft the factory builds for the arguments.
 *
 * @param  array<string, mixed>  $params
 */
function treeTestDraft(array $params): CollectionDraft
{
    return app(CollectionDraftFactory::class)->make($params);
}

/**
 * The problems the factory reports for the arguments; fails the test when there are none.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function treeTestProblems(array $params): array
{
    try {
        app(CollectionDraftFactory::class)->make($params);
    } catch (InvalidCollectionRequest $invalid) {
        return $invalid->problems;
    }

    test()->fail('The request was accepted.');
}

/**
 * Each new collection as "number < parent number: hu name / ro name".
 *
 * @return array<int, string>
 */
function treeTestOutline(CollectionDraft $draft): array
{
    return array_map(
        fn (NewCollection $collection): string => "{$collection->number} < ".($collection->parentNumber ?? '-').': '.implode(' / ', $collection->names),
        $draft->collections,
    );
}

it('reads a collection with its subcollections in every language, in order', function () {
    $draft = treeTestDraft(['names' => [
        '1:hu=Férfi', '1:ro=Bărbați',
        '1.1:hu=Ingek', '1.1:ro=Cămăși',
        '1.2:hu=Nadrágok', '1.2:ro=Pantaloni',
        '1.3:hu=Cipők', '1.3:ro=Pantofi',
    ]]);

    expect(treeTestOutline($draft))->toBe([
        '1 < -: Férfi / Bărbați',
        '1.1 < 1: Ingek / Cămăși',
        '1.2 < 1: Nadrágok / Pantaloni',
        '1.3 < 1: Cipők / Pantofi',
    ])
        ->and($draft->collections[1]->names)->toBe(['hu' => 'Ingek', 'ro' => 'Cămăși'])
        ->and($draft->collections[1]->attributes)->toBe([]);
});

it('reads subcollections at any depth', function () {
    $draft = treeTestDraft(['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Cipők', '1.1:ro=Pantofi', '1.1.1:hu=Tornacipők', '1.1.1:ro=Adidași']]);

    expect(treeTestOutline($draft))->toBe([
        '1 < -: Férfi / Bărbați',
        '1.1 < 1: Cipők / Pantofi',
        '1.1.1 < 1.1: Tornacipők / Adidași',
    ]);
});

it('orders the tree by number segments, each collection before its subcollections', function () {
    $draft = treeTestDraft(['names' => [
        '2:hu=B', '2:ro=B',
        '1.10:hu=J', '1.10:ro=J',
        '1.2:hu=C', '1.2:ro=C',
        '01:hu=A', '1:ro=A',
        '1.2.1:hu=D', '1.2.1:ro=D',
        '5:hu=E', '5:ro=E',
    ]]);

    expect(array_map(fn (NewCollection $collection): string => $collection->number, $draft->collections))
        ->toBe(['1', '1.2', '1.2.1', '1.10', '2', '5']);
});

it('turns a rich text description into the rich text editor HTML and keeps the Markdown for the summary', function () {
    $draft = treeTestDraft([
        'names' => ['1:hu=Ajándékok', '1:ro=Cadouri'],
        'attributes' => ["1:description:hu=**Ajándék** minden alkalomra <script>x</script>\n\n- [bolt](https://bolt.test)", '1:description:ro=Cadouri pentru *orice* ocazie'],
    ]);

    expect($draft->collections[0]->attributes)->toBe(['description' => [
        'hu' => "**Ajándék** minden alkalomra <script>x</script>\n\n- [bolt](https://bolt.test)",
        'ro' => 'Cadouri pentru *orice* ocazie',
    ]])
        ->and($draft->collections[0]->attributeValues)->toBe(['description' => [
            'hu' => "<p><strong>Ajándék</strong> minden alkalomra &lt;script&gt;x&lt;/script&gt;</p>\n<ul>\n<li><a href=\"https://bolt.test\">bolt</a></li>\n</ul>",
            'ro' => '<p>Cadouri pentru <em>orice</em> ocazie</p>',
        ]]);
});

it('refuses a request the assistant must fix', function (array $params, string $problem) {
    expect(treeTestProblems($params))->toContain($problem);
})->with([
    'no names' => [[], 'names is missing: give each new collection\'s name as number:code=text in every shop language (hu (default), ro), or ask the user what the collections should be called.'],
    'missing translation of a subcollection' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Ingek']], 'names[1.1] has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'unknown language' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1:de=Herren']], 'names[1]: "de" is not a shop language. Shop languages: hu (default), ro.'],
    'language given twice' => [['names' => ['1:hu=Férfi', '1:HU=Férfiak', '1:ro=Bărbați']], 'names[1] gives the hu text more than once.'],
    'name too long' => [['names' => ['1:hu='.str_repeat('a', 256), '1:ro=Bărbați']], 'names[1] in hu must be at most 255 characters.'],
    'entry without a number' => [['names' => ['hu=Férfi', '1:hu=Férfi', '1:ro=Bărbați']], 'names: "hu=Férfi" must be number:code=text, such as "1.1:hu=...", where the number is the collection\'s place in the tree.'],
    'malformed number' => [['names' => ['1.a:hu=Ingek', '1:hu=Férfi', '1:ro=Bărbați']], 'names: "1.a:hu=Ingek" must be number:code=text, such as "1.1:hu=...", where the number is the collection\'s place in the tree.'],
    'subcollection without its parent' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați', '2.1:hu=Ingek', '2.1:ro=Cămăși']], 'Collection 2.1 has no parent 2 in the request. Number each subcollection under a new collection of names (1.1 goes under 1); to add collections under an existing collection, name it in parent and number the new ones 1, 2, ...'],
    'duplicate sibling names' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Ingek', '1.1:ro=Cămăși', '1.2:hu=ingek ', '1.2:ro=Tricouri']], 'Collections 1.1 and 1.2 have the same name "ingek" (hu) under the same parent: ask the user whether they are one collection, or what the other one is called.'],
    'attribute of an unknown collection' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați'], 'attributes' => ['2:description:hu=Leírás', '2:description:ro=Descriere']], 'attributes: there is no collection 2 in names. Give attributes only for a collection numbered in names.'],
    'attribute missing a translation' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați'], 'attributes' => ['1:description:hu=Leírás']], 'attributes[1][description] has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'attribute language given twice' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați'], 'attributes' => ['1:description:hu=Leírás', '1:description:hu=Másik', '1:description:ro=Descriere']], 'attributes[1][description] gives the hu text more than once.'],
    'attribute entry without a handle' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați'], 'attributes' => ['1:hu=Leírás']], 'attributes: "1:hu=Leírás" must be number:handle:code=text, such as "1:description:hu=...", where the number is the collection\'s number in names.'],
    'name given as an attribute' => [['names' => ['1:hu=Férfi', '1:ro=Bărbați'], 'attributes' => ['1:name:hu=Férfi', '1:name:ro=Bărbați']], 'attributes: give the name in names, not in attributes. The attributes this tool fills are: description.'],
]);

it('accepts the same name under different parents', function () {
    $draft = treeTestDraft(['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Akció', '1.1:ro=Reduceri', '2:hu=Női', '2:ro=Femei', '2.1:hu=Akció', '2.1:ro=Reduceri']]);

    expect($draft->collections)->toHaveCount(4);
});

it('refuses more than 50 collections at once', function () {
    $names = collect(range(1, 51))->flatMap(fn (int $number): array => ["{$number}:hu=Gyűjtemény {$number}", "{$number}:ro=Colecție {$number}"])->all();

    expect(treeTestProblems(['names' => $names]))->toBe(['At most 50 collections can be created at once, and this request has 51: ask the user which ones to create first.'])
        ->and(treeTestDraft(['names' => array_slice($names, 0, 100)])->collections)->toHaveCount(50);
});

it('reports every problem of the request at once', function () {
    expect(treeTestProblems(['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Ingek', '2.1:hu=Cipők', '2.1:ro=Pantofi']]))->toBe([
        'names[1.1] has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.',
        'Collection 2.1 has no parent 2 in the request. Number each subcollection under a new collection of names (1.1 goes under 1); to add collections under an existing collection, name it in parent and number the new ones 1, 2, ...',
    ]);
});

it('refuses a description when the shop\'s collections have no translatable description, once per attribute', function (Closure $breakDescription, string $problem) {
    $breakDescription();

    expect(treeTestProblems(['names' => ['1:hu=Ajándékok', '1:ro=Cadouri'], 'attributes' => ['1:description:hu=Leírás', '1:description:ro=Descriere']]))
        ->toBe([$problem])
        ->and(treeTestDraft(['names' => ['1:hu=Ajándékok', '1:ro=Cadouri']])->collections)->toHaveCount(1);
})->with([
    'no description attribute' => [
        fn () => Attribute::query()->where('handle', 'description')->delete(),
        'attributes: the shop\'s collections have no "description" attribute. Leave it out and tell the user; the attributes this tool fills are: none.',
    ],
    'a plain text description' => [
        fn () => Attribute::query()->where('handle', 'description')->update(['type' => Text::class]),
        'attributes: "description" is not a translatable text attribute, and this tool fills only text attributes: none. Leave it out and tell the user it is set in the admin.',
    ],
]);

it('refuses every request when the shop\'s collection name is not translatable', function () {
    Attribute::query()->where('handle', 'name')->update(['type' => Text::class]);

    expect(treeTestProblems(['names' => ['1:hu=Ajándékok', '1:ro=Cadouri']]))
        ->toBe(["The shop's collection name attribute is not a translatable text, so this tool cannot create collections in this shop: tell the user to create them in the admin."]);
});
