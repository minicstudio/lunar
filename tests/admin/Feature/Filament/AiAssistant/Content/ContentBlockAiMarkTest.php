<?php

use Illuminate\Support\Facades\DB;
use Lunar\Content\Models\ContentBlock;
use Lunar\Tests\Admin\Feature\Filament\AiAssistant\Content\TestCase;

uses(TestCase::class);

/**
 * The attributes the admin Create announcement page passes to create().
 *
 * @return array<string, mixed>
 */
function aiMarkTestAnnouncementAttributes(): array
{
    return [
        'type' => 'announcement',
        'data' => [
            'text' => ['hu' => '<p>Ingyenes szállítás</p>', 'ro' => '<p>Livrare gratuită</p>'],
            'link_url' => null,
            'link_label' => ['hu' => null, 'ro' => null],
            'bg_color' => '#4f46e5',
            'text_color' => '#ffffff',
            'is_closable' => false,
        ],
        'is_active' => true,
        'sort_order' => 0,
        'starts_at' => null,
        'ends_at' => null,
    ];
}

it('leaves a block created in the admin unmarked, and ignores the mark among the attributes', function () {
    $block = ContentBlock::query()->create(aiMarkTestAnnouncementAttributes());
    $forged = ContentBlock::query()->create([...aiMarkTestAnnouncementAttributes(), 'created_by_ai' => true]);

    expect($block->refresh()->created_by_ai)->toBeFalse()
        ->and($forged->refresh()->created_by_ai)->toBeFalse();
});

it('stores the mark when it is set on the block', function () {
    $block = new ContentBlock(aiMarkTestAnnouncementAttributes());
    $block->created_by_ai = true;
    $block->save();

    expect($block->refresh()->created_by_ai)->toBeTrue()
        ->and(DB::table('content_blocks')->value('created_by_ai'))->toEqual(1);
});
