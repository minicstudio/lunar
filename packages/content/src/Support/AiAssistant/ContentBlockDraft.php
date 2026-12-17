<?php

namespace Lunar\Content\Support\AiAssistant;

use Carbon\CarbonImmutable;

/**
 * A validated announcement or popup, ready to be summarized and created.
 */
final readonly class ContentBlockDraft
{
    /**
     * @param  string  $type  The content block type: announcement or popup.
     * @param  array<string, mixed>  $data  The block's data column, keyed as the admin create page stores it.
     * @param  CarbonImmutable|null  $startsAt  Null means shown from when it is created.
     * @param  CarbonImmutable|null  $endsAt  Null means no end.
     * @param  array<int, SummaryLine>  $lines  The settings the summary shows, in order.
     * @param  array<int, string>  $notes  Advisory notes the summary shows after the settings, in the app locale.
     */
    public function __construct(
        public string $type,
        public array $data,
        public bool $isActive,
        public int $sortOrder,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public array $lines,
        public array $notes = [],
    ) {}
}
