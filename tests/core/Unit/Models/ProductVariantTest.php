<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Lunar\Exceptions\MissingCurrencyPriceException;
use Lunar\Facades\Pricing;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\MediaProductVariant;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxRate;
use Lunar\Models\TaxRateAmount;
use Lunar\Models\TaxZone;
use Lunar\Tests\Core\TestCase;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

uses(TestCase::class);

uses(RefreshDatabase::class);

test('can create prices through relationship', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
    ]);
    $currency = Currency::factory()->create([
        'decimal_places' => 2,
    ]);

    $variant->prices()->create([
        'price' => 199,
        'currency_id' => $currency->id,
    ]);

    expect($variant->prices)->toHaveCount(1);
});

test('shippable attribute is cast to bool', function () {
    $variant = ProductVariant::factory()->create([
        'shippable' => 0,
    ])->fresh();

    expect($variant->shippable)->toBeFalse()
        ->and($variant->isShippable())->toBeFalse()
        ->and($variant->getType())->toBe('digital');
});

test('can get correct price', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
    ]);
    $currency = Currency::factory()->create([
        'default' => true,
        'decimal_places' => 2,
    ]);

    $groupA = CustomerGroup::factory()->create([
        'handle' => 'default',
        'default' => true,
    ]);

    $groupB = CustomerGroup::factory()->create([
        'handle' => 'non_default',
        'default' => false,
    ]);

    $variant->prices()->createMany([
        [
            'price' => 100,
            'currency_id' => $currency->id,
            'min_quantity' => 1,
        ],
        [
            'price' => 90,
            'currency_id' => $currency->id,
            'customer_group_id' => $groupA->id,
            'min_quantity' => 1,
        ],
        [
            'price' => 80,
            'currency_id' => $currency->id,
            'customer_group_id' => $groupB->id,
            'min_quantity' => 1,
        ],
        [
            'price' => 30,
            'currency_id' => $currency->id,
            'customer_group_id' => $groupB->id,
            'min_quantity' => 5,
        ],
        [
            'price' => 60,
            'currency_id' => $currency->id,
            'min_quantity' => 5,
        ],
    ]);

    $variant = $variant->load('prices');

    expect(90)->toEqual(Pricing::for($variant)->get()->matched->price->value);
    expect(60)->toEqual(Pricing::qty(5)->for($variant)->get()->matched->price->value);
    expect(30)->toEqual(Pricing::qty(5)->customerGroup($groupB)->for($variant)->get()->matched->price->value);
    expect(80)->toEqual(Pricing::customerGroup($groupB)->for($variant)->get()->matched->price->value);
    expect(90)->toEqual(Pricing::customerGroup($groupA)->for($variant)->get()->matched->price->value);
});

test('can get correct price based on currency', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
    ]);

    $currencyA = Currency::factory()->create([
        'decimal_places' => 2,
        'default' => true,
    ]);

    $currencyB = Currency::factory()->create([
        'decimal_places' => 2,
        'default' => false,
    ]);

    $currencyC = Currency::factory()->create([
        'decimal_places' => 2,
        'default' => false,
    ]);

    $variant->prices()->createMany([
        [
            'price' => 100,
            'currency_id' => $currencyA->id,
            'min_quantity' => 1,
        ],
        [
            'price' => 200,
            'currency_id' => $currencyB->id,
            'min_quantity' => 1,
        ],
    ]);

    $variant = $variant->load('prices');

    expect(100)->toEqual(Pricing::currency($currencyA)->for($variant)->get()->matched->price->value);
    expect(200)->toEqual(Pricing::currency($currencyB)->for($variant)->get()->matched->price->value);

    $this->expectException(MissingCurrencyPriceException::class);
    expect(200)->toEqual(Pricing::currency($currencyC)->for($variant)->get()->matched->price->value);
});

