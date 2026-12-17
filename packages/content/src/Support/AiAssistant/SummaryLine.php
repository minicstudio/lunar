<?php

namespace Lunar\Content\Support\AiAssistant;

use Carbon\CarbonImmutable;

final readonly class SummaryLine
{
    /**
     * @param  string  $label  The translation key of the setting's admin form label.
     * @param  string|int|bool|CarbonImmutable|array<string, string>|null  $value  A text, a number, yes or no, a date, or
     *                                                                             one text per language code; null for a start or end that is not set.
     * @param  bool  $isDefault  Whether the value was filled in by default rather than given in the request.
     * @param  string|null  $whenEmpty  The summary text key shown for a null value: immediately or no_end.
     */
    public function __construct(
        public string $label,
        public string|int|bool|CarbonImmutable|array|null $value,
        public bool $isDefault = false,
        public ?string $whenEmpty = null,
    ) {}
}
