<?php

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Lunar\Content\Filament\Resources\AnnouncementResource;
use Lunar\Content\Models\ContentBlock;
use Lunar\Content\Support\AiAssistant\AnnouncementDraftFactory;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;
use Spatie\Activitylog\Models\Activity;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();

    $this->tool = $this->createAnnouncementTool();
    $this->staff = $this->makeContentStaff();
    $this->params = [
        'text' => ['hu=**Ingyenes** szállítás 300 lej felett', 'ro=Livrare **gratuită** peste 300 lei'],
        'background_color' => '#dc2626',
        'closable' => true,
        'ends_at' => now()->addDays(5)->format('Y-m-d'),
    ];
});

/**
 * The ai-assistant log entries, oldest first.
 *
 * @return Collection<int, Activity>
 */
function announcementToolTestEntries(): Collection
{
    return Activity::query()->where('log_name', 'ai-assistant')->orderBy('id')->get();
}

/**
 * The message of the refusal the prepare() call throws, or null when it returns a summary.
 */
function announcementToolTestRefusal(Closure $prepare): ?string
{
    try {
        $prepare();
    } catch (WriteToolRefusal $refusal) {
        return $refusal->getMessage();
    }

    return null;
}

it('returns the summary for approval, records the request and creates nothing', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff, userMessage: 'Piros sáv: ingyenes szállítás'));
    $entry = announcementToolTestEntries()->sole();

    expect($summary)->toStartWith("Banner Text (hu): **Ingyenes** szállítás 300 lej felett\nBanner Text (ro): Livrare **gratuită** peste 300 lei\n")
        ->and(ContentBlock::query()->count())->toBe(0)
        ->and($entry->only(['event', 'description', 'subject_id']))->toBe(['event' => 'prepare', 'description' => 'requested', 'subject_id' => null])
        ->and($entry->causer->is($this->staff))->toBeTrue()
        ->and($entry->properties->all())->toBe([
            'tool' => 'create_announcement',
            'outcome' => 'requested',
            'prompt' => 'Piros sáv: ingyenes szállítás',
            'conversation_id' => 'conversation-1',
            'tool_call_id' => 'call_1',
            'arguments' => $this->params,
            'result' => $summary,
        ]);
});

it('refuses an invalid request with every problem, records it and creates nothing', function () {
    $params = ['text' => ['hu=Ingyenes szállítás'], 'background_color' => 'red'];

    $message = announcementToolTestRefusal(fn () => $this->tool->prepare($params, $this->toolContext($this->staff)));

    expect($message)->toBe(implode("\n", [
        'The announcement cannot be set up yet:',
        '- text has no text in: ro. Translate it into these languages yourself and call the tool again; do not ask the user.',
        '- background_color "red" must be a hex colour code such as #dc2626: convert colour names to hex codes yourself.',
        'Fix these points as each one says, asking the user when you need information from them, then call create_announcement again.',
    ]))
        ->and(announcementToolTestEntries()->sole()->only(['description', 'properties']))->toEqual([
            'description' => 'invalid',
            'properties' => collect([
                'tool' => 'create_announcement',
                'outcome' => 'invalid',
                'prompt' => 'Create a summer discount',
                'conversation_id' => 'conversation-1',
                'tool_call_id' => 'call_1',
                'arguments' => $params,
                'result' => $message,
            ]),
        ])
        ->and(ContentBlock::query()->count())->toBe(0);
});

it('refuses staff who may not manage content and records the denial', function (Closure $participant) {
    $message = announcementToolTestRefusal(fn () => $this->tool->prepare($this->params, $this->toolContext($participant->call($this))));

    expect($message)->toBe('The announcement was not created: this user may not manage content (it needs the content:manage permission). Tell the user; do not call the tool again.')
        ->and(announcementToolTestEntries()->sole()->description)->toBe('denied');
})->with([
    'staff without content:manage' => fn () => $this->makeContentStaff(canManageContent: false),
    'a customer account' => fn () => new stdClass,
]);

