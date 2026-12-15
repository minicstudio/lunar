<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Lunar\Admin\Events\ModelChannelsUpdated;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\DiscountCreator;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\DiscountDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\DiscountDraftFactory;
use Lunar\DiscountTypes\AdvancedAmountOff;
use Lunar\DiscountTypes\BuyXGetY;
use Lunar\Models\Brand;
use Lunar\Models\Cart;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;
use Lunar\Models\Discountable;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpDiscountShop();

    $this->webstore = Channel::query()->sole();
    $this->retail = CustomerGroup::query()->sole();
    $this->creator = app(DiscountCreator::class);
});

/**
 * The draft the tool would build for the arguments.
 *
 * @param  array<string, mixed>  $params
 */
function creatorTestDraft(array $params): DiscountDraft
{
    return app(DiscountDraftFactory::class)->make($params);
}

/**
 * The given columns of a discount table's rows, ordered by the first two of them.
 *
 * @param  array<int, string>  $columns
 * @param  array<string, mixed>  $where
 * @return array<int, array<string, mixed>>
 */
function creatorTestRows(string $table, array $columns, array $where = []): array
{
    return DB::table(config('lunar.database.table_prefix').$table)
        ->where($where)
        ->orderBy($columns[0])
        ->orderBy($columns[1])
        ->get($columns)
        ->map(fn (object $row): array => (array) $row)
        ->all();
}

it('stores an amount off discount and its related records the way the admin pages store them', function () {
    $wholesaleChannel = Channel::factory()->create(['name' => 'Wholesale', 'handle' => 'wholesale', 'default' => false]);
    $vipGroup = CustomerGroup::factory()->create(['name' => 'VIP', 'handle' => 'vip', 'default' => false]);
    $customer = Customer::factory()->create();
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create();
    $collection = Collection::factory()->create();
    $brand = Brand::factory()->create();

    $discount = $this->creator->create(creatorTestDraft([
        'type' => 'amount_off',
        'name' => 'VIP sale',
        'percentage' => 15,
        'free_shipping' => true,
        'min_cart_amounts' => ['100'],
        'coupon' => 'vip15',
        'max_uses' => 50,
        'max_uses_per_user' => 1,
        'starts_at' => '2027-06-01',
        'ends_at' => '2027-08-31',
        'priority' => 3,
        'stop' => true,
        'channels' => ['webstore'],
        'customer_groups' => ['vip'],
        'customers' => ["id:{$customer->id}"],
        'limitations' => ["product:id:{$product->id}", "collection:id:{$collection->id}"],
        'exclusions' => ["variant:id:{$variant->id}", "brand:id:{$brand->id}"],
    ]))->refresh();

    $now = now()->toDateTimeString();

    expect($discount->only(['name', 'handle', 'type', 'coupon', 'max_uses', 'max_uses_per_user', 'priority', 'stop', 'created_by_ai']))->toEqual([
        'name' => 'VIP sale',
        'handle' => 'vip-sale',
        'type' => AdvancedAmountOff::class,
        'coupon' => 'VIP15',
        'max_uses' => 50,
        'max_uses_per_user' => 1,
        'priority' => 3,
        'stop' => true,
        'created_by_ai' => true,
    ])
        ->and($discount->data)->toBe(['fixed_value' => false, 'percentage' => 15, 'free_shipping' => true, 'min_prices' => ['RON' => 10000]])
        ->and($discount->starts_at->toDateTimeString())->toBe('2027-06-01 00:00:00')
        ->and($discount->ends_at->toDateTimeString())->toBe('2027-08-31 23:59:59')
        ->and(creatorTestRows('channelables', ['channel_id', 'enabled', 'starts_at', 'ends_at'], ['channelable_type' => $discount->getMorphClass()]))->toEqual([
            ['channel_id' => $this->webstore->id, 'enabled' => 1, 'starts_at' => $now, 'ends_at' => null],
            ['channel_id' => $wholesaleChannel->id, 'enabled' => 0, 'starts_at' => null, 'ends_at' => null],
        ])
        ->and(creatorTestRows('customer_group_discount', ['customer_group_id', 'enabled', 'visible', 'starts_at', 'ends_at']))->toEqual([
            ['customer_group_id' => $this->retail->id, 'enabled' => 0, 'visible' => 0, 'starts_at' => $now, 'ends_at' => null],
            ['customer_group_id' => $vipGroup->id, 'enabled' => 1, 'visible' => 1, 'starts_at' => $now, 'ends_at' => null],
        ])
        ->and($discount->customers->modelKeys())->toBe([$customer->id])
        ->and(creatorTestRows('discountables', ['type', 'discountable_type', 'discountable_id']))->toEqual([
            ['type' => 'exclusion', 'discountable_type' => $variant->getMorphClass(), 'discountable_id' => $variant->id],
            ['type' => 'limitation', 'discountable_type' => $product->getMorphClass(), 'discountable_id' => $product->id],
        ])
        ->and(creatorTestRows('collection_discount', ['collection_id', 'type']))->toEqual([['collection_id' => $collection->id, 'type' => 'limitation']])
        ->and(creatorTestRows('brand_discount', ['brand_id', 'type']))->toEqual([['brand_id' => $brand->id, 'type' => 'exclusion']]);
});

