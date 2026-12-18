<?php

namespace Lunar\Content\Support\AiAssistant;

use Filament\Resources\Resource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\AiAssistant\AiToolAuditLogger;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;
use Lunar\Content\Database\State\EnsureContentPermissions;
use Minic\LaravelAiAssistant\Contracts\WriteToolInterface;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;
use Minic\LaravelAiAssistant\Support\ToolContext;
use Spatie\Activitylog\Contracts\Activity;
use Throwable;

/**
 * An AI assistant write tool that creates one content block after the staff member approved
 * its summary in the chat. Subclasses give the type's name, manual, parameters, draft factory
 * and admin resource.
 */
abstract class CreateContentBlockTool implements WriteToolInterface
{
    public const PERMISSION = EnsureContentPermissions::MANAGE;

    public function __construct(
        protected readonly ContentBlockDraftFactory $drafts,
        protected readonly ContentBlockSummary $summary,
        protected readonly ContentBlockCreator $creator,
        protected readonly AiToolAuditLogger $audit,
        protected readonly TranslatedTexts $texts,
    ) {}

    /**
     * What the tool creates, in English for the assistant, e.g. "announcement".
     */
    abstract protected function noun(): string;

    /**
     * The admin resource whose edit page the result links to.
     *
     * @return class-string<resource>
     */
    abstract protected function resource(): string;

    /**
     * Never called by the package for a write tool: changes run only through executeApproved().
     *
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): string
    {
        return "The {$this->noun()} was not created: it is created only after the user approves the summary in the chat.";
    }

    /**
     * The tool has no settings of its own; the settings page's switch for changes covers it.
     *
     * @return array<string, array<string, mixed>>
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * False: the package skips tools that require `Lunar\Lunar`, which this fork does not have.
     */
    public function requiresLunar(): bool
    {
        return false;
    }

    /**
     * Offers the tool only to staff who manage content (administrators always do).
     */
    public function availableFor(object $participant): bool
    {
        return $this->permittedStaff($participant) !== null;
    }

    /**
     * Validates the request and returns the summary the staff member approves; refuses a
     * denied or invalid request so the assistant fixes it or asks the staff member instead.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws WriteToolRefusal
     */
    public function prepare(array $params, ToolContext $context): string
    {
        if ($this->permittedStaff($context->participant) === null) {
            $this->audit->record($this->name(), AiToolAuditLogger::STEP_PREPARE, AiToolAuditLogger::DENIED, $context, $params, $this->deniedMessage());

            throw new WriteToolRefusal($this->deniedMessage());
        }

        try {
            $summary = $this->summary->render($this->drafts->make($params));
        } catch (InvalidContentRequest $invalid) {
            $message = "The {$this->noun()} cannot be set up yet:\n{$invalid->getMessage()}\nFix these points as each one says, asking the user when you need information from them, then call {$this->name()} again.";
            $this->audit->record($this->name(), AiToolAuditLogger::STEP_PREPARE, AiToolAuditLogger::INVALID, $context, $params, $message);

            throw new WriteToolRefusal($message);
        } catch (Throwable $exception) {
            $this->fail(AiToolAuditLogger::STEP_PREPARE, $exception, $params, $context);

            throw new WriteToolRefusal($this->failedMessage());
        }

        $this->audit->record($this->name(), AiToolAuditLogger::STEP_PREPARE, AiToolAuditLogger::REQUESTED, $context, $params, $summary);

        return $summary;
    }

    /**
     * Creates the approved content block, once per tool call, provided it would still be
     * exactly what the approved summary showed.
     *
     * @param  array<string, mixed>  $params
     */
    public function executeApproved(array $params, ToolContext $context): string
    {
        if ($this->permittedStaff($context->participant) === null) {
            $this->audit->record($this->name(), AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::DENIED, $context, $params, $this->deniedMessage());

            return $this->deniedMessage();
        }

        $earlier = $this->audit->createdEntryFor($this->name(), $context->toolCallId);

        if ($earlier !== null) {
            return $this->alreadyCreated($earlier);
        }

        try {
            return DB::transaction(fn (): string => $this->createApproved($params, $context));
        } catch (InvalidContentRequest $invalid) {
            $message = "The {$this->noun()} was not created:\n{$invalid->getMessage()}";
            $this->audit->record($this->name(), AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::INVALID, $context, $params, $message);

            return $message;
        } catch (Throwable $exception) {
            $this->fail(AiToolAuditLogger::STEP_EXECUTE, $exception, $params, $context);

            return $this->failedMessage();
        }
    }

