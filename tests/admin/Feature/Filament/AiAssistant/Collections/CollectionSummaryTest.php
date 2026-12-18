<?php

use Carbon\CarbonImmutable;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionDraftFactory;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CollectionSummary;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\NewCollection;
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

    $this->group = CollectionGroup::query()->sole();
    $this->webstore = Channel::query()->sole();
    $this->retail = CustomerGroup::query()->sole();
    $this->summary = app(CollectionSummary::class);
});

it('renders the parent, the defaults, the tree with every language and the notes', function () {
    $women = Collection::factory()->create([
        'collection_group_id' => $this->group->id,
        'attribute_data' => ['name' => new TranslatedText(['hu' => new Text('Női'), 'ro' => new Text('Femei')])],
    ]);

    $draft = new CollectionDraft(
        parent: $women,
        group: $this->group,
        visible: true,
        displayInHeader: true,
        startsAt: null,
        endsAt: null,
        channels: collect([$this->webstore]),
        customerGroups: collect([$this->retail]),
        collections: [
            new NewCollection('1', null, ['hu' => 'Akció', 'ro' => 'Reduceri'], ['description' => ['hu' => "**Minden** akció\n\n- cipők", 'ro' => 'Toate reducerile']], ['description' => ['hu' => '<p>x</p>', 'ro' => '<p>y</p>']]),
            new NewCollection('1.1', '1', ['hu' => 'Cipők', 'ro' => 'Pantofi']),
            new NewCollection('1.1.1', '1.1', ['hu' => 'Tornacipők', 'ro' => 'Adidași']),
        ],
        notes: ['"Main > Női > Akció (id:15)" already has the name of new collection 1.'],
        defaults: ['visible', 'display_in_header', 'starts_at', 'ends_at'],
        textAttributes: app(CollectionDraftFactory::class)->textAttributes(),
    );

    expect($this->summary->render($draft))->toBe(implode("\n", [
        "Parent collection: Main > Női (id:{$women->id})",
        'Storefront: Visible (default)',
        "Channels: Webstore (id:{$this->webstore->id}) (default)",
        "Customer Groups: Retail (id:{$this->retail->id}) (default)",
        'Start Date: When created (default)',
        'End Date: No end (default)',
        'Display in header: Yes (default)',
        '',
        '1 Akció',
        '  Name (hu): Akció',
        '  Name (ro): Reduceri',
        '  Description (hu):',
        '    **Minden** akció',
        '',
        '    - cipők',
        '  Description (ro): Toate reducerile',
        '1.1 Cipők',
        '  Name (hu): Cipők',
        '  Name (ro): Pantofi',
        '1.1.1 Tornacipők',
        '  Name (hu): Tornacipők',
        '  Name (ro): Adidași',
        '',
        'Note: "Main > Női > Akció (id:15)" already has the name of new collection 1.',
    ]));
});

it('renders a group given by default, hidden collections without a period and kept out of the header, and no notes', function () {
    $draft = new CollectionDraft(
        parent: null,
        group: $this->group,
        visible: false,
        displayInHeader: false,
        startsAt: null,
        endsAt: null,
        channels: collect(),
        customerGroups: collect([$this->retail]),
        collections: [new NewCollection('1', null, ['hu' => 'Ajándékok', 'ro' => 'Cadouri'])],
        notes: [],
        defaults: ['collection_group', 'starts_at', 'ends_at'],
        textAttributes: app(CollectionDraftFactory::class)->textAttributes(),
    );

    expect($this->summary->render($draft))->toBe(implode("\n", [
        "Collection Group: Main (id:{$this->group->id}) (default)",
        'Storefront: Hidden: disabled in every channel',
        'Channels: None',
        "Customer Groups: Retail (id:{$this->retail->id})",
        'Display in header: No',
        '',
        '1 Ajándékok',
        '  Name (hu): Ajándékok',
        '  Name (ro): Cadouri',
    ]));
});

it('renders a given start and end with their timezone after the customer groups', function () {
    config(['app.timezone' => 'Europe/Bucharest']);

    $draft = new CollectionDraft(
        parent: null,
        group: $this->group,
        visible: true,
        displayInHeader: true,
        startsAt: CarbonImmutable::parse('2026-12-19 00:00:00', 'Europe/Bucharest'),
        endsAt: CarbonImmutable::parse('2026-12-25 23:59:59', 'Europe/Bucharest'),
        channels: collect([$this->webstore]),
        customerGroups: collect([$this->retail]),
        collections: [new NewCollection('1', null, ['hu' => 'Ajándékok', 'ro' => 'Cadouri'])],
        notes: [],
        defaults: ['collection_group', 'visible', 'display_in_header'],
        textAttributes: app(CollectionDraftFactory::class)->textAttributes(),
    );

    expect($this->summary->render($draft))->toBe(implode("\n", [
        "Collection Group: Main (id:{$this->group->id}) (default)",
        'Storefront: Visible (default)',
        "Channels: Webstore (id:{$this->webstore->id}) (default)",
        "Customer Groups: Retail (id:{$this->retail->id}) (default)",
        'Start Date: 2026-12-19 00:00:00 EET',
        'End Date: 2026-12-25 23:59:59 EET',
        'Display in header: Yes (default)',
        '',
        '1 Ajándékok',
        '  Name (hu): Ajándékok',
        '  Name (ro): Cadouri',
    ]));
});

