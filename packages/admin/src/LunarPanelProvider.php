<?php

namespace Lunar\Admin;

use Filament\Support\Events\FilamentUpgraded;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Lunar\Admin\Auth\Manifest;
use Lunar\Admin\Console\Commands\MakeLunarAdminCommand;
use Lunar\Admin\Database\State\EnsureAiAssistantPermissions;
use Lunar\Admin\Database\State\EnsureBaseRolesAndPermissions;
use Lunar\Admin\Events\ChildCollectionCreated;
use Lunar\Admin\Events\CollectionProductDetached;
use Lunar\Admin\Events\CustomerAddressEdited;
use Lunar\Admin\Events\CustomerUserEdited;
use Lunar\Admin\Events\ModelChannelsUpdated;
use Lunar\Admin\Events\ModelPricesUpdated;
use Lunar\Admin\Events\ModelUrlsUpdated;
use Lunar\Admin\Events\ProductAssociationsUpdated;
use Lunar\Admin\Events\ProductCollectionsUpdated;
use Lunar\Admin\Events\ProductCustomerGroupsUpdated;
use Lunar\Admin\Events\ProductOptionValueUpdated;
use Lunar\Admin\Events\ProductPricingUpdated;
use Lunar\Admin\Events\ProductVariantOptionsUpdated;
use Lunar\Admin\Events\ProductVariantPricingUpdated;
use Lunar\Admin\Filament\Resources\SessionReplayResource;
use Lunar\Admin\Listeners\FilamentUpgradedListener;
use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\ActivityLog\Manifest as ActivityLogManifest;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CreateCollectionsTool;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\Admin\Support\Forms\AttributeData;
use Lunar\Admin\Support\Orders\OrderInvoicePdf;
use Lunar\Admin\Support\SessionReplayWatching;
use Lunar\Admin\Support\Synthesizers\PriceSynth;
use Minic\LaravelAiAssistant\Contracts\WriteToolInterface;
use Minic\LaravelAiAssistant\Support\ToolRegistry;
use Packstub\SessionReplay\Facades\SessionReplay;
use Packstub\SessionReplay\Models\ReplaySession;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class LunarPanelProvider extends ServiceProvider
{
    protected $configFiles = [
        'panel',
    ];

    protected $root = __DIR__.'/..';

    public function register(): void
    {
        $this->app->scoped('lunar-panel', function (): LunarPanelManager {
            return new LunarPanelManager;
        });

        $this->app->scoped('lunar-access-control', function (): Manifest {
            return new Manifest;
        });

        $this->app->scoped('lunar-activity-log', function (): ActivityLogManifest {
            return new ActivityLogManifest;
        });

        $this->app->scoped('lunar-attribute-data', function (): AttributeData {
            return new AttributeData;
        });
    }

    public function boot(): void
    {
        if (! config('lunar.database.disable_migrations', false)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lunarpanel');

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'lunarpanel');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/lunarpanel'),
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/lunarpanel'),
        ]);

        $this->publishes([
            __DIR__.'/../resources/views/pdf' => resource_path('views/vendor/lunarpanel/pdf'),
        ], 'lunarpanel.pdf');

        collect($this->configFiles)->each(function ($config) {
            $this->mergeConfigFrom("{$this->root}/config/$config.php", "lunar.$config");
        });

        if ($this->app->runningInConsole()) {
            collect($this->configFiles)->each(function ($config) {
                $this->publishes([
                    "{$this->root}/config/$config.php" => config_path("lunar/$config.php"),
                ], 'lunar');
            });

            $this->commands([
                MakeLunarAdminCommand::class,
            ]);
        }

        Relation::morphMap([
            'staff' => Staff::class,
        ]);

        Event::listen([
            ChildCollectionCreated::class,
            CollectionProductDetached::class,
            CustomerAddressEdited::class,
            CustomerUserEdited::class,
            ProductAssociationsUpdated::class,
            ProductCollectionsUpdated::class,
            ProductPricingUpdated::class,
            ProductOptionValueUpdated::class,
            ProductVariantPricingUpdated::class,
            ProductCustomerGroupsUpdated::class,
            ProductVariantOptionsUpdated::class,
            ModelChannelsUpdated::class,
            ModelPricesUpdated::class,
            ModelUrlsUpdated::class,
        ], fn ($event) => sync_with_search($event->model));

        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/lunarpanel'),
        ], 'public');

        $this->registerAuthGuard();
        $this->registerPermissionManifest();
        $this->registerSessionReplay();
        $this->registerStateListeners();
        $this->registerLunarSynthesizer();
        $this->registerViewComposers();
        $this->registerAiAssistantTools();
        // $this->registerUpgradedListener();
    }

    /**
     * Give the AI assistant the create_discount and create_collections tools, when the installed
     * laravel-ai-assistant supports write tools. The tools are added once the assistant's tool
     * registry is first resolved, so requests that never use the assistant do not build them.
     */
    protected function registerAiAssistantTools(): void
    {
        if (! interface_exists(WriteToolInterface::class)) {
            return;
        }

        $this->callAfterResolving(
            ToolRegistry::class,
            function (ToolRegistry $registry): void {
                $registry->register($this->app->make(CreateDiscountTool::class));
                $registry->register($this->app->make(CreateCollectionsTool::class));
            },
        );
    }

    /**
     * Register our auth guard.
     */
    protected function registerAuthGuard(): void
    {
        $this->app['config']->set('auth.providers.staff', [
            'driver' => 'eloquent',
            'model' => Staff::class,
        ]);

        $this->app['config']->set('auth.guards.staff', [
            'driver' => 'session',
            'provider' => 'staff',
        ]);
    }

    /**
     * Watch recordings on the admin player.
     *
     * The package viewer stays off, and its data routes allow the same staff
     * who may open this screen. A missing admin route leaves the recording
     * URL empty. Any other failure while building that URL is left alone.
     */
    protected function registerSessionReplay(): void
    {
        if (! class_exists(SessionReplay::class)) {
            return;
        }

        SessionReplayWatching::register();

        SessionReplay::urlUsing(function (ReplaySession $session): ?string {
            try {
                return SessionReplayResource::getUrl('view', ['record' => $session]);
            } catch (RouteNotFoundException) {
                return null;
            }
        });
    }

    /**
     * Register our permissions manifest.
     */
    protected function registerPermissionManifest(): void
    {
        Gate::after(function ($user, $ability) {
            // Are we trying to authorize something within the admin panel?
            $permission = $this->app->get('lunar-access-control')->getPermissions()->first(fn ($permission) => $permission->handle === $ability);
            if ($permission) {
                return $user->admin || $user->hasPermissionTo($ability);
            }
        });
    }

    protected function registerUpgradedListener(): void
    {
        Event::listen(FilamentUpgraded::class, FilamentUpgradedListener::class);
    }

    protected function registerStateListeners()
    {
        $states = [
            EnsureBaseRolesAndPermissions::class,
            EnsureAiAssistantPermissions::class,
        ];

        foreach ($states as $state) {
            $class = new $state;

            Event::listen(
                [MigrationsStarted::class],
                [$class, 'prepare']
            );

            Event::listen(
                [MigrationsEnded::class, NoPendingMigrations::class],
                [$class, 'run']
            );
        }
    }

    protected function registerLunarSynthesizer(): void
    {
        Support\Facades\AttributeData::synthesizeLivewireProperties();
        Livewire::propertySynthesizer(PriceSynth::class);
    }

    /**
     * Give the order invoice PDF its figures as `$invoice`, wherever it is rendered.
     */
    protected function registerViewComposers(): void
    {
        View::composer('lunarpanel::pdf.order', function (ViewContract $view): void {
            $view->with('invoice', new OrderInvoicePdf($view->getData()['record']));
        });
    }
}