test('can get correct price inc tax based on tax class', function () {
    Config::set('lunar.pricing.stored_inclusive_of_tax', false);

    $taxClassGeneric = TaxClass::factory()->create([
        'name' => 'Clothing',
    ]);
    $taxClassFood = TaxClass::factory()->create([
        'name' => 'Food',
    ]);

    $taxZoneIt = TaxZone::factory()->create([
        'name' => 'IT',
        'zone_type' => 'country',
        'price_display' => 'tax_inclusive',
        'active' => true,
        'default' => true,
    ]);

    $taxZoneFr = TaxZone::factory()->create([
        'name' => 'FR',
        'zone_type' => 'country',
        'price_display' => 'tax_inclusive',
        'active' => true,
        'default' => false,
    ]);

    $taxRateIt = TaxRate::factory()->create([
        'tax_zone_id' => $taxZoneIt->id,
        'name' => 'VAT',
    ]);

    $taxRateFr = TaxRate::factory()->create([
        'tax_zone_id' => $taxZoneFr->id,
        'name' => 'VAT',
    ]);

    TaxRateAmount::factory()->create([
        'tax_rate_id' => $taxRateIt->id,
        'tax_class_id' => $taxClassGeneric->id,
        'percentage' => 22,
    ]);
    TaxRateAmount::factory()->create([
        'tax_rate_id' => $taxRateFr->id,
        'tax_class_id' => $taxClassGeneric->id,
        'percentage' => 20,
    ]);
    TaxRateAmount::factory()->create([
        'tax_rate_id' => $taxRateIt->id,
        'tax_class_id' => $taxClassFood->id,
        'percentage' => 4,
    ]);

    $genericProduct = Product::factory()->create();
    $genericProductVariant = ProductVariant::factory()->create([
        'product_id' => $genericProduct->id,
        'tax_class_id' => $taxClassGeneric->id,
    ]);

    $foodProduct = Product::factory()->create();
    $foodProductVariant = ProductVariant::factory()->create([
        'product_id' => $foodProduct->id,
        'tax_class_id' => $taxClassFood->id,
    ]);

    $currency = Currency::factory()->create([
        'code' => 'EUR',
        'decimal_places' => 2,
        'default' => true,
    ]);

    Price::factory()->create([
        'price' => 10000,
        'currency_id' => $currency->id,
        'min_quantity' => 1,
        'priceable_type' => $genericProductVariant->getMorphClass(),
        'priceable_id' => $genericProductVariant->id,
    ]);
    Price::factory()->create([
        'price' => 8000,
        'currency_id' => $currency->id,
        'min_quantity' => 10,
        'priceable_type' => $genericProductVariant->getMorphClass(),
        'priceable_id' => $genericProductVariant->id,
    ]);
    Price::factory()->create([
        'price' => 400,
        'currency_id' => $currency->id,
        'min_quantity' => 1,
        'priceable_type' => $foodProductVariant->getMorphClass(),
        'priceable_id' => $foodProductVariant->id,
    ]);

    expect($genericProductVariant->pricing()->currency($currency)->get()->matched->priceIncTax()->value)->toEqual(12200);
    expect($foodProductVariant->pricing()->currency($currency)->get()->matched->priceIncTax()->value)->toEqual(416);
    expect($genericProductVariant->pricing()->qty(20)->currency($currency)->get()->matched->priceIncTax()->value)->toEqual(9760);
});

test('reports unpurchasable when soft-deleted', function () {
    $variant = ProductVariant::factory()->create();

    expect($variant->isPurchasable())->toBeTrue();

    $variant->delete();

    expect($variant->fresh()->isPurchasable())->toBeFalse();
});

test('reports unpurchasable when the parent product is draft', function () {
    $product = Product::factory()->create(['status' => 'draft']);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

    expect($variant->isPurchasable())->toBeFalse();

    $product->update(['status' => 'published']);

    expect($variant->fresh()->isPurchasable())->toBeTrue();
});

test('reports unpurchasable when the parent product is soft-deleted', function () {
    $product = Product::factory()->create(['status' => 'published']);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

    expect($variant->isPurchasable())->toBeTrue();

    $product->delete();

    expect($variant->fresh()->isPurchasable())->toBeFalse();
});

