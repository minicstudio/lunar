<?php

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CreateCollectionsTool;
use Lunar\Models\Attribute;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;
use Spatie\Activitylog\Models\Activity;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpCollectionShop();

    $this->tool = $this->createCollectionsTool();
    $this->staff = $this->makeCollectionStaff();
    $this->params = ['names' => ['1:hu=Férfi', '1:ro=Bărbați', '1.1:hu=Ingek', '1.1:ro=Cămăși', '1.2:hu=Nadrágok', '1.2:ro=Pantaloni']];
});

/**
 * The ai-assistant log entries, oldest first.
 *
 * @return EloquentCollection<int, Activity>
 */
function prepareToolTestEntries(): EloquentCollection
{
    return Activity::query()->where('log_name', 'ai-assistant')->orderBy('id')->get();
}

/**
 * The message of the refusal prepare() throws; fails the test when it returns a summary.
 *
 * @param  array<string, mixed>  $params
 */
function prepareToolTestRefusal(CreateCollectionsTool $tool, array $params, object $participant, TestCase $test): string
{
    try {
        $tool->prepare($params, (fn () => $this->toolContext($participant, userMessage: 'Create a Men collection'))->call($test));
    } catch (WriteToolRefusal $refusal) {
        return $refusal->getMessage();
    }

    $test->fail('The request was not refused.');
}

it('returns the summary of the tree and records the request, creating nothing', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff, userMessage: 'Create a Men collection'));

    $group = CollectionGroup::query()->sole();
    $entry = prepareToolTestEntries()->sole();

    expect($summary)->toBe(implode("\n", [
        "Collection Group: Main (id:{$group->id}) (default)",
        'Storefront: Visible (default)',
        'Channels: Webstore (id:'.Channel::query()->sole()->id.') (default)',
        'Customer Groups: Retail (id:'.CustomerGroup::query()->sole()->id.') (default)',
        'Start Date: When created (default)',
        'End Date: No end (default)',
        'Display in header: Yes (default)',
        '',
        '1 Férfi',
        '  Name (hu): Férfi',
        '  Name (ro): Bărbați',
        '1.1 Ingek',
        '  Name (hu): Ingek',
        '  Name (ro): Cămăși',
        '1.2 Nadrágok',
        '  Name (hu): Nadrágok',
        '  Name (ro): Pantaloni',
    ]))
        ->and(Collection::query()->count())->toBe(0)
        ->and($entry->only(['event', 'description', 'subject_id']))->toBe(['event' => 'prepare', 'description' => 'requested', 'subject_id' => null])
        ->and($entry->causer->is($this->staff))->toBeTrue()
        ->and($entry->properties->all())->toBe([
            'tool' => 'create_collections',
            'outcome' => 'requested',
            'prompt' => 'Create a Men collection',
            'conversation_id' => 'conversation-1',
            'tool_call_id' => 'call_1',
            'arguments' => $this->params,
            'result' => $summary,
        ]);
});

it('refuses an invalid request with every problem and records it', function () {
    $message = prepareToolTestRefusal($this->tool, ['names' => ['1:hu=Férfi', '1.1:hu=Ingek', '1.1:ro=Cămăși', '2.1:hu=Cipők', '2.1:ro=Pantofi']], $this->staff, $this);

    expect($message)->toBe(implode("\n", [
        'The collections cannot be set up yet:',
        '- names[1] has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.',
        '- Collection 2.1 has no parent 2 in the request. Number each subcollection under a new collection of names (1.1 goes under 1); to add collections under an existing collection, name it in parent and number the new ones 1, 2, ...',
        'Fix these points as each one says, asking the user when you need information from them, then call create_collections again.',
    ]))
        ->and(prepareToolTestEntries()->sole()->only(['event', 'description']))->toBe(['event' => 'prepare', 'description' => 'invalid'])
        ->and(prepareToolTestEntries()->sole()->properties['result'])->toBe($message);
});

it('refuses and records a call for someone who may not manage collections', function (Closure $participant, bool $hasCauser) {
    $participant = $participant->call($this);

    $message = prepareToolTestRefusal($this->tool, $this->params, $participant, $this);
    $result = $this->tool->executeApproved($this->params, $this->toolContext($participant, 'Collection Group: Main'));

    $entries = prepareToolTestEntries();

    expect($message)->toBe('No collection was created: this user may not manage collections (it needs the catalog:manage-collections permission). Tell the user; do not call the tool again.')
        ->and($result)->toBe($message)
        ->and($entries->pluck('description', 'event')->all())->toBe(['prepare' => 'denied', 'execute' => 'denied'])
        ->and($entries->every(fn (Activity $entry): bool => $hasCauser ? $entry->causer->is($participant) : $entry->causer_id === null))->toBeTrue()
        ->and(Collection::query()->count())->toBe(0);
})->with([
    'staff without the permission' => [fn () => $this->makeCollectionStaff(canManageCollections: false), true],
    'not a staff member' => [fn () => new stdClass, false],
]);

it('refuses and records a call that failed while preparing', function () {
    Event::listen('eloquent.retrieved: '.Language::modelClass(), fn () => throw new RuntimeException('Database is gone'));

    expect(prepareToolTestRefusal($this->tool, $this->params, $this->staff, $this))
        ->toBe('No collection was created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.')
        ->and(prepareToolTestEntries()->sole()->only(['event', 'description']))->toBe(['event' => 'prepare', 'description' => 'failed']);
});

