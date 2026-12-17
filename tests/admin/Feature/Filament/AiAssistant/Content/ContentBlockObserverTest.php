<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lunar\Content\Models\ContentBlock;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Cache::put('content.announcements', ['the old list'], 300);
});

/**
 * Saves a new announcement.
 */
function observerTestSaveAnnouncement(): ContentBlock
{
    return ContentBlock::query()->create([
        'type' => 'announcement',
        'data' => ['text' => ['hu' => '<p>Új</p>']],
        'is_active' => true,
        'sort_order' => 0,
    ]);
}

it('clears the cached announcements only once the transaction that saves one commits', function () {
    $cachedBeforeCommit = null;

    DB::transaction(function () use (&$cachedBeforeCommit): void {
        observerTestSaveAnnouncement();

        $cachedBeforeCommit = Cache::has('content.announcements');
    });

    expect($cachedBeforeCommit)->toBeTrue()
        ->and(Cache::has('content.announcements'))->toBeFalse();
});

it('clears the cached announcements at once when saved outside a transaction', function () {
    observerTestSaveAnnouncement();

    expect(Cache::has('content.announcements'))->toBeFalse();
});