test('returns variant option values ordered by position', function () {
    $variant = ProductVariant::factory()->create();
    $option = ProductOption::factory()->create();

    // Attached deliberately out of position order. Without an explicit ORDER BY
    // the pivot rows would come back in attachment order ([3, 1, 2]); the
    // relationship must order by the option value's position so getOption()
    // (snapshotted onto order lines) is deterministic across database engines.
    $values = collect([3, 1, 2])->map(fn ($position) => ProductOptionValue::factory()->create([
        'product_option_id' => $option->id,
        'position' => $position,
    ]));

    $variant->values()->attach($values->pluck('id')->all());

    expect($variant->load('values')->values->pluck('position')->all())
        ->toBe([1, 2, 3]);
});

test('decreaseStock floors stock at zero for in_stock purchasable', function () {
    $variant = ProductVariant::factory()->create([
        'stock' => 2,
        'backorder' => 0,
        'purchasable' => 'in_stock',
    ]);

    $variant->decreaseStock(5);

    expect($variant->stock)->toBe(0)
        ->and($variant->backorder)->toBe(0);
});

test('decreaseStock floors stock at zero and reduces backorder when not in_stock', function () {
    $variant = ProductVariant::factory()->create([
        'stock' => 2,
        'backorder' => 10,
        'purchasable' => 'always',
    ]);

    $variant->decreaseStock(5);

    expect($variant->stock)->toBe(0)
        ->and($variant->backorder)->toBe(7);
});

test('preorder variants can be fulfilled at any positive quantity without stock', function () {
    $variant = ProductVariant::factory()->create([
        'stock' => 0,
        'backorder' => 0,
        'purchasable' => 'preorder',
    ]);

    expect($variant->canBeFulfilledAtQuantity(10))->toBeTrue();
});

test('decrease and increase leave preorder stock and backorder unchanged', function () {
    $variant = ProductVariant::factory()->create([
        'stock' => 0,
        'backorder' => 0,
        'purchasable' => 'preorder',
    ]);

    $variant->decreaseStock(5);
    $variant->increaseStock(5);

    expect($variant->stock)->toBe(0)
        ->and($variant->backorder)->toBe(0);
});

test('decreaseStock still decreases stock for always variants', function () {
    $variant = ProductVariant::factory()->create([
        'stock' => 4,
        'backorder' => 0,
        'purchasable' => 'always',
    ]);

    $variant->decreaseStock(1);

    expect($variant->stock)->toBe(3);
});

test('in stock or on backorder fulfillment uses stock plus backorder', function () {
    $variant = ProductVariant::factory()->create([
        'stock' => 1,
        'backorder' => 2,
        'purchasable' => 'in_stock_or_on_backorder',
    ]);

    expect($variant->canBeFulfilledAtQuantity(3))->toBeTrue()
        ->and($variant->canBeFulfilledAtQuantity(4))->toBeFalse();
});

test('stock assignment cannot go below zero', function () {
    $variant = ProductVariant::factory()->create(['stock' => 5]);

    $variant->stock = -3;

    expect($variant->stock)->toBe(0);
});

/**
 * Add a product image named after its role, so the chosen image is easy to identify.
 */
function addProductVariantTestImage(Product $product, string $name, bool $primary = false): Media
{
    return $product->addMedia(UploadedFile::fake()->image($name.'.jpg'))
        ->withCustomProperties(['name' => $name, 'primary' => $primary])
        ->toMediaCollection('images');
}

