<?php

namespace Lunar\Content\Support\AiAssistant;

use Lunar\Admin\Support\AiAssistant\AiToolAuditLogger;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;
use Lunar\Content\Filament\Resources\AnnouncementResource;
use Lunar\Content\Support\StorefrontColors;

/**
 * Creates a storefront announcement: the banner bar above the header.
 */
final class CreateAnnouncementTool extends CreateContentBlockTool
{
    public const NAME = 'create_announcement';

    public function __construct(
        AnnouncementDraftFactory $drafts,
        ContentBlockSummary $summary,
        ContentBlockCreator $creator,
        AiToolAuditLogger $audit,
        TranslatedTexts $texts,
    ) {
        parent::__construct($drafts, $summary, $creator, $audit, $texts);
    }

    /**
     * The tool name the assistant calls.
     */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * The title of the approval card in the chat.
     */
    public function label(): string
    {
        return __('lunarpanel.content::announcement.ai_tool.label');
    }

    /**
     * The assistant's operating manual for the tool.
     */
    public function description(): string
    {
        return implode("\n", [
            'Creates a new announcement: the banner bar shown above the storefront header, on every page, to every visitor, as soon as it is active. Use it when the user asks for a banner or an announcement. It cannot change or delete existing announcements.',
            '- Write text as Markdown with **bold** and *italic* only; each line of text becomes a line of the banner.',
            '- Give colours as hex codes such as #dc2626, converting colour names yourself.',
            '- A link needs both link_url, which the user must give, and link_label.',
            ...$this->commonInstructions(),
        ]);
    }

    /**
     * The arguments: flat scalars and lists of strings, which every provider can describe.
     *
     * @return array<string, array<string, mixed>>
     */
    public function parameters(): array
    {
        return [
            'text' => $this->parameter('array', 'The banner text, one entry per shop language as code=text (the language codes are in the tool description). Markdown with **bold** and *italic* only.', required: true),
            'link_url' => $this->parameter('string', 'The absolute http(s) address the banner links to, exactly as the user gave it; never make one up. Needs link_label.'),
            'link_label' => $this->parameter('array', 'The text of the link, one entry per shop language as code=text, at most '.AnnouncementDraftFactory::MAX_LABEL_LENGTH.' characters each. Needs link_url.'),
            'background_color' => $this->parameter('string', "The background colour as a hex code, e.g. #dc2626. Default: the storefront's primary colour (".StorefrontColors::primary().').'),
            'text_color' => $this->parameter('string', 'The text colour as a hex code, e.g. #ffffff. Default: '.StorefrontColors::text().'.'),
            'closable' => $this->parameter('boolean', 'Whether visitors can close the banner. Default false.'),
            ...$this->commonParameters(),
        ];
    }

    /**
     * What the tool creates, in English for the assistant.
     */
    protected function noun(): string
    {
        return 'announcement';
    }

    /**
     * The admin resource whose edit page the result links to.
     */
    protected function resource(): string
    {
        return AnnouncementResource::class;
    }
}
