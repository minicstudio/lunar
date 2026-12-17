<?php

use Carbon\CarbonImmutable;
use Lunar\Content\Support\AiAssistant\AnnouncementDraftFactory;
use Lunar\Content\Support\AiAssistant\ContentBlockDraft;
use Lunar\Content\Support\AiAssistant\ContentBlockSummary;
use Lunar\Content\Support\AiAssistant\InvalidContentRequest;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));

    config([
        'lunar.content.announcement_default_bg_color' => '#4F46E5',
        'lunar.content.announcement_default_text_color' => '#ffffff',
    ]);

    $this->text = ['hu=**Ingyenes** szállítás 300 lej felett', 'ro=Livrare **gratuită** peste 300 lei'];
});

/**
 * The announcement the arguments describe.
 *
 * @param  array<string, mixed>  $params
 */
function announcementFactoryTestMake(array $params): ContentBlockDraft
{
    return app(AnnouncementDraftFactory::class)->make($params);
}

/**
 * The problems of a refused request.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function announcementFactoryTestProblems(array $params): array
{
    try {
        announcementFactoryTestMake($params);
    } catch (InvalidContentRequest $invalid) {
        return $invalid->problems;
    }

    throw new RuntimeException('The request was accepted.');
}

it('builds a closable red banner with a link and an end date', function () {
    $draft = announcementFactoryTestMake([
        'text' => $this->text,
        'link_url' => 'https://shop.test/sale',
        'link_label' => ['hu=Vásárlás', 'ro=Cumpără'],
        'background_color' => '#DC2626',
        'text_color' => '#FFF',
        'closable' => true,
        'active' => false,
        'sort_order' => 3,
        'starts_at' => '2026-12-05',
        'ends_at' => '2026-12-06 18:30',
    ]);

    expect($draft->type)->toBe('announcement')
        ->and($draft->data)->toBe([
            'text' => ['hu' => '<p><strong>Ingyenes</strong> szállítás 300 lej felett</p>', 'ro' => '<p>Livrare <strong>gratuită</strong> peste 300 lei</p>'],
            'link_url' => 'https://shop.test/sale',
            'link_label' => ['hu' => 'Vásárlás', 'ro' => 'Cumpără'],
            'bg_color' => '#dc2626',
            'text_color' => '#fff',
            'is_closable' => true,
        ])
        ->and($draft->isActive)->toBeFalse()
        ->and($draft->sortOrder)->toBe(3)
        ->and($draft->startsAt->format('Y-m-d H:i:s'))->toBe('2026-12-05 00:00:00')
        ->and($draft->endsAt->format('Y-m-d H:i:s'))->toBe('2026-12-06 18:30:00');
});

it('fills in the defaults of the admin form and marks them in the summary', function () {
    $draft = announcementFactoryTestMake(['text' => $this->text]);

    expect($draft->data)->toBe([
        'text' => ['hu' => '<p><strong>Ingyenes</strong> szállítás 300 lej felett</p>', 'ro' => '<p>Livrare <strong>gratuită</strong> peste 300 lei</p>'],
        'link_url' => null,
        'link_label' => null,
        'bg_color' => '#4F46E5',
        'text_color' => '#ffffff',
        'is_closable' => false,
    ])
        ->and($draft->isActive)->toBeTrue()
        ->and($draft->sortOrder)->toBe(0)
        ->and($draft->startsAt)->toBeNull()
        ->and($draft->endsAt)->toBeNull()
        ->and(app(ContentBlockSummary::class)->render($draft))->toBe(implode("\n", [
            'Banner Text (hu): **Ingyenes** szállítás 300 lej felett',
            'Banner Text (ro): Livrare **gratuită** peste 300 lei',
            'Background Color: #4F46E5 (default)',
            'Text Color: #ffffff (default)',
            'Closable: No (default)',
            'Active: Yes (default)',
            'Sort Order: 0 (default)',
            'Starts At: Immediately (default)',
            'Ends At: No end (default)',
        ]));
});

it('shows the link in the summary when one is given', function () {
    $draft = announcementFactoryTestMake([
        'text' => $this->text,
        'link_url' => 'https://shop.test/sale',
        'link_label' => ['hu=Vásárlás', 'ro=Cumpără'],
        'ends_at' => '2026-12-20',
    ]);

    expect(app(ContentBlockSummary::class)->render($draft))
        ->toContain("Link URL: https://shop.test/sale\nLink Label (hu): Vásárlás\nLink Label (ro): Cumpără\n")
        ->toEndWith('Ends At: 2026-12-20 23:59:59 UTC');
});

it('refuses an announcement the assistant must ask about or fix', function (array $params, string $problem) {
    expect(announcementFactoryTestProblems(['text' => $this->text, ...$params]))->toContain($problem);
})->with([
    'no text' => [['text' => null], 'text is missing: write it from what the user asked for, in every shop language (hu (default), ro), or ask the user what it should say.'],
    'a missing translation' => [['text' => ['hu=Ingyenes szállítás']], 'text has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.'],
    'a link label without a URL' => [['link_label' => ['hu=Vásárlás', 'ro=Cumpără']], 'The link needs a URL (link_url) as well as its label: ask the user for the address; never make one up.'],
    'a link URL without a label' => [['link_url' => 'https://shop.test/sale'], 'The link needs a label (link_label) as well as its URL: word one from what the user asked for, in every shop language.'],
    'a script URL' => [['link_url' => 'javascript:alert(1)', 'link_label' => ['hu=X', 'ro=X']], 'link_url "javascript:alert(1)" must be an absolute http or https address, such as https://example.com/sale: ask the user for the full address.'],
    'a relative URL' => [['link_url' => '/sale', 'link_label' => ['hu=X', 'ro=X']], 'link_url "/sale" must be an absolute http or https address, such as https://example.com/sale: ask the user for the full address.'],
    'a URL that is too long' => [['link_url' => 'https://shop.test/'.str_repeat('a', 2040), 'link_label' => ['hu=X', 'ro=X']], 'link_url must be at most 2048 characters.'],
    'a link label that is too long' => [['link_url' => 'https://shop.test', 'link_label' => ['hu='.str_repeat('a', 101), 'ro=X']], 'link_label in hu must be at most 100 characters.'],
    'a colour name' => [['background_color' => 'red'], 'background_color "red" must be a hex colour code such as #dc2626: convert colour names to hex codes yourself.'],
    'a text colour that is not hex' => [['text_color' => '#ggg'], 'text_color "#ggg" must be a hex colour code such as #dc2626: convert colour names to hex codes yourself.'],
    'closable that is not a boolean' => [['closable' => 'sometimes'], 'closable must be true or false.'],
    'a negative sort order' => [['sort_order' => -1], 'sort_order must be a whole number of 0 or more.'],
    'an end before the start' => [['starts_at' => '2026-12-10', 'ends_at' => '2026-12-01'], 'The end (2026-12-01 23:59) must be after the start (2026-12-10 00:00).'],
    'an end in the past' => [['ends_at' => '2026-11-30'], 'The end (2026-11-30 23:59) must be after the start (now, when it is created).'],
    'a date that cannot be read' => [['starts_at' => '2026-02-30'], 'starts_at "2026-02-30" is not a date: use YYYY-MM-DD or YYYY-MM-DD HH:MM.'],
]);

it('reports every problem of a request in one refusal', function () {
    expect(announcementFactoryTestProblems([
        'text' => ['hu=Ingyenes szállítás'],
        'link_label' => ['hu=Vásárlás', 'ro=Cumpără'],
        'background_color' => 'red',
        'sort_order' => -1,
    ]))->toBe([
        'text has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.',
        'The link needs a URL (link_url) as well as its label: ask the user for the address; never make one up.',
        'background_color "red" must be a hex colour code such as #dc2626: convert colour names to hex codes yourself.',
        'sort_order must be a whole number of 0 or more.',
    ]);
});