test('getThumbnail follows variant, general and product image precedence', function (string $scenario, string $expected, bool $eagerLoaded) {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $otherVariant = ProductVariant::factory()->create(['product_id' => $product->id]);

    $other = addProductVariantTestImage($product, 'other', primary: true);
    $generalFirst = addProductVariantTestImage($product, 'general-first');
    $generalPrimary = addProductVariantTestImage($product, 'general-primary');
    $variantLast = addProductVariantTestImage($product, 'variant-last');
    $variantFirst = addProductVariantTestImage($product, 'variant-first');

    $otherVariant->images()->attach($other->id, ['position' => 0, 'primary' => true]);

    if (str_starts_with($scenario, 'variant')) {
        $variant->images()->attach([
            $variantLast->id => ['position' => 2, 'primary' => $scenario === 'variant-primary'],
            $variantFirst->id => ['position' => 1, 'primary' => false],
        ]);
    } else {
        $otherVariant->images()->attach([
            $variantLast->id => ['position' => 2, 'primary' => false],
            $variantFirst->id => ['position' => 1, 'primary' => false],
        ]);
    }

    if (in_array($scenario, ['variant-primary', 'variant-first', 'general-primary'])) {
        $other->setCustomProperty('primary', false)->saveQuietly();
        $generalPrimary->setCustomProperty('primary', true)->saveQuietly();
    }

    if (str_starts_with($scenario, 'product')) {
        $otherVariant->images()->attach([
            $generalFirst->id => ['position' => 3, 'primary' => false],
            $generalPrimary->id => ['position' => 4, 'primary' => false],
        ]);
    }

    if ($scenario === 'product-first') {
        $other->setCustomProperty('primary', false)->saveQuietly();
    }

    $generalFirst->updateQuietly(['order_column' => 0]);

    $variant = $eagerLoaded
        ? ProductVariant::with(['images', 'product.media', 'product.variants.images'])->find($variant->id)
        : $variant->fresh();

    $thumbnail = $variant->getThumbnail();

    expect($thumbnail?->getCustomProperty('name'))->toBe($expected)
        ->and($variant->getThumbnailImage())->toBe($thumbnail->getUrl('small'));
})->with([
    'variant primary' => ['variant-primary', 'variant-last'],
    'variant first before general primary' => ['variant-first', 'variant-first'],
    'general primary' => ['general-primary', 'general-primary'],
    'general first before another variant primary' => ['general-first', 'general-first'],
    'all product primary' => ['product-primary', 'other'],
    'all product first in media order' => ['product-first', 'general-first'],
])->with(['lazy loaded' => false, 'eager loaded' => true]);

test('getThumbnail returns null and getThumbnailImage returns an empty string without media', function () {
    $variant = ProductVariant::factory()->create();

    expect($variant->getThumbnail())->toBeNull()
        ->and($variant->getThumbnailImage())->toBe('');
});

test('generalMedia leaves out the images assigned to any variant', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $otherVariant = ProductVariant::factory()->create(['product_id' => $product->id]);

    $general = addProductVariantTestImage($product, 'general');
    $variantImage = addProductVariantTestImage($product, 'variant');
    $otherImage = addProductVariantTestImage($product, 'other-variant');

    $variant->images()->attach($variantImage->id, ['position' => 0, 'primary' => true]);
    $otherVariant->images()->attach($otherImage->id, ['position' => 0, 'primary' => true]);

    expect($variant->fresh()->generalMedia()->modelKeys())->toBe([$general->id])
        ->and(ProductVariant::with('product.variants.images')->find($variant->id)->generalMedia()->modelKeys())
        ->toBe([$general->id]);
});

test('variant images fire MediaProductVariant model events when attached, updated or detached', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $media = addProductVariantTestImage($product, 'variant');

    $savedEvent = 'eloquent.saved: '.MediaProductVariant::class;
    $deletedEvent = 'eloquent.deleted: '.MediaProductVariant::class;

    Event::fake([$savedEvent, $deletedEvent]);

    $variant->images()->attach($media->id, ['position' => 0, 'primary' => false]);
    Event::assertDispatchedTimes($savedEvent, 1);

    // The admin's primary toggle saves the loaded pivot directly.
    $pivot = $variant->fresh()->images->first()->pivot;
    $pivot->primary = true;
    $pivot->save();
    Event::assertDispatchedTimes($savedEvent, 2);

    $variant->images()->updateExistingPivot($media->id, ['primary' => false]);
    Event::assertDispatchedTimes($savedEvent, 3);

    $variant->images()->detach($media->id);
    Event::assertDispatched($deletedEvent);

    expect($pivot)->toBeInstanceOf(MediaProductVariant::class);
});

/**
 * Add a product video named after its role. Videos are never primary in the admin;
 * $primary lets a test prove that the collection, not the flag, keeps them out of images.
 */
