<?php

namespace Lunar\Tests\Admin\Feature\Filament\AiAssistant;

use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CreateCollectionsTool;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\FieldTypes\Toggle;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\AttributeGroup;
use Lunar\Models\Channel;
use Lunar\Models\CollectionGroup;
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
     * A shop to create collections in: Hungarian (default) and Romanian, the default Webstore
     * channel and Retail customer group, the Main collection group, the collection name and
     * rich text description attributes as Lunar installs them, and the collections permission.
     */
    protected function setUpCollectionShop(): void
    {
        Language::factory()->create(['code' => 'hu', 'name' => 'Magyar', 'default' => true]);
        Language::factory()->create(['code' => 'ro', 'name' => 'Română', 'default' => false]);
        Channel::factory()->create(['name' => 'Webstore', 'handle' => 'webstore', 'default' => true]);
        CustomerGroup::factory()->create(['name' => 'Retail', 'handle' => 'retail', 'default' => true]);
        CollectionGroup::factory()->create(['name' => 'Main', 'handle' => 'main']);

        $attributeGroup = AttributeGroup::factory()->create([
            'attributable_type' => 'collection',
            'name' => ['en' => 'Details'],
            'handle' => 'collection_details',
        ]);

        foreach (['name' => [true, false], 'description' => [false, true]] as $handle => [$required, $richtext]) {
            Attribute::factory()->create([
                'attribute_type' => 'collection',
                'attribute_group_id' => $attributeGroup->id,
                'name' => ['en' => ucfirst($handle)],
                'description' => ['en' => ''],
                'handle' => $handle,
                'section' => 'main',
                'type' => TranslatedText::class,
                'required' => $required,
                'default_value' => null,
                'configuration' => ['richtext' => $richtext],
                'searchable' => $handle === 'name',
            ]);
        }

        Permission::firstOrCreate(['name' => 'catalog:manage-collections', 'guard_name' => 'staff']);
    }

    /**
     * lunar-frontend's collection attributes on top of the collection shop, as its
     * AttributesSeeder and attributes.json seed them, in the edit page's order: the required
     * heading between the name and the description, the SEO group's required texts with their
     * limits, and the Fixed URL toggle.
     */
    protected function setUpLunarFrontendCollectionAttributes(): void
    {
        $details = AttributeGroup::query()->where('attributable_type', 'collection')->where('handle', 'collection_details')->sole();
        $details->update(['position' => 1]);

        Attribute::query()->where('attribute_type', 'collection')->where('handle', 'name')->update(['position' => 1]);
        Attribute::query()->where('attribute_type', 'collection')->where('handle', 'description')->update(['position' => 3]);

        $this->makeCollectionAttribute($details, 'heading', 2, ['en' => 'Heading', 'hu' => 'Címsor', 'ro' => 'Titlu principal'], [
            'en' => 'The collection\'s title, shown on the collection page as the page heading. E.g. Name: "Leather Jackets" → Heading: "Men\'s Leather Jackets".',
            'hu' => 'A kollekció címe, ami a kollekció oldalán jelenik meg az oldal címeként. Pl. Név: "Bőrdzsekik" → Címsor: "Férfi bőrdzsekik".',
        ]);

        $seo = AttributeGroup::factory()->create(['attributable_type' => 'collection', 'name' => ['en' => 'SEO', 'hu' => 'SEO'], 'handle' => 'collection_seo', 'position' => 2]);

        $this->makeCollectionAttribute($seo, 'collection-meta-title', 1, ['en' => 'Title', 'hu' => 'Cím', 'ro' => 'Titlu'], [
            'en' => 'The title that appears in Google search results and browser tabs. Keep it clear and between 30-60 characters.',
        ], validationRules: 'min:30|max:60');
        $this->makeCollectionAttribute($seo, 'collection-meta-description', 2, ['en' => 'Description', 'hu' => 'Leírás', 'ro' => 'Descriere'], [
            'en' => 'A brief summary that appears below the title in Google search results. Should be 120-155 characters.',
        ], validationRules: 'min:120|max:155');
        $this->makeCollectionAttribute($seo, 'collection-meta-keywords', 3, ['en' => 'Keywords', 'hu' => 'Kulcsszavak', 'ro' => 'Cuvinte cheie'], [
            'en' => 'Important words or phrases that customers might use to find products in this category. Separate multiple keywords with commas.',
        ]);

        $fixedUrl = AttributeGroup::factory()->create(['attributable_type' => 'collection', 'name' => ['en' => 'Fixed URL', 'hu' => 'Fix URL'], 'handle' => 'collection_fixed_url', 'position' => 3]);

        $this->makeCollectionAttribute($fixedUrl, 'fixed-url', 1, ['en' => 'Fixed URL', 'hu' => 'Fix URL'], ['en' => 'Fixed URL of the collection'], type: Toggle::class, required: false);
    }

    /**
     * One collection attribute of the group, a required plain translated text unless told otherwise.
     *
     * @param  array<string, string>  $name
     * @param  array<string, string>  $description
     */
    protected function makeCollectionAttribute(
        AttributeGroup $group,
        string $handle,
        int $position,
        array $name,
        array $description,
        string $type = TranslatedText::class,
        bool $required = true,
        ?string $validationRules = null,
    ): Attribute {
        return Attribute::factory()->create([
            'attribute_type' => 'collection',
            'attribute_group_id' => $group->id,
            'name' => $name,
            'description' => $description,
            'handle' => $handle,
            'position' => $position,
            'section' => 'main',
            'type' => $type,
            'required' => $required,
            'default_value' => null,
            'configuration' => [],
            'validation_rules' => $validationRules,
        ]);
    }

    /**
     * A staff member who can chat with the assistant and, unless told otherwise, manage collections.
     */
    protected function makeCollectionStaff(bool $canManageCollections = true): Staff
    {
        return $this->makeAiStaff(permissions: $canManageCollections ? ['ai:chat', 'catalog:manage-collections'] : ['ai:chat']);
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

    /**
     * The create_collections tool as the package gets it.
     */
    protected function createCollectionsTool(): CreateCollectionsTool
    {
        return $this->app->make(CreateCollectionsTool::class);
    }
}
