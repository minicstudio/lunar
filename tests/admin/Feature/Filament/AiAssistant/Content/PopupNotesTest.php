<?php

use Carbon\CarbonImmutable;
use Lunar\Content\Models\ContentBlock;
use Lunar\Content\Support\AiAssistant\ContentBlockSummary;
use Lunar\Content\Support\AiAssistant\PopupDraftFactory;
use Lunar\Models\Discount;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));

    $this->title = ['hu=Téli akció', 'ro=Reduceri de iarnă'];
});

/**
 * An existing popup, as the admin stores it.
 *
 * @param  array<int, string>  $pages
 */
function notesTestPopup(array $pages, int $sortOrder = 0, ?string $startsAt = null, ?string $endsAt = null, bool $active = true): ContentBlock
{
    return ContentBlock::query()->create([
        'type' => 'popup',
        'data' => ['title' => ['hu' => 'Hírlevél', 'en' => 'Newsletter'], 'display_on' => $pages, 'delay_seconds' => 5, 'width_percentage' => 60, 'show_once' => true],
        'is_active' => $active,
        'sort_order' => $sortOrder,
        'starts_at' => $startsAt,
        'ends_at' => $endsAt,
    ]);
}

/**
 * The notes of the popup the arguments describe.
 *
 * @param  array<string, mixed>  $params
 * @return array<int, string>
 */
function notesTestNotes(array $params): array
{
    return app(PopupDraftFactory::class)->make($params)->notes;
}

it('notes an active popup on the same pages that shows instead of the new one', function () {
    $newsletter = notesTestPopup(['home', 'product', 'cart']);
    $draft = app(PopupDraftFactory::class)->make(['title' => $this->title, 'pages' => ['product', 'cart', 'checkout']]);

    expect($draft->notes)->toBe(["\"Newsletter\" (id:{$newsletter->id}) shows instead of this popup on these pages while both are active: Product pages, Cart."])
        ->and(app(ContentBlockSummary::class)->render($draft))->toEndWith("\nNote: \"Newsletter\" (id:{$newsletter->id}) shows instead of this popup on these pages while both are active: Product pages, Cart.");
});

it('notes an active popup the new one shows instead of', function () {
    $newsletter = notesTestPopup(['home'], sortOrder: 5);

    expect(notesTestNotes(['title' => $this->title, 'pages' => ['home'], 'sort_order' => 1]))
        ->toBe(["This popup shows instead of \"Newsletter\" (id:{$newsletter->id}) on these pages while both are active: Homepage."]);
});

it('notes nothing when the popups never show on the same page at the same time', function (Closure $existing, array $params) {
    $existing();

    expect(notesTestNotes(['title' => $this->title, ...$params]))->toBe([]);
})->with([
    'other pages' => [fn () => notesTestPopup(['home', 'cart']), ['pages' => ['product']]],
    'the other popup is inactive' => [fn () => notesTestPopup(['product'], active: false), ['pages' => ['product']]],
    'the new popup is inactive' => [fn () => notesTestPopup(['product']), ['pages' => ['product'], 'active' => false]],
    'the other popup has ended' => [fn () => notesTestPopup(['product'], endsAt: '2026-11-30 23:59:59'), ['pages' => ['product']]],
    'the other popup ends before the new one starts' => [fn () => notesTestPopup(['product'], endsAt: '2026-12-04 23:59:59'), ['pages' => ['product'], 'starts_at' => '2026-12-05']],
    'the other popup starts after the new one ends' => [fn () => notesTestPopup(['product'], startsAt: '2026-12-20 00:00:00'), ['pages' => ['product'], 'ends_at' => '2026-12-10']],
]);

it('notes a popup whose dates overlap the new one\'s', function (Closure $existing, array $params) {
    $existing();

    expect(notesTestNotes(['title' => $this->title, 'pages' => ['product'], ...$params]))->toHaveCount(1);
})->with([
    'the other popup ends after the new one starts' => [fn () => notesTestPopup(['product'], endsAt: '2026-12-06 00:00:00'), ['starts_at' => '2026-12-05']],
    'the other popup starts before the new one ends' => [fn () => notesTestPopup(['product'], startsAt: '2026-12-08 00:00:00'), ['ends_at' => '2026-12-10']],
    'the other popup starts later and the new one has no end' => [fn () => notesTestPopup(['product'], startsAt: '2027-01-01 00:00:00'), []],
]);

it('names the discount whose coupon is the popup code', function () {
    $discount = Discount::factory()->create(['name' => 'Winter sale', 'coupon' => 'WINTER10']);
    $draft = app(PopupDraftFactory::class)->make(['title' => $this->title, 'discount_code' => 'winter10']);

    expect($draft->notes)->toBe([])
        ->and(app(ContentBlockSummary::class)->render($draft))->toContain("\nDiscount Code: winter10 (Winter sale, id:{$discount->id})\n");
});

it('notes a popup code that no discount uses', function () {
    Discount::factory()->create(['name' => 'Winter sale', 'coupon' => 'WINTER10']);
    $draft = app(PopupDraftFactory::class)->make(['title' => $this->title, 'discount_code' => 'SPRING5']);

    expect($draft->notes)->toBe(['No discount uses the code SPRING5.'])
        ->and(app(ContentBlockSummary::class)->render($draft))->toContain("\nDiscount Code: SPRING5\n")
        ->toEndWith("\nNote: No discount uses the code SPRING5.");
});

it('creates nothing and returns the new summary when an overlapping popup appeared before the approval', function () {
    $tool = $this->createPopupTool();
    $staff = $this->makeContentStaff();
    $params = ['title' => $this->title, 'pages' => ['product']];

    $summary = $tool->prepare($params, $this->toolContext($staff));
    $newsletter = notesTestPopup(['product']);

    $result = $tool->executeApproved($params, $this->toolContext($staff, $summary));
    $note = "Note: \"Newsletter\" (id:{$newsletter->id}) shows instead of this popup on these pages while both are active: Product pages.";

    expect($summary)->not->toContain('Note:')
        ->and($result)->toStartWith("The popup was not created:\n- It would no longer create what the user approved.")
        ->and($result)->toEndWith("\n{$note}")
        ->and(ContentBlock::query()->pluck('id')->all())->toBe([$newsletter->id]);
});
