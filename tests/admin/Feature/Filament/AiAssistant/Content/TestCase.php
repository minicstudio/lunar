<?php

namespace Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content;

use Lunar\Admin\Models\Staff;
use Lunar\Content\ContentServiceProvider;
use Lunar\Content\Database\State\EnsureContentPermissions;
use Lunar\Content\Support\AiAssistant\CreateAnnouncementTool;
use Lunar\Content\Support\AiAssistant\CreatePopupTool;
use Lunar\Models\Language;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase as AiAssistantTestCase;
use Lunar\Tests\Admin\Providers\ContentPanelTestServiceProvider;
use Lunar\Tests\Admin\Providers\LunarPanelTestServiceProvider;
use Spatie\Permission\Models\Permission;

/**
 * The AI assistant test case with the Content package and its admin plugin.
 */
class TestCase extends AiAssistantTestCase
{
    protected function getPackageProviders($app): array
    {
        $providers = array_map(
            fn (string $provider): string => $provider === LunarPanelTestServiceProvider::class ? ContentPanelTestServiceProvider::class : $provider,
            parent::getPackageProviders($app),
        );

        return [
            ...$providers,
            ContentServiceProvider::class,
        ];
    }

    /**
     * A shop with Hungarian (default) and Romanian, and the content permission.
     */
    protected function setUpContentShop(): void
    {
        Language::factory()->create(['code' => 'hu', 'name' => 'Magyar', 'default' => true]);
        Language::factory()->create(['code' => 'ro', 'name' => 'Română', 'default' => false]);

        Permission::firstOrCreate(['name' => EnsureContentPermissions::MANAGE, 'guard_name' => 'staff']);
    }

    /**
     * A staff member who can chat with the assistant and, unless told otherwise, manage content.
     */
    protected function makeContentStaff(bool $canManageContent = true): Staff
    {
        return $this->makeAiStaff(permissions: $canManageContent ? ['ai:chat', EnsureContentPermissions::MANAGE] : ['ai:chat']);
    }

    /**
     * The create_announcement tool as the package gets it.
     */
    protected function createAnnouncementTool(): CreateAnnouncementTool
    {
        return $this->app->make(CreateAnnouncementTool::class);
    }

    /**
     * The create_popup tool as the package gets it.
     */
    protected function createPopupTool(): CreatePopupTool
    {
        return $this->app->make(CreatePopupTool::class);
    }
}
