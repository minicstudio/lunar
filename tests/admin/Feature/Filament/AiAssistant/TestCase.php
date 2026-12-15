<?php

namespace Lunar\Tests\Admin\Feature\Filament\AiAssistant;

use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Tests\Admin\Feature\Filament\TestCase as BaseTestCase;
use Minic\LaravelAiAssistant\Providers\AppServiceProvider as LaravelAiAssistantServiceProvider;
use Minic\LaravelAiAssistant\Support\ToolContext;
use Spatie\Permission\Models\Permission;

class TestCase extends BaseTestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('cache.default', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $packageRoot = dirname((new \ReflectionClass(LaravelAiAssistantServiceProvider::class))->getFileName(), 3);
        $this->loadMigrationsFrom($packageRoot.'/database/migrations');
    }

    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            LaravelAiAssistantServiceProvider::class,
        ];
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function makeAiStaff(bool $admin = false, array $permissions = []): Staff
    {
        $staff = Staff::factory()->create(['admin' => $admin]);

        foreach ($permissions as $permissionName) {
            $permission = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'staff',
            ]);

            $staff->givePermissionTo($permission);
        }

        return $staff;
    }

    /**
     * A shop to create discounts in: the default language, the default RON currency, the
     * default Webstore channel and Retail customer group, and the discount permission.
     */
    protected function setUpDiscountShop(): void
    {
        Language::factory()->create(['code' => 'en', 'default' => true]);
        Currency::factory()->create(['code' => 'RON', 'name' => 'Romanian leu', 'default' => true, 'enabled' => true, 'decimal_places' => 2]);
        Channel::factory()->create(['name' => 'Webstore', 'handle' => 'webstore', 'default' => true]);
        CustomerGroup::factory()->create(['name' => 'Retail', 'handle' => 'retail', 'default' => true]);

        Permission::firstOrCreate(['name' => CreateDiscountTool::PERMISSION, 'guard_name' => 'staff']);
    }

    /**
     * A staff member who can chat with the assistant and, unless told otherwise, manage discounts.
     */
    protected function makeDiscountStaff(bool $canManageDiscounts = true): Staff
    {
        return $this->makeAiStaff(permissions: $canManageDiscounts ? ['ai:chat', CreateDiscountTool::PERMISSION] : ['ai:chat']);
    }

    /**
     * The context the package passes to the tool for one call.
     */
    protected function toolContext(
        object $participant,
        ?string $approvedSummary = null,
        string $toolCallId = 'call_1',
        string $userMessage = 'Create a summer discount',
    ): ToolContext {
        return new ToolContext(
            participant: $participant,
            conversationId: 'conversation-1',
            toolCallId: $toolCallId,
            userMessage: $userMessage,
            approvedSummary: $approvedSummary,
        );
    }

    /**
     * The create_discount tool as the package gets it.
     */
    protected function createDiscountTool(): CreateDiscountTool
    {
        return $this->app->make(CreateDiscountTool::class);
    }
}