    /**
     * The instructions every content tool gives the assistant, after the type's own.
     *
     * @return array<int, string>
     */
    protected function commonInstructions(): array
    {
        $now = Carbon::now(config('app.timezone'));

        return [
            '- Call it with everything the user asked for. Word titles, texts and labels yourself from what the user described, but never invent URLs, discount codes, dates or amounts: when one is needed and the user did not give it, ask for it.',
            "- Give every text in every shop language: {$this->texts->describe()}. Each text must be in the language of its code, whatever language the user wrote in: put the user's wording only under the code of the language it is written in, and translate it into every other shop language yourself, the default one included, without asking the user.",
            '- Leave out the settings the user did not mention: the defaults apply, and the summary shows them.',
            '- If the result says something is missing or invalid, fix exactly that (ask the user when you need information from them), then call the tool again.',
            '- Do not restate the details or ask for confirmation yourself: the chat shows the user a summary with Approve and Reject buttons. If the user rejects it or asks for a change, call the tool again with the corrected arguments.',
            "- Never say the {$this->noun()} exists until the tool result says it was created.",
            "Dates are in the shop timezone ({$now->timezoneName}); today is {$now->format('Y-m-d (l)')}.",
        ];
    }

    /**
     * The parameters every content block has: active, sort order, start and end.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function commonParameters(): array
    {
        $noun = $this->noun();

        return [
            'active' => $this->parameter('boolean', "Whether the {$noun} is shown on the storefront. Default true."),
            'sort_order' => $this->parameter('integer', 'A whole number of 0 or more; lower numbers come first. Default 0.'),
            'starts_at' => $this->parameter('string', "When the {$noun} starts: YYYY-MM-DD or YYYY-MM-DD HH:MM. A date alone starts at the beginning of that day. Leave out to show it as soon as it is created."),
            'ends_at' => $this->parameter('string', "When the {$noun} ends: YYYY-MM-DD or YYYY-MM-DD HH:MM. A date alone ends at the end of that day. Leave out for no end."),
        ];
    }

    /**
     * One parameter definition in the package's format.
     *
     * @return array<string, mixed>
     */
    protected function parameter(string $type, string $description, bool $required = false): array
    {
        return array_filter([
            'type' => $type,
            'items' => $type === 'array' ? 'string' : null,
            'description' => $description,
            'required' => $required,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Rebuilds the draft, checks it still renders the approved summary, creates the block and
     * writes the `created` audit entry. Runs inside the creation transaction.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws InvalidContentRequest When the request is no longer valid or would create something else.
     */
    private function createApproved(array $params, ToolContext $context): string
    {
        $draft = $this->drafts->make($params);
        $summary = $this->summary->render($draft);

        if ($summary !== $context->approvedSummary) {
            throw InvalidContentRequest::because(
                "It would no longer create what the user approved. Call {$this->name()} again with the same arguments so the user can approve the new summary:\n{$summary}"
            );
        }

        $block = $this->creator->create($draft);
        $result = "Created the {$this->noun()} (id:{$block->getKey()}). Admin link: "
            .$this->resource()::getUrl('edit', ['record' => $block], panel: 'lunar');

        $this->audit->record($this->name(), AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::CREATED, $context, $params, $result, $block);

        return $result;
    }

    /**
     * The result of an earlier execution of the same tool call, which already created the block.
     */
    private function alreadyCreated(Activity $entry): string
    {
        return "This approved request was already carried out, so nothing new was created.\n"
            .$entry->getExtraProperty('result', '');
    }

    /**
     * Logs an unexpected failure and audits it as failed.
     *
     * @param  array<string, mixed>  $params
     */
    private function fail(string $step, Throwable $exception, array $params, ToolContext $context): void
    {
        Log::error("The AI assistant's {$this->name()} tool failed: ".$exception->getMessage(), [
            'exception' => $exception,
            'arguments' => $params,
            'tool_call_id' => $context->toolCallId,
        ]);

        $this->audit->record($this->name(), $step, AiToolAuditLogger::FAILED, $context, $params, $this->failedMessage());
    }

    /**
     * The participant when it is a staff member who may manage content, otherwise null.
     */
    private function permittedStaff(object $participant): ?Staff
    {
        if (! $participant instanceof Staff) {
            return null;
        }

        return Gate::forUser($participant)->allows(self::PERMISSION) ? $participant : null;
    }

    /**
     * The message for a staff member who may not manage content.
     */
    private function deniedMessage(): string
    {
        return "The {$this->noun()} was not created: this user may not manage content (it needs the ".self::PERMISSION.' permission). Tell the user; do not call the tool again.';
    }

    /**
     * The message for an unexpected failure.
     */
    private function failedMessage(): string
    {
        return "The {$this->noun()} was not created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.";
    }
}
