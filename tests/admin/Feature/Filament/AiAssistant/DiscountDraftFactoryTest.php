<?php

use Carbon\CarbonImmutable;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\DiscountDraft;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\DiscountDraftFactory;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\InvalidDiscountRequest;
use Lunar\DiscountTypes\AdvancedAmountOff;
use Lunar\DiscountTypes\BuyXGetY;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Brand;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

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

    $this->drafts = app(DiscountDraftFactory::class);
});

/**
 * The problems the factory reports for the arguments, or an empty list when they are valid.
 *
 * @return array<int, string>
 */
function draftTestProblems(DiscountDraftFactory $drafts, array $params): array
{
    try {
        $drafts->make($params);
    } catch (InvalidDiscountRequest $invalid) {
        return $invalid->problems;
    }

    return [];
}

function draftTestName(string $name): array
{
    return ['name' => new TranslatedText(collect(['en' => new Text($name)]))];
}

describe('missing essentials', function () {
    it('asks for the type and the name', function () {
        expect(draftTestProblems($this->drafts, ['percentage' => 10]))->toBe([
            'The discount type is missing: ask the user whether they want amount_off (a percentage or fixed amount off, or free shipping) or buy_x_get_y (buy items, get an item free).',
            'The discount name is missing: ask the user for one.',
        ]);
    });

    it('asks for the value of an amount off discount', function () {
        Collection::factory()->create(['attribute_data' => draftTestName('Summer')]);

        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Summer', 'limitations' => ['collection:Summer']]))
            ->toBe(['The discount value is missing: ask the user for a percentage, a fixed amount or free shipping.']);
    });

    it('asks for the reward items of a Buy X Get Y discount', function () {
        Product::factory()->create(['attribute_data' => draftTestName('Coffee Beans')]);

        expect(draftTestProblems($this->drafts, ['type' => 'buy_x_get_y', 'name' => 'Coffee gift', 'conditions' => ['product:Coffee Beans']]))
            ->toBe(['A buy_x_get_y discount needs at least one reward item (a product, variant or collection given) in rewards: ask the user.']);
    });

    it('reports every problem at once', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 150, 'priority' => 0, 'max_uses' => -1]))
            ->toHaveCount(3);
    });
});

describe('defaults', function () {
    it('fills in the defaults of a minimal request in a shop with one channel and one customer group', function () {
        $draft = $this->drafts->make(['type' => 'amount_off', 'name' => 'Winter sale', 'percentage' => 10]);

        expect($draft)->toBeInstanceOf(DiscountDraft::class)
            ->and($draft->type)->toBe(AdvancedAmountOff::class)
            ->and($draft->handle)->toBe('winter-sale')
            ->and($draft->startsAt)->toBeNull()
            ->and($draft->endsAt)->toBeNull()
            ->and($draft->priority)->toBe(1)
            ->and($draft->stop)->toBeFalse()
            ->and($draft->coupon)->toBeNull()
            ->and($draft->maxUses)->toBeNull()
            ->and($draft->maxUsesPerUser)->toBeNull()
            ->and($draft->channels->pluck('id')->all())->toBe([Channel::query()->sole()->id])
            ->and($draft->customerGroups->pluck('id')->all())->toBe([CustomerGroup::query()->sole()->id])
            ->and($draft->customers)->toBeEmpty()
            ->and($draft->data)->toBe(['fixed_value' => false, 'percentage' => 10, 'free_shipping' => false, 'min_prices' => []])
            ->and($draft->defaults)->toBe(['handle', 'starts_at', 'ends_at', 'priority', 'stop', 'channels', 'customer_groups']);
    });

    it('asks which customer groups when the shop has several and none is named', function () {
        $retail = CustomerGroup::query()->sole();
        $wholesale = CustomerGroup::factory()->create(['handle' => 'wholesale', 'name' => 'Wholesale', 'default' => false]);

        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Winter sale', 'percentage' => 10]))->toBe([
            "The shop has several customer groups: Retail (id:{$retail->id}), Wholesale (id:{$wholesale->id}). Ask the user which ones the discount applies to (all of them is a valid answer), then pass them in customer_groups.",
        ]);
    });

    it('asks which channels when the shop has several and none is named', function () {
        $webstore = Channel::query()->sole();
        $outlet = Channel::factory()->create(['handle' => 'outlet', 'name' => 'Outlet', 'default' => false]);

        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Winter sale', 'percentage' => 10]))->toBe([
            "The shop has several channels: Webstore (id:{$webstore->id}), Outlet (id:{$outlet->id}). Ask the user which ones the discount applies to (all of them is a valid answer), then pass them in channels.",
        ]);
    });

    it('adds a numeric suffix to a default handle that is taken', function () {
        Discount::factory()->create(['handle' => 'winter-sale']);
        Discount::factory()->create(['handle' => 'winter-sale-2']);

        expect($this->drafts->make(['type' => 'amount_off', 'name' => 'Winter sale', 'percentage' => 10])->handle)->toBe('winter-sale-3');
    });

    it('defaults a Buy X Get Y discount to a minimum quantity of 1 without automatic rewards', function () {
        Product::factory()->create(['attribute_data' => draftTestName('Coffee Beans')]);
        Product::factory()->create(['attribute_data' => draftTestName('Mug')]);

        $draft = $this->drafts->make(['type' => 'buy_x_get_y', 'name' => 'Mug gift', 'conditions' => ['product:Coffee Beans'], 'rewards' => ['product:Mug']]);

        expect($draft->data['min_qty'])->toBe(1)
            ->and($draft->data['automatically_add_rewards'])->toBeFalse()
            ->and($draft->isDefault('min_qty'))->toBeTrue()
            ->and($draft->isDefault('automatically_add_rewards'))->toBeTrue();
    });
});

