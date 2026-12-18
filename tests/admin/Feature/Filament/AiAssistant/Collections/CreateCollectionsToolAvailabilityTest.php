<?php

use Filament\Facades\Filament;
use Lunar\Admin\Database\State\EnsureAiAssistantPermissions;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CreateCollectionsTool;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Minic\LaravelAiAssistant\Models\AiAssistantSettings;
use Minic\LaravelAiAssistant\Support\ToolRegistry;

uses(TestCase::class);

beforeEach(function () {
    (new EnsureAiAssistantPermissions)->run();
    $this->setUpCollectionShop();

    Filament::setCurrentPanel(Filament::getPanel('lunar'));
});

it('offers create_collections to staff who manage collections and to admins once changes are allowed', function () {
    $settings = AiAssistantSettings::instance();
    $settings->update(['write_tools_enabled' => true]);
    $registry = app(ToolRegistry::class);

    expect($registry->writeToolsFor($this->makeCollectionStaff(), $settings))->toHaveKey(CreateCollectionsTool::NAME)
        ->and($registry->writeToolsFor($this->makeAiStaff(admin: true), $settings))->toHaveKeys([CreateCollectionsTool::NAME, CreateDiscountTool::NAME])
        ->and($registry->writeToolsFor($this->makeCollectionStaff(canManageCollections: false), $settings))->not->toHaveKey(CreateCollectionsTool::NAME);
});

it('keeps offering create_discount to discount staff only', function () {
    $settings = AiAssistantSettings::instance();
    $settings->update(['write_tools_enabled' => true]);
    $registry = app(ToolRegistry::class);

    expect(array_keys($registry->writeToolsFor($this->makeDiscountStaff(), $settings)))->toBe([CreateDiscountTool::NAME])
        ->and(array_keys($registry->writeToolsFor($this->makeCollectionStaff(), $settings)))->toBe([CreateCollectionsTool::NAME]);
});

it('offers no write tool while changes are not allowed', function () {
    $settings = AiAssistantSettings::instance();

    expect($settings->write_tools_enabled)->toBeFalse()
        ->and(app(ToolRegistry::class)->writeToolsFor($this->makeAiStaff(admin: true), $settings))->toBe([]);
});

it('keeps create_collections out of the tools to enable', function () {
    $registry = app(ToolRegistry::class);

    expect($registry->writeTools())->toHaveKey(CreateCollectionsTool::NAME)
        ->and($registry->all())->not->toHaveKey(CreateCollectionsTool::NAME)
        ->and($registry->writeTools()[CreateCollectionsTool::NAME]->label())->toBe('Create collections');
});
