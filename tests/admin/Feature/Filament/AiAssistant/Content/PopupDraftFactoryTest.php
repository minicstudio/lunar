<?php

use Carbon\CarbonImmutable;
use Lunar\Content\Support\AiAssistant\ContentBlockDraft;
use Lunar\Content\Support\AiAssistant\ContentBlockSummary;
use Lunar\Content\Support\AiAssistant\InvalidContentRequest;
use Lunar\Content\Support\AiAssistant\PopupDraftFactory;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));

    $this->title = ['hu=Téli akció', 'ro=Reduceri de iarnă'];
});

/**
 * The popup the arguments describe.
 *
 * @param  array<string, mixed>  $params
 */
function popupFactoryTestMake(array $params): ContentBlockDraft
{
    return app(PopupDraftFactory::class)->make($params);
}

/**
 * The problems of a refused request.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function popupFactoryTestProblems(array $params): array
{
    try {
        popupFactoryTestMake($params);
    } catch (InvalidContentRequest $invalid) {
        return $invalid->problems;
    }

    throw new RuntimeException('The request was accepted.');
}

it('builds a product page popup with a discount code and a button, as the admin stores it', function () {
    $draft = popupFactoryTestMake([
        'title' => $this->title,
        'body' => ['hu=Minden **10%** olcsóbb', 'ro=Totul cu **10%** mai ieftin'],
        'discount_code' => 'WINTER10',
        'button_label' => ['hu=Vásárlás', 'ro=Cumpără'],
        'button_url' => 'https://shop.test/winter',
        'pages' => ['Product'],
        'delay_seconds' => '10',
        'width_percentage' => 80,
        'show_once' => false,
        'sort_order' => 2,
        'starts_at' => '2026-12-05',
        'ends_at' => '2026-12-24 20:00',
    ]);

    expect($draft->type)->toBe('popup')
        ->and($draft->data)->toBe([
            'title' => ['hu' => 'Téli akció', 'ro' => 'Reduceri de iarnă'],
            'body' => ['hu' => '<p>Minden <strong>10%</strong> olcsóbb</p>', 'ro' => '<p>Totul cu <strong>10%</strong> mai ieftin</p>'],
            'discount_code' => 'WINTER10',
            'cta_label' => ['hu' => 'Vásárlás', 'ro' => 'Cumpără'],
            'cta_url' => 'https://shop.test/winter',
            'display_on' => ['product'],
            'delay_seconds' => 10,
            'width_percentage' => 80,
            'show_once' => false,
        ])
        ->and($draft->isActive)->toBeTrue()
        ->and($draft->sortOrder)->toBe(2)
        ->and($draft->startsAt->format('Y-m-d H:i:s'))->toBe('2026-12-05 00:00:00')
        ->and($draft->endsAt->format('Y-m-d H:i:s'))->toBe('2026-12-24 20:00:00');
});

it('fills in the defaults of the admin form and marks them in the summary', function () {
    $draft = popupFactoryTestMake(['title' => $this->title, 'body' => ['hu=Szia', 'ro=Salut']]);

    expect($draft->data)->toBe([
        'title' => ['hu' => 'Téli akció', 'ro' => 'Reduceri de iarnă'],
        'body' => ['hu' => '<p>Szia</p>', 'ro' => '<p>Salut</p>'],
        'discount_code' => null,
        'cta_label' => null,
        'cta_url' => null,
        'display_on' => ['home', 'collection', 'product', 'search', 'cart', 'checkout', 'blog', 'other'],
        'delay_seconds' => 5,
        'width_percentage' => 60,
        'show_once' => true,
    ])
        ->and($draft->isActive)->toBeTrue()
        ->and($draft->sortOrder)->toBe(0)
        ->and($draft->startsAt)->toBeNull()
        ->and($draft->endsAt)->toBeNull()
        ->and(app(ContentBlockSummary::class)->render($draft))->toBe(implode("\n", [
            'Title (hu): Téli akció',
            'Title (ro): Reduceri de iarnă',
            'Body (hu): Szia',
            'Body (ro): Salut',
            'Show On Pages: Homepage, Collection / list pages, Product pages, Search results, Cart, Checkout, Blog, Other pages (default)',
            'Delay (seconds): 5 (default)',
            'Popup Width: 60% (default)',
            'Show Once: Yes (default)',
            'Active: Yes (default)',
            'Sort Order: 0 (default)',
            'Starts At: Immediately (default)',
            'Ends At: No end (default)',
        ]));
});

it('shows the button and the chosen pages in the summary', function () {
    $draft = popupFactoryTestMake([
        'title' => $this->title,
        'button_label' => ['hu=Vásárlás', 'ro=Cumpără'],
        'button_url' => 'https://shop.test/winter',
        'pages' => ['product', 'home', 'product'],
    ]);

    expect($draft->data['display_on'])->toBe(['home', 'product'])
        ->and(app(ContentBlockSummary::class)->render($draft))
        ->toContain("Button Label (hu): Vásárlás\nButton Label (ro): Cumpără\nButton URL: https://shop.test/winter\nShow On Pages: Homepage, Product pages\n");
});

it('refuses a popup the assistant must ask about or fix', function (array $params, string $problem) {
    expect(popupFactoryTestProblems(['title' => $this->title, ...$params]))->toContain($problem);
})->with([
    'no title' => [['title' => null], 'title is missing: write it from what the user asked for, in every shop language (hu (default), ro), or ask the user what it should say.'],
    'a title that is too long' => [['title' => ['hu='.str_repeat('a', 256), 'ro=b']], 'title in hu must be at most 255 characters.'],
    'a body without a translation' => [['body' => ['hu=Szia']], 'body has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'a discount code that is too long' => [['discount_code' => str_repeat('A', 101)], 'discount_code must be at most 100 characters.'],
    'a button label without a URL' => [['button_label' => ['hu=Vásárlás', 'ro=Cumpără']], 'The button needs a URL (button_url) as well as its label: ask the user for the address; never make one up.'],
    'a button URL without a label' => [['button_url' => 'https://shop.test'], 'The button needs a label (button_label) as well as its URL: word one from what the user asked for, in every shop language.'],
    'a script button URL' => [['button_url' => 'javascript:alert(1)', 'button_label' => ['hu=X', 'ro=X']], 'button_url "javascript:alert(1)" must be an absolute http or https address, such as https://example.com/sale: ask the user for the full address.'],
    'a relative button URL' => [['button_url' => '/sale', 'button_label' => ['hu=X', 'ro=X']], 'button_url "/sale" must be an absolute http or https address, such as https://example.com/sale: ask the user for the full address.'],
    'a button label that is too long' => [['button_url' => 'https://shop.test', 'button_label' => ['hu=X', 'ro='.str_repeat('a', 101)]], 'button_label in ro must be at most 100 characters.'],
    'an unknown page type' => [['pages' => ['product', 'landing']], 'pages: "landing" is not a page type. Page types: home, collection, product, search, cart, checkout, blog, other.'],
    'a negative delay' => [['delay_seconds' => -1], 'delay_seconds must be a whole number of 0 or more.'],
    'a width below 30' => [['width_percentage' => 29], 'width_percentage must be a whole number from 30 to 100.'],
    'a width above 100' => [['width_percentage' => 120], 'width_percentage must be a whole number from 30 to 100.'],
    'show once that is not a boolean' => [['show_once' => 'often'], 'show_once must be true or false.'],
    'a negative sort order' => [['sort_order' => -2], 'sort_order must be a whole number of 0 or more.'],
    'an end before the start' => [['starts_at' => '2026-12-10', 'ends_at' => '2026-12-01'], 'The end (2026-12-01 23:59) must be after the start (2026-12-10 00:00).'],
]);

it('reports every problem of a request in one refusal', function () {
    expect(popupFactoryTestProblems([
        'title' => $this->title,
        'button_label' => ['hu=Vásárlás', 'ro=Cumpără'],
        'width_percentage' => 120,
    ]))->toBe([
        'The button needs a URL (button_url) as well as its label: ask the user for the address; never make one up.',
        'width_percentage must be a whole number from 30 to 100.',
    ]);
});