it('renders the heading, a multi-line description and the SEO texts in the edit page\'s order, labelled with their group outside the name\'s', function () {
    $this->setUpLunarFrontendCollectionAttributes();

    $texts = [
        'collection-meta-keywords' => ['hu' => 'ajándék, ajándékötlet', 'ro' => 'cadouri, idei de cadouri'],
        'collection-meta-title' => ['hu' => 'Ajándékok minden alkalomra | Webáruház', 'ro' => 'Cadouri pentru orice ocazie | Magazin'],
        'description' => ['hu' => "**Ajándékötletek** minden alkalomra.\n\n- születésnap\n- karácsony", 'ro' => 'Idei de *cadouri* pentru orice ocazie.'],
        'collection-meta-description' => ['hu' => 'Ajándékötletek születésnapra, névnapra és karácsonyra.', 'ro' => 'Idei de cadouri pentru zile de naștere și Crăciun.'],
        'heading' => ['hu' => 'Ajándékok minden alkalomra', 'ro' => 'Cadouri pentru orice ocazie'],
    ];

    $draft = new CollectionDraft(
        parent: null,
        group: $this->group,
        visible: true,
        displayInHeader: true,
        startsAt: null,
        endsAt: null,
        channels: collect([$this->webstore]),
        customerGroups: collect([$this->retail]),
        collections: [new NewCollection('1', null, ['hu' => 'Ajándékok', 'ro' => 'Cadouri'], $texts, $texts)],
        notes: [],
        defaults: ['collection_group', 'visible', 'display_in_header', 'starts_at', 'ends_at'],
        textAttributes: app(CollectionDraftFactory::class)->textAttributes(),
    );

    expect($this->summary->render($draft))->toEndWith(implode("\n", [
        '',
        '1 Ajándékok',
        '  Name (hu): Ajándékok',
        '  Name (ro): Cadouri',
        '  Heading (hu): Ajándékok minden alkalomra',
        '  Heading (ro): Cadouri pentru orice ocazie',
        '  Description (hu):',
        '    **Ajándékötletek** minden alkalomra.',
        '',
        '    - születésnap',
        '    - karácsony',
        '  Description (ro): Idei de *cadouri* pentru orice ocazie.',
        '  SEO › Title (hu): Ajándékok minden alkalomra | Webáruház',
        '  SEO › Title (ro): Cadouri pentru orice ocazie | Magazin',
        '  SEO › Description (hu): Ajándékötletek születésnapra, névnapra és karácsonyra.',
        '  SEO › Description (ro): Idei de cadouri pentru zile de naștere și Crăciun.',
        '  SEO › Keywords (hu): ajándék, ajándékötlet',
        '  SEO › Keywords (ro): cadouri, idei de cadouri',
    ]))
        ->toStartWith("Collection Group: Main (id:{$this->group->id}) (default)\n");
});

it('renders the summary in the app locale', function () {
    app()->setLocale('hu');

    $draft = new CollectionDraft(
        parent: null,
        group: $this->group,
        visible: true,
        displayInHeader: true,
        startsAt: null,
        endsAt: null,
        channels: collect([$this->webstore]),
        customerGroups: collect([$this->retail]),
        collections: [new NewCollection('1', null, ['hu' => 'Ajándékok', 'ro' => 'Cadouri'])],
        notes: [],
        defaults: ['collection_group', 'visible', 'display_in_header', 'starts_at', 'ends_at'],
        textAttributes: app(CollectionDraftFactory::class)->textAttributes(),
    );

    expect($this->summary->render($draft))->toStartWith("Gyűjteménycsoport: Main (id:{$this->group->id}) (alapértelmezett)\nWebáruház: Látható (alapértelmezett)")
        ->toContain(': Létrehozáskor (alapértelmezett)')
        ->toContain(': Nincs vége (alapértelmezett)')
        ->toContain("\n1 Ajándékok\n  Név (hu): Ajándékok\n  Név (ro): Cadouri");
});
