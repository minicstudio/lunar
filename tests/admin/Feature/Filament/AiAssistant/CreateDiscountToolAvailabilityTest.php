<?php

use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Livewire\Livewire;
use Lunar\Admin\Database\State\EnsureAiAssistantPermissions;
use Lunar\Admin\Filament\Pages\AiAssistantSettingsPage;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Minic\LaravelAiAssistant\Models\AiAssistantSettings;
use Minic\LaravelAiAssistant\Support\ToolRegistry;

uses(TestCase::class);

beforeEach(function () {
    (new EnsureAiAssistantPermissions)->run();
    $this->setUpDiscountShop();

    Filament::setCurrentPanel(Filament::getPanel('lunar'));
});

it('offers create_discount to staff who manage discounts and to admins once changes are allowed', function () {
    $settings = AiAssistantSettings::instance();
    $settings->update(['write_tools_enabled' => true]);
    $registry = app(ToolRegistry::class);

    expect($registry->writeToolsFor($this->makeDiscountStaff(), $settings))->toHaveKey(CreateDiscountTool::NAME)
        ->and($registry->writeToolsFor($this->makeAiStaff(admin: true), $settings))->toHaveKey(CreateDiscountTool::NAME)
        ->and($registry->writeToolsFor($this->makeDiscountStaff(canManageDiscounts: false), $settings))->not->toHaveKey(CreateDiscountTool::NAME);
});

it('offers no write tool while changes are not allowed, as by default', function () {
    $settings = AiAssistantSettings::instance();

    expect($settings->write_tools_enabled)->toBeFalse()
        ->and(app(ToolRegistry::class)->writeToolsFor($this->makeAiStaff(admin: true), $settings))->toBe([]);
});

it('keeps create_discount out of the tools to enable', function () {
    $registry = app(ToolRegistry::class);

    expect($registry->hasWriteTools())->toBeTrue()
        ->and($registry->writeTools())->toHaveKey(CreateDiscountTool::NAME)
        ->and($registry->all())->not->toHaveKey(CreateDiscountTool::NAME)
        ->and($registry->writeTools()[CreateDiscountTool::NAME]->label())->toBe('Create discount');
});

it('shows the switch for changes on the settings page and saves it', function () {
    $this->actingAs($this->makeAiStaff(admin: true), 'staff');

    Livewire::test(AiAssistantSettingsPage::class)
        ->assertFormFieldExists('write_tools_enabled')
        ->assertFormFieldExists('enabled_tools', fn (CheckboxList $field): bool => ! array_key_exists(CreateDiscountTool::NAME, $field->getOptions()))
        ->fillForm(['write_tools_enabled' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(AiAssistantSettings::instance()->write_tools_enabled)->toBeTrue();
});
