<?php

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool;
use Lunar\Models\Currency;
use Lunar\Models\Discount;
use Lunar\Models\Discountable;
use Lunar\Models\Product;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\TestCase;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;
use Spatie\Activitylog\CauserResolver;
use Spatie\Activitylog\Models\Activity;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpDiscountShop();

    $this->tool = $this->createDiscountTool();
    $this->staff = $this->makeDiscountStaff();
    $this->params = ['type' => 'amount_off', 'name' => 'Summer sale', 'percentage' => 15];
});

/**
 * The create_discount entries of the ai-assistant log, oldest first.
 *
 * @return Collection<int, Activity>
 */
function auditTestEntries(): Collection
{
    return Activity::query()->where('log_name', 'ai-assistant')->orderBy('id')->get();
}

/**
 * Runs prepare() and swallows the refusal it throws.
 *
 * @param  array<string, mixed>  $params
 */
function auditTestPrepare(CreateDiscountTool $tool, array $params, object $participant, TestCase $test): void
{
    try {
        $tool->prepare($params, (fn () => $this->toolContext($participant))->call($test));
    } catch (WriteToolRefusal) {
    }
}

it('records a request shown for approval', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));

    $entry = auditTestEntries()->sole();

    expect($entry->only(['event', 'description', 'subject_id']))->toBe(['event' => 'prepare', 'description' => 'requested', 'subject_id' => null])
        ->and($entry->causer->is($this->staff))->toBeTrue()
        ->and($entry->properties->all())->toBe([
            'tool' => 'create_discount',
            'outcome' => 'requested',
            'prompt' => 'Create a summer discount',
            'conversation_id' => 'conversation-1',
            'tool_call_id' => 'call_1',
            'arguments' => $this->params,
            'result' => $summary,
        ]);
});

it('records the created discount as the subject', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    [$requested, $created] = auditTestEntries()->all();
    $discount = Discount::query()->sole();

    expect($requested->description)->toBe('requested')
        ->and($created->only(['event', 'description']))->toBe(['event' => 'execute', 'description' => 'created'])
        ->and($created->subject->is($discount))->toBeTrue()
        ->and($created->causer->is($this->staff))->toBeTrue()
        ->and($created->properties->only(['outcome', 'prompt', 'conversation_id', 'tool_call_id', 'arguments', 'result'])->all())->toBe([
            'outcome' => 'created',
            'prompt' => 'Create a summer discount',
            'conversation_id' => 'conversation-1',
            'tool_call_id' => 'call_1',
            'arguments' => $this->params,
            'result' => $result,
        ]);
});

it('records an invalid request', function () {
    auditTestPrepare($this->tool, ['type' => 'amount_off', 'percentage' => 15], $this->staff, $this);

    $entry = auditTestEntries()->sole();

    expect($entry->description)->toBe('invalid')
        ->and($entry->causer->is($this->staff))->toBeTrue()
        ->and($entry->properties['result'])->toContain('The discount name is missing');
});

it('records a denied call, with the staff member as causer when there is one', function (Closure $participant, bool $hasCauser) {
    $participant = $participant->call($this);

    auditTestPrepare($this->tool, $this->params, $participant, $this);
    $this->tool->executeApproved($this->params, $this->toolContext($participant, 'Name: Summer sale'));

    $entries = auditTestEntries();

    expect($entries->pluck('description', 'event')->all())->toBe(['prepare' => 'denied', 'execute' => 'denied'])
        ->and($entries->every(fn (Activity $entry): bool => $hasCauser ? $entry->causer->is($participant) : $entry->causer_id === null))->toBeTrue()
        ->and($entries->first()->properties['result'])->toContain('this user may not create discounts')
        ->and(Discount::query()->count())->toBe(0);
})->with([
    'staff without the permission' => [fn () => $this->makeDiscountStaff(canManageDiscounts: false), true],
    'not a staff member' => [fn () => new stdClass, false],
]);

it('records a call that failed while preparing', function () {
    Event::listen('eloquent.retrieved: '.Currency::modelClass(), fn () => throw new RuntimeException('Database is gone'));

    auditTestPrepare($this->tool, $this->params, $this->staff, $this);

    expect(auditTestEntries()->sole()->only(['event', 'description']))->toBe(['event' => 'prepare', 'description' => 'failed']);
});

it('records a failed creation and leaves no created entry', function (Closure $breakCreation) {
    $params = [...$this->params, 'limitations' => ['product:id:'.Product::factory()->create()->id]];
    $summary = $this->tool->prepare($params, $this->toolContext($this->staff));

    $breakCreation();

    $result = $this->tool->executeApproved($params, $this->toolContext($this->staff, $summary));

    expect($result)->toStartWith('The discount was not created because of an unexpected error')
        ->and(auditTestEntries()->pluck('description')->all())->toBe(['requested', 'failed'])
        ->and(Discount::query()->count())->toBe(0)
        ->and(Activity::query()->where('subject_type', (new Discount)->getMorphClass())->count())->toBe(0);
})->with([
    'saving a limitation fails' => fn () => Event::listen('eloquent.creating: '.Discountable::modelClass(), fn () => throw new RuntimeException('Disk full')),
    'saving the created entry fails' => fn () => Event::listen('eloquent.creating: '.Activity::class, function (Activity $entry): void {
        if ($entry->log_name === 'ai-assistant' && $entry->description === 'created') {
            throw new RuntimeException('Disk full');
        }
    }),
]);

it('attributes the discount\'s own created entry to the staff member and resets the causer afterwards', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    $discountEntry = Activity::query()
        ->where('log_name', 'lunar')
        ->where('subject_type', (new Discount)->getMorphClass())
        ->where('description', 'created')
        ->sole();

    expect($discountEntry->causer->is($this->staff))->toBeTrue()
        ->and(app(CauserResolver::class)->resolve())->toBeNull();
});