describe('common discount settings', function () {
    it('ends a date-only end at the end of the day and starts a date-only start at its beginning', function () {
        $draft = $this->drafts->make(['type' => 'amount_off', 'name' => 'Summer', 'percentage' => 15, 'starts_at' => '2027-06-01', 'ends_at' => '2027-08-31']);

        expect($draft->startsAt->format('Y-m-d H:i:s'))->toBe('2027-06-01 00:00:00')
            ->and($draft->endsAt->format('Y-m-d H:i:s'))->toBe('2027-08-31 23:59:59')
            ->and($draft->endsAt->timezoneName)->toBe(config('app.timezone'));
    });

    it('takes the given settings', function () {
        $draft = $this->drafts->make([
            'type' => 'amount_off', 'name' => 'Summer', 'percentage' => 12.5, 'handle' => 'summer-2027',
            'starts_at' => '2027-06-01 08:30', 'priority' => 5, 'stop' => 'true', 'coupon' => 'summer15',
            'max_uses' => 100, 'max_uses_per_user' => '2', 'min_cart_amounts' => ['50'],
        ]);

        expect($draft->handle)->toBe('summer-2027')
            ->and($draft->startsAt->format('Y-m-d H:i'))->toBe('2027-06-01 08:30')
            ->and($draft->priority)->toBe(5)
            ->and($draft->stop)->toBeTrue()
            ->and($draft->coupon)->toBe('SUMMER15')
            ->and($draft->maxUses)->toBe(100)
            ->and($draft->maxUsesPerUser)->toBe(2)
            ->and($draft->data['percentage'])->toBe(12.5)
            ->and($draft->data['min_prices'])->toBe(['RON' => 5000])
            ->and($draft->defaults)->toBe(['ends_at', 'channels', 'customer_groups']);
    });

    it('restricts the discount to the given customer group and customer', function () {
        $wholesale = CustomerGroup::factory()->create(['handle' => 'wholesale', 'name' => 'Wholesale', 'default' => false]);
        $acme = Customer::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'company_name' => 'Acme Ltd']);

        $draft = $this->drafts->make(['type' => 'amount_off', 'name' => 'Trade', 'percentage' => 5, 'customer_groups' => ['Wholesale'], 'customers' => ['Acme Ltd']]);

        expect($draft->customerGroups->map->getKey()->all())->toBe([$wholesale->id])
            ->and($draft->customers->map->getKey()->all())->toBe([$acme->id])
            ->and($draft->isDefault('customer_groups'))->toBeFalse();
    });
});

