<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpDiscountShop();

    Attribute::factory()->create([
        'attribute_type' => 'collection',
        'handle' => 'name',
        'type' => TranslatedText::class,
        'searchable' => true,
    ]);

    $this->summer = Collection::factory()->create([
        'collection_group_id' => CollectionGroup::factory()->create(['name' => 'Main'])->id,
        'attribute_data' => ['name' => new TranslatedText(collect(['en' => new Text('Summer')]))],
    ]);

    $this->tool = $this->createDiscountTool();
});

/**
 * The refusal message prepare() throws for the arguments.
 */
function prepareTestRefusal(callable $prepare): string
{
    try {
        $prepare();
    } catch (WriteToolRefusal $refusal) {
        return $refusal->getMessage();
    }

    throw new RuntimeException('prepare() did not refuse the call.');
}

it('returns a summary of every setting, the defaults and the resolved records, and writes no discount', function () {
    $channel = Channel::query()->sole();
    $group = CustomerGroup::query()->sole();

    $summary = $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Summer sale', 'percentage' => 15, 'coupon' => 'summer15', 'ends_at' => '2027-08-31', 'limitations' => ['collection:Summer']],
        $this->toolContext($this->makeDiscountStaff()),
    );

    expect($summary)->toBe(implode("\n", [
        'Name: Summer sale',
        'Handle: summer-sale (default)',
        'Type: Advanced Amount Off',
        'Percentage: 15%',
        'Free shipping: No',
        'Coupon: SUMMER15',
        'Max uses: Unlimited',
        'Max uses per user: Unlimited',
        'Minimum Cart Amount: None',
        'Starts: When created (default)',
        'Ends: 2027-08-31 23:59:59 UTC',
        'Priority: 1 (default)',
        'Stop other discounts applying after this one: No (default)',
        "Channels: Webstore (id:{$channel->id}) (default)",
        "Customer Groups: Retail (id:{$group->id}) (default)",
        'Customers: All customers',
        "Limitations: Collection: Main > Summer (id:{$this->summer->id})",
        'Exclusions: None',
    ]))->and(Discount::query()->count())->toBe(0);
});

it('summarizes a fixed amount and a minimum cart amount in major units', function () {
    Currency::factory()->create(['code' => 'EUR', 'default' => false, 'enabled' => true, 'decimal_places' => 2]);

    $summary = $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Ten off', 'fixed_amounts' => ['10', 'EUR=2.5'], 'min_cart_amounts' => ['100']],
        $this->toolContext($this->makeDiscountStaff()),
    );

    expect($summary)->toContain("Fixed value: 10.00 RON, 2.50 EUR\n")
        ->toContain("Minimum Cart Amount: 100.00 RON\n");
});

it('summarizes a Buy X Get Y discount', function () {
    $summary = $this->tool->prepare(
        ['type' => 'buy_x_get_y', 'name' => 'Gift', 'min_qty' => 2, 'conditions' => ['collection:Summer'], 'rewards' => ["collection:id:{$this->summer->id}"]],
        $this->toolContext($this->makeDiscountStaff()),
    );

    expect($summary)->toContain("Type: Buy X Get Y\n")
        ->toContain("Product Quantity: 2\n")
        ->toContain("No. of free items: 1\n")
        ->toContain("Maximum reward quantity: 1\n")
        ->toContain("Automatically add rewards: No (default)\n")
        ->toContain("Conditions: Collection: Main > Summer (id:{$this->summer->id})\n")
        ->toEndWith("Rewards: Collection: Main > Summer (id:{$this->summer->id})")
        ->not->toContain('Limitations');
});

it('summarizes in the application locale', function () {
    app()->setLocale('hu');

    $summary = $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Nyári akció', 'percentage' => 15],
        $this->toolContext($this->makeDiscountStaff()),
    );

    expect($summary)->toContain('Kezdete: Létrehozáskor (alapértelmezett)');
});

it('refuses staff without the permission and a participant who is not staff', function (Closure $participant) {
    $message = prepareTestRefusal(fn () => $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 10],
        $this->toolContext($participant->call($this)),
    ));

    expect($message)->toContain('this user may not create discounts')
        ->and(Discount::query()->count())->toBe(0);
})->with([
    'staff without sales:manage-discounts' => fn () => $this->makeDiscountStaff(canManageDiscounts: false),
    'not a staff member' => fn () => new stdClass,
]);

it('refuses invalid input with every problem', function () {
    $message = prepareTestRefusal(fn () => $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 10, 'fixed_amounts' => ['5'], 'limitations' => ['collection:Winter']],
        $this->toolContext($this->makeDiscountStaff()),
    ));

    expect($message)->toBe(implode("\n", [
        'The discount cannot be set up yet:',
        '- A discount takes either a percentage or fixed amounts, not both: ask the user which one they want.',
        '- No collection matches "Winter".',
        'Ask the user about these points, then call create_discount again.',
    ]));
});

it('refuses and lists every channel and customer group when the shop has several and the request names none', function () {
    $webstore = Channel::query()->sole();
    $retail = CustomerGroup::query()->sole();
    $outlet = Channel::factory()->create(['name' => 'Outlet', 'handle' => 'outlet', 'default' => false]);
    $wholesale = CustomerGroup::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale', 'default' => false]);

    $message = prepareTestRefusal(fn () => $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 10],
        $this->toolContext($this->makeDiscountStaff()),
    ));

    expect($message)->toBe(implode("\n", [
        'The discount cannot be set up yet:',
        "- The shop has several channels: Webstore (id:{$webstore->id}), Outlet (id:{$outlet->id}). Ask the user which ones the discount applies to (all of them is a valid answer), then pass them in channels.",
        "- The shop has several customer groups: Retail (id:{$retail->id}), Wholesale (id:{$wholesale->id}). Ask the user which ones the discount applies to (all of them is a valid answer), then pass them in customer_groups.",
        'Ask the user about these points, then call create_discount again.',
    ]))->and(Discount::query()->count())->toBe(0);
});

it('uses only the named customer groups, not marked as defaults', function () {
    $wholesale = CustomerGroup::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale', 'default' => false]);

    $summary = $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Trade', 'percentage' => 5, 'customer_groups' => ['Wholesale']],
        $this->toolContext($this->makeDiscountStaff()),
    );

    expect($summary)->toContain("\nCustomer Groups: Wholesale (id:{$wholesale->id})\n");
});

it('refuses with a generic message and logs an unexpected error', function () {
    Log::spy();
    Event::listen('eloquent.retrieved: '.Currency::modelClass(), fn () => throw new RuntimeException('Database is gone'));

    $message = prepareTestRefusal(fn () => $this->tool->prepare(
        ['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 10],
        $this->toolContext($this->makeDiscountStaff()),
    ));

    expect($message)->toBe('The discount was not created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.');

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $log, array $context): bool => str_contains($log, 'Database is gone') && $context['exception'] instanceof RuntimeException)
        ->once();
});