it('marks the discounts it creates as created by AI, unlike other discounts', function () {
    $created = $this->creator->create(creatorTestDraft(['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 10]))->refresh();
    $other = Discount::factory()->create()->refresh();

    expect($created->created_by_ai)->toBeTrue()
        ->and($other->created_by_ai)->toBeFalse();
});

it('stores a Buy X Get Y discount with its conditions and rewards as discountables', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create();
    $collection = Collection::factory()->create();

    $discount = $this->creator->create(creatorTestDraft([
        'type' => 'buy_x_get_y',
        'name' => 'Gift',
        'min_qty' => 2,
        'automatically_add_rewards' => true,
        'conditions' => ["collection:id:{$collection->id}", "product:id:{$product->id}"],
        'rewards' => ["variant:id:{$variant->id}"],
    ]))->refresh();

    expect($discount->type)->toBe(BuyXGetY::class)
        ->and($discount->data)->toBe(['min_qty' => 2, 'reward_qty' => 1, 'max_reward_qty' => 1, 'automatically_add_rewards' => true, 'min_prices' => []])
        ->and($discount->starts_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($discount->ends_at)->toBeNull()
        ->and(creatorTestRows('discountables', ['type', 'discountable_type', 'discountable_id']))->toEqual([
            ['type' => 'condition', 'discountable_type' => $collection->getMorphClass(), 'discountable_id' => $collection->id],
            ['type' => 'condition', 'discountable_type' => $product->getMorphClass(), 'discountable_id' => $product->id],
            ['type' => 'reward', 'discountable_type' => $variant->getMorphClass(), 'discountable_id' => $variant->id],
        ])
        ->and(creatorTestRows('collection_discount', ['collection_id', 'type']))->toBe([]);
});

it('writes nothing when saving a related record fails', function () {
    $collection = Collection::factory()->create();
    $product = Product::factory()->create();
    $draft = creatorTestDraft([
        'type' => 'amount_off',
        'name' => 'Broken',
        'percentage' => 10,
        'customers' => ['id:'.Customer::factory()->create()->id],
        'limitations' => ["collection:id:{$collection->id}", "product:id:{$product->id}"],
    ]);

    Event::listen('eloquent.creating: '.Discountable::modelClass(), fn () => throw new RuntimeException('Disk full'));

    expect(fn () => $this->creator->create($draft))->toThrow(RuntimeException::class, 'Disk full')
        ->and(Discount::query()->count())->toBe(0)
        ->and(creatorTestRows('channelables', ['channel_id', 'channelable_id'], ['channelable_type' => (new Discount)->getMorphClass()]))->toBe([])
        ->and(creatorTestRows('customer_group_discount', ['customer_group_id', 'discount_id']))->toBe([])
        ->and(creatorTestRows('customer_discount', ['customer_id', 'discount_id']))->toBe([])
        ->and(creatorTestRows('collection_discount', ['collection_id', 'discount_id']))->toBe([]);
});

it('dispatches ModelChannelsUpdated once, after the outermost transaction commits', function () {
    Event::fake([ModelChannelsUpdated::class]);

    $discount = DB::transaction(function (): Discount {
        $discount = $this->creator->create(creatorTestDraft(['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 10]));

        Event::assertNotDispatched(ModelChannelsUpdated::class);

        return $discount;
    });

    Event::assertDispatchedTimes(ModelChannelsUpdated::class, 1);
    Event::assertDispatched(ModelChannelsUpdated::class, fn (ModelChannelsUpdated $event): bool => $event->model->is($discount));
});

it('creates an automatic discount that takes 10% off matching cart lines only', function () {
    $currency = Currency::query()->sole();
    $collection = Collection::factory()->create();
    $shoe = ProductVariant::factory()->create();
    $hat = ProductVariant::factory()->create();
    $collection->products()->attach($shoe->product_id, ['position' => 1]);

    $cart = Cart::factory()->create(['currency_id' => $currency->id, 'channel_id' => $this->webstore->id]);

    foreach ([$shoe, $hat] as $variant) {
        Price::factory()->create([
            'price' => 5000,
            'min_quantity' => 1,
            'currency_id' => $currency->id,
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
        ]);

        $cart->lines()->create(['purchasable_type' => $variant->getMorphClass(), 'purchasable_id' => $variant->id, 'quantity' => 1]);
    }

    $this->creator->create(creatorTestDraft([
        'type' => 'amount_off',
        'name' => 'Shoes 10%',
        'percentage' => 10,
        'limitations' => ["collection:id:{$collection->id}"],
    ]));

    $lines = $cart->calculate()->lines->keyBy('purchasable_id');

    expect($lines[$shoe->id]->discountTotal->value)->toBe(500)
        ->and($lines[$hat->id]->discountTotal?->value ?? 0)->toBe(0);
});