function addProductVariantTestVideo(Product $product, string $name, bool $primary = false): Media
{
    return $product->addMedia(videoUpload($name.'.mp4'))
        ->withCustomProperties(['name' => $name, 'primary' => $primary])
        ->toMediaCollection('videos');
}

test('getThumbnail never returns a video', function (bool $eagerLoaded) {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $video = addProductVariantTestVideo($product, 'video', primary: true);

    $variant->videos()->attach($video->id, ['position' => 0, 'primary' => true]);

    $load = fn (): ProductVariant => $eagerLoaded
        ? ProductVariant::with(['images', 'product.media', 'product.variants.images'])->find($variant->id)
        : $variant->fresh();

    expect($load()->getThumbnail())->toBeNull()
        ->and($load()->getThumbnailImage())->toBe('');

    $image = addProductVariantTestImage($product, 'image');
    $video->updateQuietly(['order_column' => 0]);

    expect($load()->getThumbnail()?->getKey())->toBe($image->id);
})->with(['lazy loaded' => false, 'eager loaded' => true]);

test('a variant with an attached video and image shows that image', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $video = addProductVariantTestVideo($product, 'video');
    $image = addProductVariantTestImage($product, 'image');
    addProductVariantTestImage($product, 'general', primary: true);

    $variant->videos()->attach($video->id, ['position' => 0, 'primary' => false]);
    $variant->images()->attach($image->id, ['position' => 1, 'primary' => false]);

    $variant = $variant->fresh();

    expect($variant->images->modelKeys())->toBe([$image->id])
        ->and($variant->videos->modelKeys())->toBe([$video->id])
        ->and($variant->getThumbnail()?->getKey())->toBe($image->id);
});

test('generalMedia leaves out videos', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

    $video = addProductVariantTestVideo($product, 'video');
    $image = addProductVariantTestImage($product, 'image');
    $video->updateQuietly(['order_column' => 0]);

    expect($variant->fresh()->generalMedia()->modelKeys())->toBe([$image->id])
        ->and(ProductVariant::with('product.variants.images')->find($variant->id)->generalMedia()->modelKeys())
        ->toBe([$image->id]);
});

test('videos follow the pivot position and generalVideos leave out videos attached to any variant', function (bool $eagerLoaded) {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $otherVariant = ProductVariant::factory()->create(['product_id' => $product->id]);

    $videoA = addProductVariantTestVideo($product, 'a');
    $videoB = addProductVariantTestVideo($product, 'b');
    $videoC = addProductVariantTestVideo($product, 'c');
    $videoD = addProductVariantTestVideo($product, 'd');
    addProductVariantTestImage($product, 'image');

    $variant->videos()->attach([
        $videoC->id => ['position' => 0, 'primary' => false],
        $videoA->id => ['position' => 1, 'primary' => false],
    ]);
    $otherVariant->videos()->attach($videoB->id, ['position' => 0, 'primary' => false]);

    $variant = $eagerLoaded
        ? ProductVariant::with(['videos', 'product.media', 'product.variants.videos'])->find($variant->id)
        : $variant->fresh();

    expect($variant->videos->modelKeys())->toBe([$videoC->id, $videoA->id])
        ->and($variant->images)->toBeEmpty()
        ->and($variant->generalVideos()->modelKeys())->toBe([$videoD->id])
        ->and($product->fresh()->videos->modelKeys())->toEqualCanonicalizing([$videoA->id, $videoB->id, $videoC->id, $videoD->id]);
})->with(['lazy loaded' => false, 'eager loaded' => true]);

test('generalVideos reads loaded variant videos without extra queries', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $attached = addProductVariantTestVideo($product, 'attached');
    $general = addProductVariantTestVideo($product, 'general');

    $variant->videos()->attach($attached->id, ['position' => 0, 'primary' => false]);

    $variant = ProductVariant::with(['product.media', 'product.variants.videos'])->find($variant->id);

    DB::enableQueryLog();

    expect($variant->generalVideos()->modelKeys())->toBe([$general->id])
        ->and(DB::getQueryLog())->toBeEmpty();
});
