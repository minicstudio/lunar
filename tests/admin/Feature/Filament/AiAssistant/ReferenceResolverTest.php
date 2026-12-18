<?php

use Lunar\Admin\Support\AiAssistant\InvalidToolRequest;
use Lunar\Admin\Support\AiAssistant\ReferenceResolver;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Brand;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Lunar\Tests\Admin\Stubs\User;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpDiscountShop();

    foreach (['product', 'collection'] as $attributeType) {
        Attribute::factory()->create([
            'attribute_type' => $attributeType,
            'handle' => 'name',
            'type' => TranslatedText::class,
            'searchable' => true,
        ]);
    }

    $this->resolver = app(ReferenceResolver::class);
});

function resolverTestName(string $name): array
{
    return ['name' => new TranslatedText(collect(['en' => new Text($name)]))];
}

function resolverTestProduct(string $name, ?string $sku = null): Product
{
    $product = Product::factory()->create(['attribute_data' => resolverTestName($name)]);
    ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => $sku ?? fake()->unique()->bothify('SKU-####')]);

    return $product;
}

function resolverTestCollection(string $name): Collection
{
    return Collection::factory()->create(['attribute_data' => resolverTestName($name)]);
}

/**
 * The problem the resolver reports for a reference, or null when it resolves.
 */
function resolverTestProblem(ReferenceResolver $resolver, string $kind, string $reference): ?string
{
    try {
        $resolver->resolve($kind, $reference);
    } catch (InvalidToolRequest $unresolved) {
        return $unresolved->problems[0];
    }

    return null;
}

it('resolves a product by name, by id and by variant SKU', function () {
    $loafer = resolverTestProduct('Classic Loafer', 'LOAF-42');
    resolverTestProduct('Classic Loafer Black');

    expect($this->resolver->resolve(ReferenceResolver::PRODUCT, 'classic loafer')->is($loafer))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::PRODUCT, "id:{$loafer->id}")->is($loafer))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::PRODUCT, 'LOAF-42')->is($loafer))->toBeTrue();
});

it('prefers a variant SKU over a product name', function () {
    resolverTestProduct('LOAF-42');
    $bySku = resolverTestProduct('Penny Loafer', 'LOAF-42');

    expect($this->resolver->resolve(ReferenceResolver::PRODUCT, 'LOAF-42')->is($bySku))->toBeTrue();
});

it('reads a bare number as an id', function () {
    $sneakers = resolverTestProduct('Test Sneakers');
    $acme = Brand::factory()->create(['name' => 'Acme']);

    expect($this->resolver->resolve(ReferenceResolver::PRODUCT, (string) $sneakers->id)->is($sneakers))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::BRAND, (string) $acme->id)->is($acme))->toBeTrue();
});

it('refuses a bare number that is one product\'s id and is found in another product\'s text', function () {
    $equipment = resolverTestProduct('Equipment Test');
    $bottle = resolverTestProduct("Bottle that keeps water cold for {$equipment->id} hours");

    expect(resolverTestProblem($this->resolver, ReferenceResolver::PRODUCT, (string) $equipment->id))
        ->toBe("\"{$equipment->id}\" matches several products: Equipment Test (id:{$equipment->id}), {$bottle->attr('name')} (id:{$bottle->id}). Ask the user which one they mean and refer to it as id:<n>.")
        ->and($this->resolver->resolve(ReferenceResolver::PRODUCT, "id:{$equipment->id}")->is($equipment))->toBeTrue();
});

it('refuses an unknown or ambiguous product and lists the candidates', function () {
    $first = resolverTestProduct('Mug');
    $second = resolverTestProduct('Mug');

    expect(resolverTestProblem($this->resolver, ReferenceResolver::PRODUCT, 'Teapot'))->toBe('No product matches "Teapot".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::PRODUCT, 'Mug'))
        ->toBe("\"Mug\" matches several products: Mug (id:{$first->id}), Mug (id:{$second->id}). Ask the user which one they mean and refer to it as id:<n>.");
});

it('lists at most five candidates', function () {
    collect(range(1, 6))->each(fn () => resolverTestProduct('Mug'));

    expect(resolverTestProblem($this->resolver, ReferenceResolver::PRODUCT, 'Mug'))
        ->toContain(' and others.')
        ->and(substr_count(resolverTestProblem($this->resolver, ReferenceResolver::PRODUCT, 'Mug'), '(id:'))->toBe(5);
});

it('resolves a variant by SKU and by id, and refuses an unknown or ambiguous SKU', function () {
    $product = resolverTestProduct('Classic Loafer', 'LOAF-42');
    $variant = $product->variants()->first();
    ProductVariant::factory()->count(2)->create(['product_id' => $product->id, 'sku' => 'DUP-1']);

    expect($this->resolver->resolve(ReferenceResolver::VARIANT, 'LOAF-42')->is($variant))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::VARIANT, "id:{$variant->id}")->is($variant))->toBeTrue()
        ->and($this->resolver->label($variant))->toBe("Classic Loafer - LOAF-42 (id:{$variant->id})")
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::VARIANT, 'NOPE-1'))->toBe('No variant matches "NOPE-1".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::VARIANT, 'DUP-1'))->toContain('"DUP-1" matches several variants: ');
});

it('resolves a collection by its translated name and by id', function () {
    $summer = resolverTestCollection('Summer');
    resolverTestCollection('Summer Sale');

    expect($this->resolver->resolve(ReferenceResolver::COLLECTION, 'Summer')->is($summer))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::COLLECTION, "id:{$summer->id}")->is($summer))->toBeTrue()
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::COLLECTION, 'Winter'))->toBe('No collection matches "Winter".');
});

