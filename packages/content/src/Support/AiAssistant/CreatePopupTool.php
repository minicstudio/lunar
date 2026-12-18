<?php

namespace Lunar\Content\Support\AiAssistant;

use Lunar\Admin\Support\AiAssistant\AiToolAuditLogger;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;
use Lunar\Content\Filament\Resources\PopupResource;
use Lunar\Content\Support\PopupDisplayPages;

/**
 * Creates a storefront popup.
 */
final class CreatePopupTool extends CreateContentBlockTool
{
    public const NAME = 'create_popup';

    public function __construct(
        PopupDraftFactory $drafts,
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
        return __('lunarpanel.content::popup.ai_tool.label');
    }

    /**
     * The assistant's operating manual for the tool.
     */
    public function description(): string
    {
        return implode("\n", [
            'Creates a new popup: a window shown over storefront pages a few seconds after they load. Use it when the user asks for a popup. It cannot change or delete existing popups.',
            '- The storefront shows only one popup per page: the first active one by sort order (lower first), then the older one. The summary notes every active popup that shares pages and dates with the new one and says which of the two shows there: point these notes out to the user.',
            '- A discount code is shown in the popup for visitors to copy: give it exactly as the user said. When no discount uses the code, the summary notes it: tell the user.',
            '- Write the body as Markdown: paragraphs, **bold**, *italic*, lists and links.',
            '- A button needs both button_url, which the user must give, and button_label.',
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
            'title' => $this->parameter('array', 'The popup title, one entry per shop language as code=text (the language codes are in the tool description), at most '.PopupDraftFactory::MAX_TITLE_LENGTH.' characters each.', required: true),
            'body' => $this->parameter('array', 'The popup text, one entry per shop language as code=text. Markdown: paragraphs, **bold**, *italic*, lists and links.'),
            'discount_code' => $this->parameter('string', 'A discount code shown in the popup for visitors to copy, exactly as the user gave it; never make one up. At most '.PopupDraftFactory::MAX_DISCOUNT_CODE_LENGTH.' characters.'),
            'button_label' => $this->parameter('array', 'The button text, one entry per shop language as code=text, at most '.PopupDraftFactory::MAX_LABEL_LENGTH.' characters each. Needs button_url.'),
            'button_url' => $this->parameter('string', 'The absolute http(s) address the button opens, exactly as the user gave it; never make one up. Needs button_label.'),
            'pages' => $this->parameter('array', 'The page types the popup shows on: '.implode(', ', PopupDisplayPages::defaults()).'. Default: all of them.'),
            'delay_seconds' => $this->parameter('integer', 'How many seconds after the page loads the popup shows, 0 or more. Default '.PopupDraftFactory::DEFAULT_DELAY_SECONDS.'.'),
            'width_percentage' => $this->parameter('integer', 'The popup width as a percentage of the screen, from '.PopupDraftFactory::MIN_WIDTH_PERCENTAGE.' to '.PopupDraftFactory::MAX_WIDTH_PERCENTAGE.'. Default '.PopupDraftFactory::DEFAULT_WIDTH_PERCENTAGE.'.'),
            'show_once' => $this->parameter('boolean', 'Whether the popup stays hidden for a visitor once they closed it. Default true.'),
            ...$this->commonParameters(),
        ];
    }

    /**
     * What the tool creates, in English for the assistant.
     */
    protected function noun(): string
    {
        return 'popup';
    }

    /**
     * The admin resource whose edit page the result links to.
     */
    protected function resource(): string
    {
        return PopupResource::class;
    }
}
