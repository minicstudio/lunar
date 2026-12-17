<?php

namespace Lunar\Content\Support\AiAssistant;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lunar\Models\Language;

/**
 * Reads a translatable text the assistant gives as `code=text` entries, one per shop language,
 * and turns its Markdown into the HTML the admin rich text editor stores.
 */
final class TranslatedTexts
{
    /**
     * The CommonMark options for every text: raw HTML is escaped and unsafe links lose their href.
     *
     * @var array<string, mixed>
     */
    private const MARKDOWN_OPTIONS = [
        'html_input' => 'escape',
        'allow_unsafe_links' => false,
    ];

    /**
     * The shop's language codes, the default language first.
     *
     * @return array<int, string>
     */
    public function codes(): array
    {
        return $this->languages()->pluck('code')->all();
    }

    /**
     * The shop's languages for the assistant, e.g. "hu (default), ro".
     */
    public function describe(): string
    {
        return $this->languages()
            ->map(fn (Language $language): string => $language->code.($language->default ? ' (default)' : ''))
            ->implode(', ');
    }

    /**
     * One text per shop language from `code=text` entries; codes match case-insensitively and
     * the entry is split at its first `=`.
     *
     * @param  string  $key  The parameter name, for the problems.
     * @param  array<int, string>  $entries  The entries the assistant gave.
     * @param  bool  $required  Whether the text must be given.
     * @param  int|null  $maxLength  The most characters one language's text may have.
     * @return array<string, string> Language code => text, in the shop's language order; empty when not given.
     *
     * @throws InvalidContentRequest Listing every problem of the parameter.
     */
    public function parse(string $key, array $entries, bool $required, ?int $maxLength = null): array
    {
        $languages = $this->languages();
        $codes = $languages->mapWithKeys(fn (Language $language): array => [Str::lower($language->code) => $language->code]);
        $problems = [];
        $texts = [];

        if ($entries === []) {
            if ($required) {
                throw InvalidContentRequest::because("{$key} is missing: write it from what the user asked for, in every shop language ({$this->describe()}), or ask the user what it should say.");
            }

            return [];
        }

        foreach ($entries as $entry) {
            [$given, $text] = array_pad(explode('=', $entry, 2), 2, null);
            $code = $codes->get(Str::lower(trim((string) $given)));

            if ($text === null || trim((string) $given) === '') {
                $problems[] = "{$key}: \"{$entry}\" must be code=text, where code is a shop language: {$this->describe()}.";

                continue;
            }

            if ($code === null) {
                $problems[] = "{$key}: \"{$given}\" is not a shop language. Shop languages: {$this->describe()}.";

                continue;
            }

            if (array_key_exists($code, $texts)) {
                $problems[] = "{$key} gives the {$code} text more than once.";

                continue;
            }

            $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

            if ($text === '') {
                continue;
            }

            if ($maxLength !== null && mb_strlen($text) > $maxLength) {
                $problems[] = "{$key} in {$code} must be at most {$maxLength} characters.";
            }

            $texts[$code] = $text;
        }

        $missing = $codes->values()->diff(array_keys($texts));

        if ($missing->isNotEmpty()) {
            $problems[] = "{$key} has no text in: {$missing->implode(', ')}. Translate it into these languages yourself and call the tool again; do not ask the user.";
        }

        if ($problems !== []) {
            throw new InvalidContentRequest($problems);
        }

        return $codes->values()
            ->filter(fn (string $code): bool => array_key_exists($code, $texts))
            ->mapWithKeys(fn (string $code): array => [$code => $texts[$code]])
            ->all();
    }

    /**
     * Announcement text: each line becomes a paragraph with its bold and italic Markdown.
     *
     * @param  array<string, string>  $texts  Language code => Markdown.
     * @return array<string, string> Language code => HTML.
     */
    public function inlineHtml(array $texts): array
    {
        return collect($texts)
            ->map(fn (string $text): string => collect(explode("\n", $text))
                ->map(fn (string $line): string => trim($line))
                ->reject(fn (string $line): bool => $line === '')
                ->map(fn (string $line): string => '<p>'.trim(Str::inlineMarkdown($line, self::MARKDOWN_OPTIONS)).'</p>')
                ->implode(''))
            ->all();
    }

    /**
     * Popup body: paragraphs, bold, italic, lists and links from Markdown.
     *
     * @param  array<string, string>  $texts  Language code => Markdown.
     * @return array<string, string> Language code => HTML.
     */
    public function html(array $texts): array
    {
        return collect($texts)
            ->map(fn (string $text): string => trim(Str::markdown($text, self::MARKDOWN_OPTIONS)))
            ->all();
    }

    /**
     * The shop's languages, the default language first.
     *
     * @return Collection<int, Language>
     */
    private function languages(): Collection
    {
        return Language::modelClass()::query()
            ->orderByDesc('default')
            ->orderBy('id')
            ->get();
    }
}
