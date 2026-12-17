<?php

use Illuminate\Support\Facades\Cache;
use Lunar\Content\Filament\Resources\PopupResource;
use Lunar\Content\Models\ContentBlock;
use Lunar\Content\Support\AiAssistant\PopupDraftFactory;
use Lunar\Content\Support\PopupDisplayPages;
use Lunar\Models\Discount;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;
use Spatie\Activitylog\Models\Activity;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();

    $this->tool = $this->createPopupTool();
    $this->staff = $this->makeContentStaff();
    $this->params = [
        'title' => ['hu=Téli akció', 'ro=Reduceri de iarnă'],
        'body' => ['hu=Minden **10%** olcsóbb', 'ro=Totul cu **10%** mai ieftin'],
        'discount_code' => 'WINTER10',
        'pages' => ['product'],
        'delay_seconds' => 10,
    ];

    Discount::factory()->create(['name' => 'Winter sale', 'coupon' => 'WINTER10']);
});

it('creates the approved popup exactly as summarized, for the storefront to show on its pages', function () {
    Cache::put('content.popups', collect(), 300);

    $message = 'Popup a termékoldalakon WINTER10 kóddal';
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff, userMessage: $message));
    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary, userMessage: $message));

    $popup = ContentBlock::query()->sole();
    $storefront = ContentBlock::query()->ofType('popup')->active()->ordered()->get()
        ->filter(fn (ContentBlock $block): bool => PopupDisplayPages::matches($block->data['display_on'] ?? [], 'shop.product.show'));
    [, $created] = Activity::query()->where('log_name', 'ai-assistant')->orderBy('id')->get()->all();

    expect($summary)->toContain("\nDiscount Code: WINTER10 (Winter sale, id:")
        ->and($popup->type)->toBe('popup')
        ->and($popup->data)->toBe(app(PopupDraftFactory::class)->make($this->params)->data)
        ->and($popup->data['display_on'])->toBe(['product'])
        ->and($popup->data['delay_seconds'])->toBe(10)
        ->and($popup->data['width_percentage'])->toBe(60)
        ->and($popup->data['show_once'])->toBeTrue()
        ->and($popup->is_active)->toBeTrue()
        ->and($popup->created_by_ai)->toBeTrue()
        ->and($storefront->modelKeys())->toBe([$popup->id])
        ->and(PopupDisplayPages::matches($popup->data['display_on'], 'shop.home'))->toBeFalse()
        ->and(Cache::has('content.popups'))->toBeFalse()
        ->and($result)->toBe("Created the popup (id:{$popup->id}). Admin link: ".PopupResource::getUrl('edit', ['record' => $popup], panel: 'lunar'))
        ->and($created->description)->toBe('created')
        ->and($created->subject->is($popup))->toBeTrue()
        ->and($created->causer->is($this->staff))->toBeTrue()
        ->and($created->properties->only(['tool', 'prompt', 'arguments'])->all())->toBe([
            'tool' => 'create_popup',
            'prompt' => $message,
            'arguments' => $this->params,
        ]);
});

it('refuses staff who may not manage content and creates nothing', function () {
    $staff = $this->makeContentStaff(canManageContent: false);

    expect(fn () => $this->tool->prepare($this->params, $this->toolContext($staff)))
        ->toThrow('The popup was not created: this user may not manage content (it needs the content:manage permission).')
        ->and($this->tool->executeApproved($this->params, $this->toolContext($staff, 'any summary')))
        ->toStartWith('The popup was not created: this user may not manage content')
        ->and(ContentBlock::query()->count())->toBe(0);
});
