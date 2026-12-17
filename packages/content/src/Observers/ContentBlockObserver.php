<?php

namespace Lunar\Content\Observers;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Cache;
use Lunar\Content\Models\ContentBlock;

/**
 * Clears the storefront content cache once the change is committed, so a storefront request
 * made while a transaction is still open cannot cache the old list again.
 */
class ContentBlockObserver implements ShouldHandleEventsAfterCommit
{
    /**
     * Clear cached storefront content when a block changes.
     */
    public function saved(ContentBlock $block): void
    {
        $this->clearTypeCache($block);
    }

    /**
     * Clear cached storefront content when a block is deleted.
     */
    public function deleted(ContentBlock $block): void
    {
        $this->clearTypeCache($block);
    }

    protected function clearTypeCache(ContentBlock $block): void
    {
        match ($block->type) {
            'announcement' => Cache::forget('content.announcements'),
            'popup' => Cache::forget('content.popups'),
            'hero' => Cache::forget('content.heroes'),
            'menu_item' => Cache::forget('content.menu_items'),
            'faq_item' => Cache::forget('content.faq_items'),
            'contact_info' => Cache::forget('content.contact_info'),
            default => null,
        };
    }
}
