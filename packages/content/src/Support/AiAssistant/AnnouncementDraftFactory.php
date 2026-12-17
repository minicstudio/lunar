<?php

namespace Lunar\Content\Support\AiAssistant;

use Illuminate\Support\Str;
use Lunar\Content\Support\StorefrontColors;

/**
 * Validates the arguments of create_announcement and builds the announcement as the admin
 * Create announcement page stores it.
 */
final class AnnouncementDraftFactory extends ContentBlockDraftFactory
{
    public const TYPE = 'announcement';

    /**
     * The longest link label the admin form accepts.
     */
    public const MAX_LABEL_LENGTH = 100;

    private const TRANSLATIONS = 'lunarpanel.content::announcement';

    /**
     * Validates the arguments and returns the announcement they describe.
     *
     * @param  array<string, mixed>  $params  The arguments the assistant passed to create_announcement.
     *
     * @throws InvalidContentRequest Listing every problem when the arguments are missing or invalid.
     */
    public function make(array $params): ContentBlockDraft
    {
        $this->problems = [];

        $text = $this->translated($params, 'text', required: true);
        $linkUrl = $this->url($params, 'link_url');
        $linkLabel = $this->translated($params, 'link_label', required: false, maxLength: self::MAX_LABEL_LENGTH);
        $this->requireUrlWithLabel($params, 'The link', 'link_url', 'link_label');
        $backgroundColor = $this->color($params, 'background_color');
        $textColor = $this->color($params, 'text_color');
        $closable = $this->boolean($params, 'closable');
        $common = $this->common($params);

        $data = [
            'text' => $this->texts->inlineHtml($text),
            'link_url' => $linkUrl,
            'link_label' => $linkLabel === [] ? null : $linkLabel,
            'bg_color' => $backgroundColor ?? StorefrontColors::primary(),
            'text_color' => $textColor ?? StorefrontColors::text(),
            'is_closable' => $closable ?? false,
        ];

        $lines = [new SummaryLine(self::TRANSLATIONS.'.form.text.label', $text)];

        if ($linkUrl !== null) {
            $lines[] = new SummaryLine(self::TRANSLATIONS.'.form.link_url.label', $linkUrl);
            $lines[] = new SummaryLine(self::TRANSLATIONS.'.form.link_label.label', $linkLabel);
        }

        array_push(
            $lines,
            new SummaryLine(self::TRANSLATIONS.'.form.bg_color.label', $data['bg_color'], isDefault: $backgroundColor === null),
            new SummaryLine(self::TRANSLATIONS.'.form.text_color.label', $data['text_color'], isDefault: $textColor === null),
            new SummaryLine(self::TRANSLATIONS.'.form.is_closable.label', $data['is_closable'], isDefault: $closable === null),
        );

        return $this->draft(self::TYPE, self::TRANSLATIONS, $data, $lines, $common);
    }

    /**
     * A hex colour (#rgb or #rrggbb) in lower case.
     *
     * @param  array<string, mixed>  $params
     */
    private function color(array $params, string $key): ?string
    {
        $color = $this->text($params, $key);

        if ($color === null) {
            return null;
        }

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color) !== 1) {
            $this->problems[] = "{$key} \"{$color}\" must be a hex colour code such as #dc2626: convert colour names to hex codes yourself.";

            return null;
        }

        return Str::lower($color);
    }
}
