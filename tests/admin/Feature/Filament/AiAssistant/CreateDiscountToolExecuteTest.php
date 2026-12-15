<?php

use Lunar\Admin\Filament\Resources\DiscountResource;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\DiscountTypes\AdvancedAmountOff;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Discount;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpDiscountShop();

    Attribute::factory()->create([
        'attribute_type' => 'collection',
        'handle' => 'name',
        'type' => TranslatedText::class,
        'searchable' => true,
    ]);

    $this->group = CollectionGroup::factory()->create(['name' => 'Main']);
    $this->summer = Collection::factory()->create([
        'collection_group_id' => $this->group->id,
        'attribute_data' => executeTestName('Summer'),
    ]);

    $this->tool = $this->createDiscountTool();
    $this->staff = $this->makeDiscountStaff();
    $this->params = ['type' => 'amount_off', 'name' => 'Summer sale', 'percentage' => 15, 'coupon' => 'summer15', 'ends_at' => '2027-08-31', 'limitations' => ['collection:Summer']];
    $this->summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
});

/**
 * Collection attribute data with the given name.
 *
 * @return array<string, TranslatedText>
 */
function executeTestName(string $name): array
{
    return ['name' => new TranslatedText(collect(['en' => new Text($name)]))];
}

it('creates the approved discount exactly as summarized and links it', function () {
    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    $discount = Discount::query()->sole();

    expect($result)->toBe("Created the discount \"Summer sale\" (id:{$discount->id}). Admin link: ".DiscountResource::getUrl('edit', ['record' => $discount], panel: 'lunar'))
        ->and($discount->only(['name', 'handle', 'type', 'coupon']))->toBe(['name' => 'Summer sale', 'handle' => 'summer-sale', 'type' => AdvancedAmountOff::class, 'coupon' => 'SUMMER15'])
        ->and($discount->data)->toBe(['fixed_value' => false, 'percentage' => 15, 'free_shipping' => false, 'min_prices' => []])
        ->and($discount->starts_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($discount->ends_at->toDateTimeString())->toBe('2027-08-31 23:59:59')
        ->and($discount->collections()->wherePivot('type', 'limitation')->get()->modelKeys())->toBe([$this->summer->id])
        ->and($discount->discountables()->count())->toBe(0);
});

it('creates nothing when the coupon was taken after the approval request', function () {
    Discount::factory()->create(['coupon' => 'SUMMER15']);

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    expect($result)->toBe("The discount was not created:\n- The coupon \"SUMMER15\" is already used by another discount: ask the user for another code.")
        ->and(Discount::query()->count())->toBe(1);
});

it('creates nothing and returns the new summary when the approved summary no longer holds', function () {
    $this->summer->update(['attribute_data' => executeTestName('Summer 2026')]);
    $newSummer = Collection::factory()->create([
        'collection_group_id' => $this->group->id,
        'attribute_data' => executeTestName('Summer'),
    ]);

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $this->summary));

    expect($result)->toStartWith("The discount was not created:\n- It would no longer create what the user approved. Call create_discount again with the same arguments so the user can approve the new summary:\nName: Summer sale\n")
        ->toEndWith("Limitations: Collection: Main > Summer (id:{$newSummer->id})\nExclusions: None")
        ->and(Discount::query()->count())->toBe(0);
});

it('creates one discount when the same tool call is executed twice', function () {
    $context = $this->toolContext($this->staff, $this->summary);

    $created = $this->tool->executeApproved($this->params, $context);
    $repeated = $this->tool->executeApproved($this->params, $context);

    expect($repeated)->toBe("This approved request was already carried out, so nothing new was created.\n{$created}")
        ->and(Discount::query()->count())->toBe(1);
});

it('denies staff who lost the permission after the approval request', function () {
    $this->staff->revokePermissionTo(CreateDiscountTool::PERMISSION);

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff->fresh(), $this->summary));

    expect($result)->toContain('this user may not create discounts')
        ->and(Discount::query()->count())->toBe(0);
});