describe('common settings are validated', function () {
    it('refuses a coupon another discount uses, in any case', function () {
        Discount::factory()->create(['coupon' => 'SUMMER15']);

        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Summer', 'percentage' => 15, 'coupon' => 'summer15']))
            ->toBe(['The coupon "SUMMER15" is already used by another discount: ask the user for another code.']);
    });

    it('refuses a given handle that is taken', function () {
        Discount::factory()->create(['handle' => 'summer']);

        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Summer', 'percentage' => 15, 'handle' => 'summer']))
            ->toBe(['The handle "summer" is already used by another discount: ask the user for another one, or leave handle out to generate one.']);
    });

    it('refuses an end that is not after the start', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Autumn', 'percentage' => 15, 'starts_at' => '2027-09-10', 'ends_at' => '2027-09-01']))
            ->toBe(['The end (2027-09-01 23:59) must be after the start (2027-09-10 00:00).']);
    });

    it('refuses an end in the past when the discount starts on creation', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Old', 'percentage' => 15, 'ends_at' => '2020-01-01']))
            ->toBe(['The end (2020-01-01 23:59) must be after the start (now, when it is created).']);
    });

    it('refuses an impossible date', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Leap', 'percentage' => 15, 'starts_at' => '2027-02-30']))
            ->toBe(['starts_at "2027-02-30" is not a date: use YYYY-MM-DD or YYYY-MM-DD HH:MM.']);
    });

    it('refuses a priority outside 1-100 and usage limits that are not positive whole numbers', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Sale', 'percentage' => 15, 'priority' => 101, 'max_uses' => 0, 'max_uses_per_user' => '1.5']))
            ->toBe([
                'priority must be a whole number from 1 to 100.',
                'max_uses must be a positive whole number.',
                'max_uses_per_user must be a whole number.',
            ]);
    });
});

describe('advanced amount off', function () {
    it('stores a fixed amount in the default currency in minor units', function () {
        $draft = $this->drafts->make(['type' => 'amount_off', 'name' => 'Ten off', 'fixed_amounts' => ['10']]);

        expect($draft->data)->toBe(['fixed_value' => true, 'fixed_values' => ['RON' => 1000], 'free_shipping' => false, 'min_prices' => []]);
    });

    it('takes fixed amounts in a named currency and refuses an unknown or disabled one', function () {
        Currency::factory()->create(['code' => 'EUR', 'default' => false, 'enabled' => true, 'decimal_places' => 2]);
        Currency::factory()->create(['code' => 'USD', 'default' => false, 'enabled' => false, 'decimal_places' => 2]);

        expect($this->drafts->make(['type' => 'amount_off', 'name' => 'Five off', 'fixed_amounts' => ['RON=25', 'eur=5']])->data['fixed_values'])
            ->toBe(['RON' => 2500, 'EUR' => 500])
            ->and(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Five off', 'fixed_amounts' => ['USD=5']]))
            ->toBe(['fixed_amounts: "USD" is not an enabled currency. Enabled currencies: RON, EUR.'])
            ->and(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Five off', 'fixed_amounts' => ['5 RON']]))
            ->toBe(['fixed_amounts: "5 RON" is not a positive amount; use "10" for the default currency or "EUR=10".']);
    });

    it('creates a free-shipping-only discount without a percentage', function () {
        $draft = $this->drafts->make(['type' => 'amount_off', 'name' => 'Ship free', 'coupon' => 'SHIPFREE', 'free_shipping' => true]);

        expect($draft->data)->toBe(['fixed_value' => false, 'percentage' => null, 'free_shipping' => true, 'min_prices' => []]);
    });

    it('refuses a percentage together with a fixed amount', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Both', 'percentage' => 10, 'fixed_amounts' => ['5']]))
            ->toBe(['A discount takes either a percentage or fixed amounts, not both: ask the user which one they want.']);
    });

    it('refuses a percentage that is not above 0 and at most 100', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Zero', 'percentage' => 0]))
            ->toBe(['percentage must be greater than 0 and at most 100.']);
    });

    it('takes limitations and exclusions of every kind', function () {
        $shoes = Collection::factory()->create(['attribute_data' => draftTestName('Shoes')]);
        $loafer = Product::factory()->create(['attribute_data' => draftTestName('Classic Loafer')]);
        $variant = ProductVariant::factory()->create(['product_id' => $loafer->id, 'sku' => 'LOAF-42']);

        $draft = $this->drafts->make([
            'type' => 'amount_off', 'name' => 'Shoes', 'percentage' => 20,
            'limitations' => ['collection:Shoes', 'brand:id:'.($brand = Brand::factory()->create())->id],
            'exclusions' => ['product:Classic Loafer', 'variant:LOAF-42'],
        ]);

        expect($draft->limitations->map(fn ($record) => [$record::class, $record->getKey()])->all())
            ->toBe([[$shoes::class, $shoes->id], [$brand::class, $brand->id]])
            ->and($draft->exclusions->map(fn ($record) => [$record::class, $record->getKey()])->all())
            ->toBe([[$loafer::class, $loafer->id], [$variant::class, $variant->id]]);
    });

    it('refuses Buy X Get Y settings and malformed items', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Mixed', 'percentage' => 10, 'conditions' => ['product:id:1'], 'min_qty' => 2, 'limitations' => ['Summer']]))
            ->toBe([
                'limitations: "Summer" must be kind:reference, where kind is product, variant, collection, brand (e.g. collection:Summer or product:id:12).',
                'conditions is only available for buy_x_get_y discounts.',
                'min_qty is only available for buy_x_get_y discounts.',
            ]);
    });
});

