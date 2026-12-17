<?php

use Carbon\CarbonImmutable;
use Lunar\Content\Support\AiAssistant\ContentBlockDraft;
use Lunar\Content\Support\AiAssistant\ContentBlockSummary;
use Lunar\Content\Support\AiAssistant\SummaryLine;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();
});

/**
 * An announcement draft built by hand, with its translations out of the shop's language order.
 */
function summaryTestDraft(): ContentBlockDraft
{
    return new ContentBlockDraft(
        type: 'announcement',
        data: [],
        isActive: true,
        sortOrder: 0,
        startsAt: null,
        endsAt: CarbonImmutable::parse('2026-12-20 23:59:59', 'UTC'),
        lines: [
            new SummaryLine('lunarpanel.content::announcement.form.text.label', ['ro' => 'Livrare **gratuită**', 'hu' => "**Ingyenes** szállítás\n300 lej felett"]),
            new SummaryLine('lunarpanel.content::announcement.form.bg_color.label', '#4f46e5', isDefault: true),
            new SummaryLine('lunarpanel.content::announcement.form.is_closable.label', false, isDefault: true),
            new SummaryLine('lunarpanel.content::announcement.form.is_active.label', true),
            new SummaryLine('lunarpanel.content::announcement.form.sort_order.label', 0, isDefault: true),
            new SummaryLine('lunarpanel.content::announcement.form.starts_at.label', null, isDefault: true, whenEmpty: 'immediately'),
            new SummaryLine('lunarpanel.content::announcement.form.ends_at.label', CarbonImmutable::parse('2026-12-20 23:59:59', 'UTC')),
        ],
        notes: ['Check the colours.'],
    );
}

it('renders every setting, each translation in the shop language order, the defaults and the notes', function () {
    expect(app(ContentBlockSummary::class)->render(summaryTestDraft()))->toBe(implode("\n", [
        'Banner Text (hu):',
        '  **Ingyenes** szállítás',
        '  300 lej felett',
        'Banner Text (ro): Livrare **gratuită**',
        'Background Color: #4f46e5 (default)',
        'Closable: No (default)',
        'Active: Yes',
        'Sort Order: 0 (default)',
        'Starts At: Immediately (default)',
        'Ends At: 2026-12-20 23:59:59 UTC',
        'Note: Check the colours.',
    ]));
});

it('renders the labels in the app locale', function () {
    app()->setLocale('hu');

    expect(app(ContentBlockSummary::class)->render(summaryTestDraft()))
        ->toContain("Bezárható: Nem (alapértelmezett)\n")
        ->toContain("Kezdés: Azonnal (alapértelmezett)\n")
        ->toEndWith('Megjegyzés: Check the colours.');
});
