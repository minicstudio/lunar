<?php

namespace Lunar\Content;

use Filament\Contracts\Plugin;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Lunar\Content\Filament\Resources\AnnouncementResource;
use Lunar\Content\Filament\Resources\ContactInfoResource;
use Lunar\Content\Filament\Resources\FaqItemResource;
use Lunar\Content\Filament\Resources\HeroResource;
use Lunar\Content\Filament\Resources\MenuItemResource;
use Lunar\Content\Filament\Resources\PopupResource;
use Lunar\Content\Support\AiAssistant\CreateAnnouncementTool;
use Lunar\Content\Support\AiAssistant\CreatePopupTool;
use Minic\LaravelAiAssistant\Contracts\WriteToolInterface;
use Minic\LaravelAiAssistant\Support\ToolRegistry;

class ContentPlugin implements Plugin
{
    public function getId(): string
    {
        return 'content';
    }

    public function boot(Panel $panel): void
    {
        //
    }

    public function register(Panel $panel): void
    {
        $resources = $this->enabledResources();

        if ($resources === []) {
            return;
        }

        $panel->navigationGroups([
            NavigationGroup::make('content')
                ->label(
                    fn () => __('lunarpanel.content::plugin.navigation.group')
                )
                ->collapsed(),
        ])->resources($resources);

        $this->registerAiAssistantTools();
    }

    /**
     * Give the admin AI assistant the create tool of each enabled resource, when the installed
     * laravel-ai-assistant supports write tools. The tools are added once the assistant's tool
     * registry is resolved, or at once when it already is.
     */
    protected function registerAiAssistantTools(): void
    {
        if (! interface_exists(WriteToolInterface::class)) {
            return;
        }

        $tools = array_values(array_filter(
            ['announcement' => CreateAnnouncementTool::class, 'popup' => CreatePopupTool::class],
            fn (string $tool, string $key): bool => $this->isResourceEnabled($key),
            ARRAY_FILTER_USE_BOTH
        ));

        if ($tools === []) {
            return;
        }

        $register = function (ToolRegistry $registry) use ($tools): void {
            foreach ($tools as $tool) {
                $registry->register(app($tool));
            }
        };

        app()->afterResolving(ToolRegistry::class, $register);

        if (app()->resolved(ToolRegistry::class)) {
            $register(app(ToolRegistry::class));
        }
    }

    /**
     * Filament resources enabled via `lunar.content.resources`.
     *
     * @return array<int, class-string>
     */
    protected function enabledResources(): array
    {
        $map = [
            'announcement' => AnnouncementResource::class,
            'hero' => HeroResource::class,
            'menu_item' => MenuItemResource::class,
            'popup' => PopupResource::class,
            'faq_item' => FaqItemResource::class,
            'contact_info' => ContactInfoResource::class,
        ];

        return array_values(array_filter(
            $map,
            fn (string $class, string $key): bool => $this->isResourceEnabled($key),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /**
     * Whether `lunar.content.resources` enables the resource; a missing key enables it.
     */
    protected function isResourceEnabled(string $key): bool
    {
        return (bool) (config('lunar.content.resources', [])[$key] ?? true);
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel;
    }
}
