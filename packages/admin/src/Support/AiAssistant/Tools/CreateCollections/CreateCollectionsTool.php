<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateCollections;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Lunar\Admin\Filament\Resources\CollectionResource;
use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\AiAssistant\AiToolAuditLogger;
use Lunar\Admin\Support\AiAssistant\ReferenceResolver;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;
use Lunar\Models\Attribute;
use Lunar\Models\Collection;
use Minic\LaravelAiAssistant\Contracts\WriteToolInterface;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;
use Minic\LaravelAiAssistant\Support\ToolContext;
use Spatie\Activitylog\Contracts\Activity;
use Throwable;

/**
 * Creates new collections, with their subcollections, after the staff member approved their
 * summary in the chat.
 */
class CreateCollectionsTool implements WriteToolInterface
{
    public const NAME = 'create_collections';

    public const PERMISSION = 'catalog:manage-collections';

    private const DENIED_MESSAGE = 'No collection was created: this user may not manage collections (it needs the catalog:manage-collections permission). Tell the user; do not call the tool again.';

    private const FAILED_MESSAGE = 'No collection was created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.';

    public function __construct(
        private readonly CollectionDraftFactory $drafts,
        private readonly CollectionSummary $summary,
        private readonly CollectionCreator $creator,
        private readonly AiToolAuditLogger $audit,
        private readonly ReferenceResolver $references,
        private readonly TranslatedTexts $texts,
    ) {}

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
        return __('lunarpanel::collection.ai_tool.label');
    }

    /**
     * The assistant's operating manual for the tool.
     */
    public function description(): string
    {
        $codes = $this->texts->codes();
        $example = fn (string $key, string $text): string => collect(['1', '1.1'])
            ->flatMap(fn (string $number): array => array_map(fn (string $code): string => "\"{$number}:{$key}{$code}=<{$text} in {$code}>\"", $codes))
            ->implode(', ');
        $now = Carbon::now(config('app.timezone'));

        return implode("\n", [
            'Creates new collections (categories) in the shop, with subcollections at any depth, under an existing collection or at the root of a collection group. Use it when the user asks for new collections, categories or subcollections. It cannot change, move or delete existing collections (their texts included): tell the user this is done in the admin.',
            "- Number the new collections as an outline: 1 and 2 are top-level, 1.1 and 1.2 are subcollections of 1, and 1.1.1 is a subcollection of 1.1. Give one names entry per collection and language; a collection with one subcollection is: {$example('', 'name')}.",
            "- Give every name in every shop language: {$this->texts->describe()}. Each text, names and attributes alike, must be in the language of its code, whatever language the user wrote in: put the user's wording only under the code of the language it is written in, and translate it into every other shop language yourself, the default one included, without asking the user.",
            ...$this->attributeLines($example),
            '- You may word the names, headings, SEO texts and descriptions freely from the names and what the user said, but never invent facts such as prices, discounts, codes or dates: ask the user for them.',
            '- To add collections under an existing collection, name it in parent by its name or id:<n>. If the result lists several matching collections, ask the user which one they mean.',
            "- Leave collection_group out unless the user names one: the tool uses the shop's only group, and lists the groups when there is a choice.",
            '- Leave visible and display_in_header out unless the user says otherwise (for example "hidden", "not visible yet" or "not in the menu"): like collections created in the admin, new collections are visible on the storefront and shown in its header menu.',
            "- Leave starts_at and ends_at out unless the user says when the collections become available or stop being available (for example \"from tomorrow\", \"for one week\" or \"until the end of January\"): left out, they are available from when they are created, with no end. Turn such relative dates into exact ones yourself; these are the user's dates, not invented ones. Dates are in the shop timezone ({$now->timezoneName}); today is {$now->format('Y-m-d (l)')}.",
            '- If the result says something is missing, invalid or ambiguous, fix exactly that (ask the user when you need information from them), then call the tool again. When it gives a text\'s length and limit, rewrite that text within the limit.',
            '- Do not restate the details or ask for confirmation yourself: the chat shows the user a summary of the new collections with Approve and Reject buttons. If the user rejects it or asks for a change, call the tool again with the corrected arguments.',
            '- When the summary notes an existing collection with the same name, point it out to the user.',
            '- Never say a collection exists until the tool result says it was created.',
        ]);
    }

    /**
     * The lines of the description about the shop's text attributes, read when the tool is described.
     *
     * @param  Closure(string, string): string  $example  The numbered entries of a collection with one subcollection, for a key prefix and a placeholder.
     * @return array<int, string>
     */
    private function attributeLines(Closure $example): array
    {
        $attributes = $this->drafts->textAttributes()->except('name');

        if ($attributes->isEmpty()) {
            return ["- The shop's collections have no text attribute besides the name: give names only, and leave attributes out."];
        }

        $handle = ($attributes->first(fn (Attribute $attribute): bool => (bool) $attribute->required) ?? $attributes->first())->handle;

        return [
            "- Besides the name, the shop's collections have these text attributes. Give them in attributes, one entry per collection, attribute and shop language, as number:handle:code=text; for example {$example("{$handle}:", $handle)}.",
            ...$attributes->map(fn (Attribute $attribute): string => '  - '.$this->describeAttribute($attribute))->values()->all(),
            "- Give every required attribute for every new collection, in every shop language and within its limits, worded from the collection's name and what the user said, without asking the user. Give an optional attribute, such as the description, only when the user asks for it, worded from what the user said.",
            "- Write each attribute for its own purpose, as its help text describes, and do not repeat the collection's name in it: a heading, for example, is a short marketing line of its own, not the name again.",
        ];
    }

    /**
     * One text attribute for the assistant: its handle, admin name and group, whether it is
     * required, Markdown or plain text, its limits and its help text.
     */
    private function describeAttribute(Attribute $attribute): string
    {
        $group = $attribute->attributeGroup?->translate('name', 'en');
        $facts = [
            $attribute->required ? 'required' : 'optional',
            $this->drafts->isRichText($attribute) ? 'Markdown: paragraphs, **bold**, *italic*, lists and links' : 'plain text',
            ...$this->limits((string) $attribute->validation_rules),
        ];
        $helpText = $this->helpText($attribute);

        return $attribute->handle.' ('.$attribute->translate('name', 'en').($group ? ", in {$group}" : '').'): '
            .implode(', ', $facts).'.'
            .($helpText !== null ? ' Help text: '.$helpText : '');
    }

    /**
     * Validation rules in words: size rules as characters ("30–60 characters"), other rules as written.
     *
     * @return array<int, string>
     */
    private function limits(string $rules): array
    {
        $sizes = [];
        $others = [];

        foreach (array_filter(array_map(trim(...), explode('|', $rules))) as $rule) {
            [$name, $parameters] = array_pad(explode(':', $rule, 2), 2, '');
            $name = Str::lower(trim($name));
            $values = explode(',', $parameters);

            if (in_array($name, ['min', 'max', 'size'], true)) {
                $sizes[$name] = $values[0];
            } elseif ($name === 'between') {
                [$sizes['min'], $sizes['max']] = array_pad($values, 2, '');
            } else {
                $others[] = "rule {$rule}";
            }
        }

        $size = match (true) {
            isset($sizes['size']) => "exactly {$sizes['size']} characters",
            isset($sizes['min'], $sizes['max']) => "{$sizes['min']}–{$sizes['max']} characters",
            isset($sizes['max']) => "at most {$sizes['max']} characters",
            isset($sizes['min']) => "at least {$sizes['min']} characters",
            default => null,
        };

        return array_values(array_filter([$size, ...$others]));
    }

    /**
     * The attribute's help text in English, else in the shop's default language.
     */
    private function helpText(Attribute $attribute): ?string
    {
        $texts = collect($attribute->description ?? [])->filter(fn (mixed $text): bool => is_string($text) && trim($text) !== '');

        return $texts->get('en') ?? $texts->get($this->texts->codes()[0] ?? '');
    }

    /**
     * The arguments: flat scalars and lists of strings, which every provider can describe.
     *
     * @return array<string, array<string, mixed>>
     */
    public function parameters(): array
    {
        return [
            'names' => $this->parameter('array', 'One entry per new collection and shop language, as number:code=name (the language codes are in the tool description), at most '.CollectionDraftFactory::MAX_NAME_LENGTH.' characters each. The number is the collection\'s place in the new tree: 1 and 2 are top-level, 1.1 is a subcollection of 1, 1.1.1 of 1.1. At most '.CollectionDraftFactory::MAX_COLLECTIONS.' collections, or '.CollectionDraftFactory::MAX_COLLECTIONS_WITH_ATTRIBUTES.' when attributes are given.', required: true),
            'attributes' => $this->parameter('array', 'The other texts of the new collections: one entry per collection, text attribute and shop language, as number:handle:code=text, with the collection\'s number from names. The tool description lists the handles, which ones are required, their limits and which ones take Markdown. Give every required attribute for every new collection, and an optional one only when the user asks for it. At most '.CollectionDraftFactory::MAX_COLLECTIONS_WITH_ATTRIBUTES.' collections when attributes are given.'),
            'parent' => $this->parameter('string', 'The existing collection the top-level new collections go under, as the last of its subcollections: its name or id:<n>. Leave out for root collections.'),
            'collection_group' => $this->parameter('string', "The collection group of new root collections: its name, handle or id:<n>. Leave out unless the user names one: the tool uses the shop's only group, and lists the groups when there is a choice. With parent, the collections go into the parent's group."),
            'visible' => $this->parameter('boolean', 'Whether the new collections are visible on the storefront, enabled in the default channel for the default customer group as when created in the admin. false creates them disabled in every channel, for the user to enable later in the admin. Default true.'),
            'display_in_header' => $this->parameter('boolean', 'Whether the new collections are shown in the storefront header menu. Default true.'),
            'starts_at' => $this->parameter('string', 'When the new collections become available on the storefront, in the shop timezone: YYYY-MM-DD or YYYY-MM-DD HH:MM. A date alone starts at the beginning of that day. Leave out unless the user says when: they are available from when they are created. Not with visible false.'),
            'ends_at' => $this->parameter('string', 'When the new collections stop being available on the storefront, in the shop timezone: YYYY-MM-DD or YYYY-MM-DD HH:MM. A date alone ends at the end of that day. Leave out unless the user says when: they have no end. Not with visible false.'),
        ];
    }

    /**
     * Never called by the package for a write tool: changes run only through executeApproved().
     *
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): string
    {
        return 'No collection was created: collections are created only after the user approves the summary in the chat.';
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
     * Offers the tool only to staff who manage collections (administrators always do).
     */
    public function availableFor(object $participant): bool
    {
        return $this->permittedStaff($participant) !== null;
    }

    /**
     * Validates the request and returns the summary the staff member approves; refuses a
     * denied, invalid or ambiguous request so the assistant fixes it or asks the staff member.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws WriteToolRefusal
     */
    public function prepare(array $params, ToolContext $context): string
    {
        if ($this->permittedStaff($context->participant) === null) {
            $this->audit->record(self::NAME, AiToolAuditLogger::STEP_PREPARE, AiToolAuditLogger::DENIED, $context, $params, self::DENIED_MESSAGE);

            throw new WriteToolRefusal(self::DENIED_MESSAGE);
        }

        try {
            $summary = $this->summary->render($this->drafts->make($params));
        } catch (InvalidCollectionRequest $invalid) {
            $message = "The collections cannot be set up yet:\n{$invalid->getMessage()}\nFix these points as each one says, asking the user when you need information from them, then call create_collections again.";
            $this->audit->record(self::NAME, AiToolAuditLogger::STEP_PREPARE, AiToolAuditLogger::INVALID, $context, $params, $message);

            throw new WriteToolRefusal($message);
        } catch (Throwable $exception) {
            $this->fail(AiToolAuditLogger::STEP_PREPARE, $exception, $params, $context);

            throw new WriteToolRefusal(self::FAILED_MESSAGE);
        }

        $this->audit->record(self::NAME, AiToolAuditLogger::STEP_PREPARE, AiToolAuditLogger::REQUESTED, $context, $params, $summary);

        return $summary;
    }

    /**
     * Creates the approved collections, once per tool call, provided they would still be
     * exactly what the approved summary showed.
     *
     * @param  array<string, mixed>  $params
     */
    public function executeApproved(array $params, ToolContext $context): string
    {
        if ($this->permittedStaff($context->participant) === null) {
            $this->audit->record(self::NAME, AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::DENIED, $context, $params, self::DENIED_MESSAGE);

            return self::DENIED_MESSAGE;
        }

        $earlier = $this->audit->createdEntryFor(self::NAME, $context->toolCallId);

        if ($earlier !== null) {
            return $this->alreadyCreated($earlier);
        }

        try {
            return DB::transaction(fn (): string => $this->createApproved($params, $context));
        } catch (InvalidCollectionRequest $invalid) {
            $message = "No collection was created:\n{$invalid->getMessage()}";
            $this->audit->record(self::NAME, AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::INVALID, $context, $params, $message);

            return $message;
        } catch (Throwable $exception) {
            $this->fail(AiToolAuditLogger::STEP_EXECUTE, $exception, $params, $context);

            return self::FAILED_MESSAGE;
        }
    }

    /**
     * Rebuilds the draft, checks it still renders the approved summary, creates the collections
     * and writes the `created` audit entry. Runs inside the creation transaction.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws InvalidCollectionRequest When the request is no longer valid or would create something else.
     */
    private function createApproved(array $params, ToolContext $context): string
    {
        $draft = $this->drafts->make($params);
        $summary = $this->summary->render($draft);

        if ($summary !== $context->approvedSummary) {
            throw InvalidCollectionRequest::because(
                "It would no longer create what the user approved. Call create_collections again with the same arguments so the user can approve the new summary:\n{$summary}"
            );
        }

        $created = array_map(fn (Collection $collection): Collection => $collection->refresh()->load(['group', 'ancestors']), $this->creator->create($draft));

        $result = 'Created '.count($created).' '.(count($created) === 1 ? 'collection' : 'collections').":\n"
            .collect($created)->map(fn (Collection $collection): string => '- '.$this->references->label($collection).': '
                .CollectionResource::getUrl('edit', ['record' => $collection], panel: 'lunar'))->implode("\n");

        $this->audit->record(self::NAME, AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::CREATED, $context, $params, $result, $created[0]);

        return $result;
    }

    /**
     * The result of an earlier execution of the same tool call, which already created the collections.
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
        Log::error('The AI assistant could not create collections: '.$exception->getMessage(), [
            'exception' => $exception,
            'arguments' => $params,
            'tool_call_id' => $context->toolCallId,
        ]);

        $this->audit->record(self::NAME, $step, AiToolAuditLogger::FAILED, $context, $params, self::FAILED_MESSAGE);
    }

    /**
     * The participant when it is a staff member who may manage collections, otherwise null.
     */
    private function permittedStaff(object $participant): ?Staff
    {
        if (! $participant instanceof Staff) {
            return null;
        }

        return Gate::forUser($participant)->allows(self::PERMISSION) ? $participant : null;
    }

    /**
     * One parameter definition in the package's format.
     *
     * @return array<string, mixed>
     */
    private function parameter(string $type, string $description, bool $required = false): array
    {
        return array_filter([
            'type' => $type,
            'items' => $type === 'array' ? 'string' : null,
            'description' => $description,
            'required' => $required,
        ], fn (mixed $value): bool => $value !== null);
    }
}
