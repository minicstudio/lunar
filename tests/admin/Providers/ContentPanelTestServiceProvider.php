<?php

namespace Lunar\Tests\Admin\Providers;

use Illuminate\Support\ServiceProvider;
use Lunar\Admin\Support\Facades\LunarPanel;
use Lunar\Content\ContentPlugin;

/**
 * Registers the Lunar panel with the Content plugin, as a host using the Content admin does.
 */
class ContentPanelTestServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        LunarPanel::panel(
            fn ($panel) => $panel->plugin(ContentPlugin::make())
        );

        LunarPanel::register();
    }
}
