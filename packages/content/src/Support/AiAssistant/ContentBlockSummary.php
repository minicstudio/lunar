<?php

namespace Lunar\Content\Support\AiAssistant;

use Carbon\CarbonImmutable;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;

/**
 * The plain-text summary of a content block draft that the staff member approves in the chat,
 * in the app locale.
 */
final class ContentBlockSummary
{
    public function __construct(
        private readonly TranslatedTexts $texts,
    ) {}

    /**
     * One line per setting (defaults marked), one line per language for each translated text,
     * then the notes.
     */
    public function render(ContentBlockDraft $draft): string
    {
        $codes = $this->texts->codes();
        $lines = [];

        foreach ($draft->lines as $line) {
            array_push($lines, ...$this->lines($line, $codes));
        }

        foreach ($draft->notes as $note) {
            $lines[] = $this->text('note').': '.$note;
        }

        return implode("\n", $lines);
    }

    /**
     * The summary lines of one setting: one per language for a translated text.
     *
     * @param  array<int, string>  $codes  The shop's language codes in order.
     * @return array<int, string>
     */
    private function lines(SummaryLine $line, array $codes): array
    {
        $label = __($line->label);
        $marker = $line->isDefault ? ' ('.$this->text('default').')' : '';

        if (! is_array($line->value)) {
            return [$this->line($label, $this->value($line->value, $line->whenEmpty), $marker)];
        }

        $translations = $line->value;

        return collect($codes)
            ->filter(fn (string $code): bool => array_key_exists($code, $translations))
            ->map(fn (string $code): string => $this->line("{$label} ({$code})", $translations[$code], $marker))
            ->values()
            ->all();
    }

    /**
     * "Label: value", or the label followed by the indented lines of a multi-line value.
     */
    private function line(string $label, string $value, string $marker): string
    {
        if (! str_contains($value, "\n")) {
            return "{$label}: {$value}{$marker}";
        }

        $indented = collect(explode("\n", $value))->map(fn (string $line): string => rtrim('  '.$line))->implode("\n");

        return "{$label}:{$marker}\n{$indented}";
    }

    /**
     * A single value as text.
     *
     * @param  string|null  $whenEmpty  The summary text key shown for a null value.
     */
    private function value(string|int|bool|CarbonImmutable|null $value, ?string $whenEmpty): string
    {
        return match (true) {
            $value === null => $this->text($whenEmpty ?? 'no_end'),
            is_bool($value) => $this->text($value ? 'yes' : 'no'),
            $value instanceof CarbonImmutable => $value->format('Y-m-d H:i:s T'),
            default => (string) $value,
        };
    }

    /**
     * A summary text of the Content AI tools.
     */
    private function text(string $key): string
    {
        return __("lunarpanel.content::plugin.ai_tool.summary.{$key}");
    }
}
