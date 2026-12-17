<?php

use Filament\Panel;
use Lunar\Content\ContentPlugin;
use Lunar\Content\Support\AiAssistant\CreateAnnouncementTool;
use Lunar\Content\Support\AiAssistant\CreatePopupTool;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;
use Minic\LaravelAiAssistant\Models\AiAssistantSettings;
use Minic\LaravelAiAssistant\Support\ToolRegistry;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();
});

/**
 * The write tools a fresh registry gets from the Content plugin with the current configuration.
 *
 * @return array<int, string>
 */
function availabilityTestRegisteredTools(): array
{
    $registry = new ToolRegistry;
    app()->instance(ToolRegistry::class, $registry);

    ContentPlugin::make()->register(Panel::make()->id('content-availability-test'));

    return array_keys($registry->writeTools());
}

it('offers the content tools to staff who manage content and to admins once changes are allowed', function (string $tool) {
    $settings = AiAssistantSettings::instance();
    $settings->update(['write_tools_enabled' => true]);
    $registry = app(ToolRegistry::class);

    expect($registry->writeToolsFor($this->makeContentStaff(), $settings))->toHaveKey($tool)
        ->and($registry->writeToolsFor($this->makeAiStaff(admin: true), $settings))->toHaveKey($tool)
        ->and($registry->writeToolsFor($this->makeContentStaff(canManageContent: false), $settings))->not->toHaveKey($tool);
})->with([CreateAnnouncementTool::NAME, CreatePopupTool::NAME]);

it('offers no content tool while changes are not allowed, as by default', function () {
    $settings = AiAssistantSettings::instance();

    expect($settings->write_tools_enabled)->toBeFalse()
        ->and(app(ToolRegistry::class)->writeToolsFor($this->makeAiStaff(admin: true), $settings))->toBe([]);
});

it('keeps the content tools out of the tools to enable', function (string $tool, string $label) {
    $registry = app(ToolRegistry::class);

    expect($registry->writeTools())->toHaveKey($tool)
        ->and($registry->all())->not->toHaveKey($tool)
        ->and($registry->writeTools()[$tool]->label())->toBe($label);
})->with([
    [CreateAnnouncementTool::NAME, 'Create announcement'],
    [CreatePopupTool::NAME, 'Create popup'],
]);

it('registers each content tool only while its resource is enabled', function () {
    expect(availabilityTestRegisteredTools())->toBe([CreateAnnouncementTool::NAME, CreatePopupTool::NAME]);

    config(['lunar.content.resources.popup' => false]);

    expect(availabilityTestRegisteredTools())->toBe([CreateAnnouncementTool::NAME]);

    config(['lunar.content.resources.popup' => true, 'lunar.content.resources.announcement' => false]);

    expect(availabilityTestRegisteredTools())->toBe([CreatePopupTool::NAME]);
});
