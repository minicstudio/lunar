<?php

use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\DiscountResource;
use Lunar\Admin\Filament\Resources\DiscountResource\Pages\ListDiscounts;
use Lunar\DiscountTypes\AdvancedAmountOff;
use Lunar\Models\Discount;
use Lunar\Tests\Admin\Feature\Filament\TestCase;

use function Pest\Laravel\get;

uses(TestCase::class)
    ->group('resource.discount');

beforeEach(function () {
    $this->asStaff();
});

it('can list discounts', function () {
    get(
        DiscountResource::getUrl('index')
    )->assertSuccessful();
});

it('can create a discount', function () {
    $discount = Discount::factory()->create();
    Livewire::test(
        ListDiscounts::class
    )->callAction('create', [
        'name' => 'Discount A',
        'handle' => 'discount_a',
        'starts_at' => now(),
        'type' => AdvancedAmountOff::class,
    ])->assertHasNoErrors();
});

it('shows the AI badge only for discounts the assistant created, and sorts them first', function () {
    $manual = Discount::factory()->create(['name' => 'Manual']);
    $fromChat = Discount::factory()->create(['name' => 'From chat', 'created_by_ai' => true]);

    Livewire::test(ListDiscounts::class)
        ->assertTableColumnStateSet('created_by_ai', 'AI', $fromChat)
        ->assertTableColumnStateSet('created_by_ai', '', $manual)
        ->sortTable('created_by_ai', 'desc')
        ->assertCanSeeTableRecords([$fromChat, $manual], inOrder: true);
});
