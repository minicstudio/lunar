<?php

use Livewire\Livewire;
use Lunar\Content\Filament\Resources\AnnouncementResource\Pages\ListAnnouncements;
use Lunar\Content\Filament\Resources\PopupResource\Pages\ListPopups;
use Lunar\Content\Models\ContentBlock;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->setUpContentShop();
    $this->actingAs($this->makeAiStaff(admin: true), 'staff');
});

/**
 * A content block of the given type, marked as created by the assistant when asked.
 *
 * @param  array<string, mixed>  $data
 */
function listBadgeTestBlock(string $type, array $data, bool $createdByAi): ContentBlock
{
    $block = new ContentBlock(['type' => $type, 'data' => $data, 'is_active' => true, 'sort_order' => 0]);
    $block->created_by_ai = $createdByAi;
    $block->save();

    return $block;
}

it('shows the AI badge only for announcements the assistant created, and sorts them first', function () {
    $manual = listBadgeTestBlock('announcement', ['text' => ['hu' => '<p>Kézi</p>', 'ro' => '<p>Manual</p>']], createdByAi: false);
    $fromChat = listBadgeTestBlock('announcement', ['text' => ['hu' => '<p>Chatből</p>', 'ro' => '<p>Din chat</p>']], createdByAi: true);

    Livewire::test(ListAnnouncements::class)
        ->assertTableColumnStateSet('created_by_ai', 'AI', $fromChat)
        ->assertTableColumnStateSet('created_by_ai', '', $manual)
        ->sortTable('created_by_ai', 'desc')
        ->assertCanSeeTableRecords([$fromChat, $manual], inOrder: true);
});

it('shows the AI badge only for popups the assistant created, and sorts them first', function () {
    $manual = listBadgeTestBlock('popup', ['title' => ['hu' => 'Kézi', 'ro' => 'Manual']], createdByAi: false);
    $fromChat = listBadgeTestBlock('popup', ['title' => ['hu' => 'Chatből', 'ro' => 'Din chat']], createdByAi: true);

    Livewire::test(ListPopups::class)
        ->assertTableColumnStateSet('created_by_ai', 'AI', $fromChat)
        ->assertTableColumnStateSet('created_by_ai', '', $manual)
        ->sortTable('created_by_ai', 'desc')
        ->assertCanSeeTableRecords([$fromChat, $manual], inOrder: true);
});