it('describes the numbered tree, the shop languages and the optional description to the assistant', function () {
    expect($this->tool->description())
        ->toContain('a collection with one subcollection is: "1:hu=<name in hu>", "1:ro=<name in ro>", "1.1:hu=<name in hu>", "1.1:ro=<name in ro>".')
        ->toContain('Give every name in every shop language: hu (default), ro.')
        ->toContain('Use it when the user asks for new collections, categories or subcollections. It cannot change, move or delete existing collections (their texts included): tell the user this is done in the admin.')
        ->not->toContain('product')
        ->toContain("\n  - description (Description, in Details): optional, Markdown: paragraphs, **bold**, *italic*, lists and links.\n")
        ->toContain('never invent facts such as prices, discounts, codes or dates: ask the user for them.')
        ->toContain('When it gives a text\'s length and limit, rewrite that text within the limit.')
        ->and($this->tool->parameters()['names'])->toMatchArray(['type' => 'array', 'items' => 'string', 'required' => true])
        ->and($this->tool->parameters()['names']['description'])->toEndWith('At most 50 collections, or 10 when attributes are given.')
        ->and($this->tool->parameters()['attributes'])->toMatchArray(['type' => 'array', 'items' => 'string', 'required' => false])
        ->and(array_keys($this->tool->parameters()))->toBe(['names', 'attributes', 'parent', 'collection_group', 'visible', 'display_in_header', 'starts_at', 'ends_at'])
        ->and($this->tool->label())->toBe('Create collections')
        ->and($this->tool->execute($this->params))->toStartWith('No collection was created')
        ->and(Collection::query()->count())->toBe(0);
});

it('gives the assistant the shop timezone and today\'s date, and the rules for the availability period and the attribute texts', function () {
    config(['app.timezone' => 'Europe/Bucharest']);
    Carbon::setTestNow('2026-12-18 10:00:00');

    expect($this->tool->description())
        ->toContain("\n- Leave starts_at and ends_at out unless the user says when the collections become available or stop being available (for example \"from tomorrow\", \"for one week\" or \"until the end of January\"): left out, they are available from when they are created, with no end. Turn such relative dates into exact ones yourself; these are the user's dates, not invented ones. Dates are in the shop timezone (Europe/Bucharest); today is 2026-12-18 (Friday).\n")
        ->toContain("\n- Write each attribute for its own purpose, as its help text describes, and do not repeat the collection's name in it: a heading, for example, is a short marketing line of its own, not the name again.\n")
        ->and($this->tool->parameters()['starts_at'])->toMatchArray(['type' => 'string', 'required' => false])
        ->and($this->tool->parameters()['starts_at']['description'])->toContain('A date alone starts at the beginning of that day.')
        ->and($this->tool->parameters()['ends_at'])->toMatchArray(['type' => 'string', 'required' => false])
        ->and($this->tool->parameters()['ends_at']['description'])->toContain('A date alone ends at the end of that day.');
});

it('describes the shop\'s required text attributes with their limits and help texts, and not its toggles', function () {
    $this->setUpLunarFrontendCollectionAttributes();

    expect($this->tool->description())
        ->toContain('as number:handle:code=text; for example "1:heading:hu=<heading in hu>", "1:heading:ro=<heading in ro>", "1.1:heading:hu=<heading in hu>", "1.1:heading:ro=<heading in ro>".')
        ->toContain("\n".implode("\n", [
            '  - heading (Heading, in Details): required, plain text. Help text: The collection\'s title, shown on the collection page as the page heading. E.g. Name: "Leather Jackets" → Heading: "Men\'s Leather Jackets".',
            '  - description (Description, in Details): optional, Markdown: paragraphs, **bold**, *italic*, lists and links.',
            '  - collection-meta-title (Title, in SEO): required, plain text, 30–60 characters. Help text: The title that appears in Google search results and browser tabs. Keep it clear and between 30-60 characters.',
            '  - collection-meta-description (Description, in SEO): required, plain text, 120–155 characters. Help text: A brief summary that appears below the title in Google search results. Should be 120-155 characters.',
            '  - collection-meta-keywords (Keywords, in SEO): required, plain text. Help text: Important words or phrases that customers might use to find products in this category. Separate multiple keywords with commas.',
            '- Give every required attribute for every new collection, in every shop language and within its limits, worded from the collection\'s name and what the user said, without asking the user. Give an optional attribute, such as the description, only when the user asks for it, worded from what the user said.',
        ])."\n")
        ->not->toContain('fixed-url');
});

it('describes other validation rules as written', function () {
    $this->setUpLunarFrontendCollectionAttributes();
    Attribute::query()->where('handle', 'collection-meta-keywords')->update(['validation_rules' => 'max:100|not_regex:/;/']);
    Attribute::query()->where('handle', 'heading')->update(['validation_rules' => 'min:5']);

    expect($this->tool->description())
        ->toContain('  - heading (Heading, in Details): required, plain text, at least 5 characters. Help text:')
        ->toContain('  - collection-meta-keywords (Keywords, in SEO): required, plain text, at most 100 characters, rule not_regex:/;/. Help text:');
});