it('creates the approved announcement exactly as summarized and records it', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    $block = ContentBlock::query()->sole();
    $draft = app(AnnouncementDraftFactory::class)->make($this->params);
    [, $created] = announcementToolTestEntries()->all();

    expect($block->type)->toBe('announcement')
        ->and($block->data)->toBe($draft->data)
        ->and($block->data['text'])->toBe(['hu' => '<p><strong>Ingyenes</strong> szállítás 300 lej felett</p>', 'ro' => '<p>Livrare <strong>gratuită</strong> peste 300 lei</p>'])
        ->and($block->data['bg_color'])->toBe('#dc2626')
        ->and($block->data['is_closable'])->toBeTrue()
        ->and($block->is_active)->toBeTrue()
        ->and($block->sort_order)->toBe(0)
        ->and($block->starts_at)->toBeNull()
        ->and($block->ends_at->format('Y-m-d H:i:s'))->toBe(now()->addDays(5)->endOfDay()->format('Y-m-d H:i:s'))
        ->and($block->created_by_ai)->toBeTrue()
        ->and($result)->toBe("Created the announcement (id:{$block->id}). Admin link: ".AnnouncementResource::getUrl('edit', ['record' => $block], panel: 'lunar'))
        ->and($created->only(['event', 'description']))->toBe(['event' => 'execute', 'description' => 'created'])
        ->and($created->subject->is($block))->toBeTrue()
        ->and($created->causer->is($this->staff))->toBeTrue()
        ->and($created->properties->only(['tool', 'tool_call_id', 'arguments', 'result'])->all())->toBe([
            'tool' => 'create_announcement',
            'tool_call_id' => 'call_1',
            'arguments' => $this->params,
            'result' => $result,
        ]);
});

it('shows the new announcement on the storefront at once', function () {
    Cache::put('content.announcements', collect(), 300);

    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    expect(ContentBlock::query()->ofType('announcement')->active()->pluck('id')->all())->toBe([ContentBlock::query()->sole()->id])
        ->and(Cache::has('content.announcements'))->toBeFalse();
});

it('creates nothing more when the approved call runs again', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    $first = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));
    $second = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    expect(ContentBlock::query()->count())->toBe(1)
        ->and($second)->toBe("This approved request was already carried out, so nothing new was created.\n{$first}")
        ->and(announcementToolTestEntries()->pluck('description')->all())->toBe(['requested', 'created']);
});

it('creates nothing and returns the new summary when the request no longer matches the approved one', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    config(['lunar.content.announcement_default_text_color' => '#000000']);

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));
    $newSummary = $this->tool->prepare($this->params, $this->toolContext($this->staff, toolCallId: 'call_2'));

    expect(ContentBlock::query()->count())->toBe(0)
        ->and($result)->toBe("The announcement was not created:\n- It would no longer create what the user approved. Call create_announcement again with the same arguments so the user can approve the new summary:\n{$newSummary}")
        ->and($newSummary)->toContain('Text Color: #000000 (default)')
        ->and(announcementToolTestEntries()->pluck('description')->all())->toBe(['requested', 'invalid', 'requested']);
});

it('refuses an approval after the staff member lost the permission', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));
    $this->staff->revokePermissionTo('content:manage');
    $this->staff->refresh();

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    expect($result)->toStartWith('The announcement was not created: this user may not manage content')
        ->and(ContentBlock::query()->count())->toBe(0)
        ->and(announcementToolTestEntries()->pluck('description')->all())->toBe(['requested', 'denied']);
});

it('leaves no announcement when writing the created entry fails, and logs the failure', function () {
    $summary = $this->tool->prepare($this->params, $this->toolContext($this->staff));

    Event::listen('eloquent.creating: '.Activity::class, function (Activity $entry): void {
        if ($entry->log_name === 'ai-assistant' && $entry->description === 'created') {
            throw new RuntimeException('Disk full');
        }
    });
    Log::spy();

    $result = $this->tool->executeApproved($this->params, $this->toolContext($this->staff, $summary));

    expect($result)->toBe('The announcement was not created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.')
        ->and(ContentBlock::query()->count())->toBe(0)
        ->and(announcementToolTestEntries()->pluck('description')->all())->toBe(['requested', 'failed']);

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $message === "The AI assistant's create_announcement tool failed: Disk full"
        && $context['tool_call_id'] === 'call_1'
        && $context['arguments'] === $this->params)->once();
});