it('lists both collections with the same name', function () {
    $first = resolverTestCollection('Sale');
    $second = resolverTestCollection('Sale');

    expect(resolverTestProblem($this->resolver, ReferenceResolver::COLLECTION, 'Sale'))
        ->toContain("Sale (id:{$first->id}), ")
        ->toContain("Sale (id:{$second->id})");
});

it('resolves a brand by name and by id, and refuses an unknown or ambiguous brand', function () {
    $acme = Brand::factory()->create(['name' => 'Acme']);
    Brand::factory()->create(['name' => 'Acme Outdoor']);
    Brand::factory()->count(2)->create(['name' => 'Twin']);

    expect($this->resolver->resolve(ReferenceResolver::BRAND, 'acme')->is($acme))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::BRAND, "id:{$acme->id}")->is($acme))->toBeTrue()
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::BRAND, 'Nonexistent'))->toBe('No brand matches "Nonexistent".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::BRAND, 'Twin'))->toContain('"Twin" matches several brands: ');
});

it('resolves a channel by handle, name or id, and refuses an unknown or ambiguous one', function () {
    $webstore = Channel::query()->where('handle', 'webstore')->first();
    Channel::factory()->create(['name' => 'Outlet', 'handle' => 'outlet-ro']);
    Channel::factory()->create(['name' => 'Outlet RO', 'handle' => 'outlet']);

    expect($this->resolver->resolve(ReferenceResolver::CHANNEL, 'webstore')->is($webstore))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CHANNEL, 'WEBSTORE')->is($webstore))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CHANNEL, "id:{$webstore->id}")->is($webstore))->toBeTrue()
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::CHANNEL, 'Marketplace'))->toBe('No channel matches "Marketplace".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::CHANNEL, 'outlet'))->toContain('"outlet" matches several channels: ');
});

it('resolves a customer group by handle, name or id, and refuses an unknown or ambiguous one', function () {
    $wholesale = CustomerGroup::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale']);
    CustomerGroup::factory()->create(['name' => 'VIP', 'handle' => 'vip-1']);
    CustomerGroup::factory()->create(['name' => 'VIP', 'handle' => 'vip-2']);

    expect($this->resolver->resolve(ReferenceResolver::CUSTOMER_GROUP, 'Wholesale')->is($wholesale))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CUSTOMER_GROUP, 'wholesale')->is($wholesale))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CUSTOMER_GROUP, "id:{$wholesale->id}")->is($wholesale))->toBeTrue()
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::CUSTOMER_GROUP, 'Staff'))->toBe('No customer group matches "Staff".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::CUSTOMER_GROUP, 'VIP'))->toContain('"VIP" matches several customer groups: ');
});

it('resolves a collection group by handle, name or id, labelled with its name and id', function () {
    $main = CollectionGroup::factory()->create(['name' => 'Main', 'handle' => 'main']);
    CollectionGroup::factory()->create(['name' => 'Brands', 'handle' => 'brand-pages']);

    expect($this->resolver->resolve(ReferenceResolver::COLLECTION_GROUP, 'main')->is($main))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::COLLECTION_GROUP, 'MAIN')->is($main))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::COLLECTION_GROUP, 'Brands')->handle)->toBe('brand-pages')
        ->and($this->resolver->resolve(ReferenceResolver::COLLECTION_GROUP, "id:{$main->id}")->is($main))->toBeTrue()
        ->and($this->resolver->label($main))->toBe("Main (id:{$main->id})");
});

it('refuses an unknown or ambiguous collection group', function () {
    CollectionGroup::factory()->create(['name' => 'Outlet', 'handle' => 'outlet-ro']);
    CollectionGroup::factory()->create(['name' => 'Outlet RO', 'handle' => 'outlet']);

    expect(resolverTestProblem($this->resolver, ReferenceResolver::COLLECTION_GROUP, 'Footer'))->toBe('No collection group matches "Footer".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::COLLECTION_GROUP, 'outlet'))->toContain('"outlet" matches several collection groups: ');
});

it('resolves a customer by name, company name, email or id, and refuses an unknown or ambiguous one', function () {
    $acme = Customer::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'company_name' => 'Acme Ltd']);
    $acme->users()->attach(User::query()->create(['name' => 'Jane Doe', 'email' => 'jane@acme.test', 'password' => 'secret']));
    Customer::factory()->create(['first_name' => 'Janet', 'last_name' => 'Doerr', 'company_name' => null]);
    Customer::factory()->count(2)->create(['first_name' => 'John', 'last_name' => 'Smith', 'company_name' => null]);

    expect($this->resolver->resolve(ReferenceResolver::CUSTOMER, 'Jane Doe')->is($acme))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CUSTOMER, 'Acme Ltd')->is($acme))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CUSTOMER, 'jane@acme.test')->is($acme))->toBeTrue()
        ->and($this->resolver->resolve(ReferenceResolver::CUSTOMER, "id:{$acme->id}")->is($acme))->toBeTrue()
        ->and($this->resolver->label($acme))->toBe("Acme Ltd - Jane Doe (id:{$acme->id})")
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::CUSTOMER, 'nobody@acme.test'))->toBe('No customer matches "nobody@acme.test".')
        ->and(resolverTestProblem($this->resolver, ReferenceResolver::CUSTOMER, 'John Smith'))->toContain('"John Smith" matches several customers: ');
});

it('refuses an id that no record has', function () {
    expect(resolverTestProblem($this->resolver, ReferenceResolver::BRAND, 'id:999'))->toBe('No brand matches "id:999".');
});
