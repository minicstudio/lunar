<?php

namespace Lunar\Content\Support\AiAssistant;

use Lunar\Content\Models\ContentBlock;

final class ContentBlockCreator
{
    /**
     * Creates the content block as the admin create page stores it, marked as created by the assistant.
     */
    public function create(ContentBlockDraft $draft): ContentBlock
    {
        $block = new ContentBlock([
            'type' => $draft->type,
            'data' => $draft->data,
            'is_active' => $draft->isActive,
            'sort_order' => $draft->sortOrder,
            'starts_at' => $draft->startsAt,
            'ends_at' => $draft->endsAt,
        ]);

        $block->created_by_ai = true;
        $block->save();

        return $block;
    }
}