describe('a fixed-amount coupon needs a covering minimum cart amount', function () {
    it('refuses a fixed-amount coupon without a minimum cart amount', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Ten', 'coupon' => 'TEN', 'fixed_amounts' => ['10']]))
            ->toBe(['A fixed-amount coupon needs a minimum cart amount in RON that is at least the fixed amount: ask the user for one.']);
    });

    it('refuses a minimum cart amount below the fixed amount', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Ten', 'coupon' => 'TEN', 'fixed_amounts' => ['10'], 'min_cart_amounts' => ['5']]))
            ->toBe(['The minimum cart amount in RON must not be below the fixed amount.']);
    });

    it('accepts a minimum cart amount that covers the fixed amount', function () {
        expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Ten', 'coupon' => 'TEN', 'fixed_amounts' => ['10'], 'min_cart_amounts' => ['10']]))
            ->toBe([]);
    });
});

describe('buy x get y', function () {
    it('takes a gift with purchase with fixed reward quantities', function () {
        $coffee = Collection::factory()->create(['attribute_data' => draftTestName('Coffee')]);
        $mug = Product::factory()->create(['attribute_data' => draftTestName('Mug')]);

        $draft = $this->drafts->make([
            'type' => 'buy_x_get_y', 'name' => 'Mug gift', 'min_qty' => 2, 'automatically_add_rewards' => true,
            'conditions' => ['collection:Coffee'], 'rewards' => ['product:Mug'],
        ]);

        expect($draft->type)->toBe(BuyXGetY::class)
            ->and($draft->data)->toBe(['min_qty' => 2, 'reward_qty' => 1, 'max_reward_qty' => 1, 'automatically_add_rewards' => true, 'min_prices' => []])
            ->and($draft->conditions->map->getKey()->all())->toBe([$coffee->id])
            ->and($draft->rewards->map->getKey()->all())->toBe([$mug->id]);
    });

    it('refuses free shipping, amounts, limitations and a brand condition', function () {
        Product::factory()->create(['attribute_data' => draftTestName('Mug')]);

        expect(draftTestProblems($this->drafts, [
            'type' => 'buy_x_get_y', 'name' => 'Gift', 'free_shipping' => true, 'percentage' => 10,
            'limitations' => ['product:Mug'], 'conditions' => ['brand:Acme'], 'rewards' => ['product:Mug'],
        ]))->toBe([
            'conditions: "brand:Acme" must be kind:reference, where kind is product, variant, collection (e.g. collection:Summer or product:id:12).',
            'percentage is only available for amount_off discounts.',
            'free_shipping is only available for amount_off discounts.',
            'limitations is only available for amount_off discounts.',
        ]);
    });

    it('refuses a minimum quantity below 1', function () {
        Product::factory()->create(['attribute_data' => draftTestName('Mug')]);

        expect(draftTestProblems($this->drafts, ['type' => 'buy_x_get_y', 'name' => 'Gift', 'min_qty' => 0, 'conditions' => ['product:Mug'], 'rewards' => ['product:Mug']]))
            ->toBe(['min_qty must be a whole number of at least 1.']);
    });
});

it('reports a reference that matches no record', function () {
    expect(draftTestProblems($this->drafts, ['type' => 'amount_off', 'name' => 'Brands', 'percentage' => 10, 'exclusions' => ['brand:Nonexistent']]))
        ->toBe(['No brand matches "Nonexistent".']);
});

it('keeps dates in the application timezone', function () {
    config(['app.timezone' => 'Europe/Bucharest']);

    $draft = $this->drafts->make(['type' => 'amount_off', 'name' => 'Summer', 'percentage' => 15, 'ends_at' => '2027-08-31T20:59:59Z']);

    expect($draft->endsAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($draft->endsAt->format('Y-m-d H:i:s'))->toBe('2027-08-31 23:59:59')
        ->and($draft->endsAt->timezoneName)->toBe('Europe/Bucharest');
});
