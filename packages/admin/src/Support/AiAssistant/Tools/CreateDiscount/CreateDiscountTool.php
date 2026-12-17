<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Lunar\Admin\Filament\Resources\DiscountResource;
use Lunar\Admin\Models\Staff;
use Lunar\Admin\Support\AiAssistant\AiToolAuditLogger;
use Lunar\Models\Discount;
use Minic\LaravelAiAssistant\Contracts\WriteToolInterface;
use Minic\LaravelAiAssistant\Exceptions\WriteToolRefusal;
use Minic\LaravelAiAssistant\Support\ToolContext;
use Spatie\Activitylog\CauserResolver;
use Spatie\Activitylog\Contracts\Activity;
use Throwable;

class CreateDiscountTool implements WriteToolInterface
{
    public const NAME = 'create_discount';

    public const PERMISSION = 'sales:manage-discounts';

    private const DENIED_MESSAGE = 'The discount was not created: this user may not create discounts (it needs the sales:manage-discounts permission). Tell the user; do not call the tool again.';

    private const FAILED_MESSAGE = 'The discount was not created because of an unexpected error, which has been logged. Nothing was saved. Tell the user.';

    public function __construct(
        private readonly DiscountDraftFactory $drafts,
        private readonly DiscountSummary $summary,
        private readonly DiscountCreator $creator,
        private readonly AiToolAuditLogger $audit,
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
        return __('lunarpanel::discount.ai_tool.label');
    }

    /**
     * The assistant's operating manual for the tool.
     */
    public function description(): string
    {
        $now = Carbon::now(config('app.timezone'));

        return implode("\n", [
            'Creates a new discount in the shop. It cannot change or delete existing discounts.',
            '- Call it with everything the user asked for. Never invent values the user did not give: settings left out get defaults (starts when created, no end, priority 1).',
            "- Leave channels and customer_groups out unless the user names some: the tool uses the shop's only channel or customer group, and lists them when there is a choice.",
            '- Leave limitations out when the user names no products, variants, collections or brands: a discount without limitations applies to every product.',
            '- Do not look for a customer group for "logged-in" or "registered" customers: there is no such setting, and max_uses_per_user already keeps guests out, because a discount with a per-customer limit applies only to a cart with a logged-in customer.',
            '- If the result says something is missing, invalid or ambiguous, ask the user about exactly that, then call the tool again.',
            '- Do not restate the details or ask for confirmation yourself: the chat shows the user a summary of the discount with Approve and Reject buttons.',
            '- If the user rejects the summary or asks for a change, call the tool again with the corrected arguments.',
            '- Never say a discount exists until the tool result says it was created.',
            "Refer to records by name, SKU, handle, email or id:<n>. Dates are in the shop timezone ({$now->timezoneName}); today is {$now->format('Y-m-d (l)')}.",
        ]);
    }

    /**
     * The arguments: flat scalars and lists of strings, which every provider can describe.
     *
     * @return array<string, array<string, mixed>>
     */
    public function parameters(): array
    {
        $itemFormat = 'Each entry is kind:reference, e.g. "collection:Summer", "product:LOAF-42" (a SKU or name) or "brand:id:3".';

        return [
            'type' => $this->parameter('string', 'amount_off: a percentage or fixed amount off, and/or free shipping, optionally limited to or excluding products, variants, collections or brands. buy_x_get_y: buying min_qty of the condition items gives one reward item free.', required: true),
            'name' => $this->parameter('string', 'The discount name shown in the admin.', required: true),
            'handle' => $this->parameter('string', 'A unique handle. Leave out to use a slug of the name.'),
            'starts_at' => $this->parameter('string', 'When the discount starts: YYYY-MM-DD or YYYY-MM-DD HH:MM. A date alone starts at the beginning of that day. Leave out to start when it is created.'),
            'ends_at' => $this->parameter('string', 'When the discount ends: YYYY-MM-DD or YYYY-MM-DD HH:MM. A date alone ends at the end of that day. Leave out for no end.'),
            'priority' => $this->parameter('integer', 'From 1 to 100; discounts with a higher priority apply first. Default 1.'),
            'stop' => $this->parameter('boolean', 'Skip discounts with a lower priority once this one applies. Default false.'),
            'coupon' => $this->parameter('string', 'The code customers enter. Leave out for an automatic discount.'),
            'max_uses' => $this->parameter('integer', 'How many times the discount can be used in total. Leave out for unlimited.'),
            'max_uses_per_user' => $this->parameter('integer', 'How many times one customer can use it. Leave out for unlimited.'),
            'percentage' => $this->parameter('number', 'amount_off only: the percentage off, greater than 0 and at most 100. Not together with fixed_amounts.'),
            'fixed_amounts' => $this->parameter('array', 'amount_off only: the amount off per currency in major units: "10" for the default currency, "EUR=5" for another. Not together with percentage. With a coupon, every currency also needs a min_cart_amounts entry of at least the same amount.'),
            'free_shipping' => $this->parameter('boolean', 'amount_off only: shipping is free. Can be the only benefit of the discount.'),
            'min_cart_amounts' => $this->parameter('array', 'The minimum cart amount per currency, in the same format as fixed_amounts.'),
            'channels' => $this->parameter('array', "The channels (handle, name or id:<n>) the discount applies in. Leave out unless the user names some: the tool uses the shop's only channel, and lists the channels when there is a choice."),
            'customer_groups' => $this->parameter('array', "The customer groups (handle, name or id:<n>) the discount applies to. Leave out unless the user names some: the tool uses the shop's only customer group, and lists the groups when there is a choice. There is no group for logged-in customers: max_uses_per_user already keeps guests out."),
            'customers' => $this->parameter('array', 'Restricts the discount to these customers (name, company name, email or id:<n>). Leave out for every customer.'),
            'limitations' => $this->parameter('array', "amount_off only: discount only these items; kind is product, variant, collection or brand. {$itemFormat}"),
            'exclusions' => $this->parameter('array', "amount_off only: never discount these items; kind is product, variant, collection or brand. {$itemFormat}"),
            'min_qty' => $this->parameter('integer', 'buy_x_get_y only: how many condition items must be bought. Default 1.'),
            'automatically_add_rewards' => $this->parameter('boolean', 'buy_x_get_y only: add the reward item to the cart automatically. Default false.'),
            'conditions' => $this->parameter('array', "buy_x_get_y only, required: the items to buy; kind is product, variant or collection. {$itemFormat}"),
            'rewards' => $this->parameter('array', "buy_x_get_y only, required: the items given free; kind is product, variant or collection. {$itemFormat}"),
        ];
    }

    /**
     * Never called by the package for a write tool: changes run only through executeApproved().
     *
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): string
    {
        return 'The discount was not created: it is created only after the user approves the summary in the chat.';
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
     * Offers the tool only to staff who manage discounts (administrators always do).
     */
    public function availableFor(object $participant): bool
    {
        return $this->permittedStaff($participant) !== null;
    }

    /**
     * Validates the request and returns the summary the staff member approves; refuses a
     * denied, invalid or ambiguous request so the assistant asks the staff member instead.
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
        } catch (InvalidDiscountRequest $invalid) {
            $message = "The discount cannot be set up yet:\n{$invalid->getMessage()}\nAsk the user about these points, then call create_discount again.";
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
     * Creates the approved discount, once per tool call, provided it would still be exactly
     * what the approved summary showed.
     *
     * @param  array<string, mixed>  $params
     */
    public function executeApproved(array $params, ToolContext $context): string
    {
        $staff = $this->permittedStaff($context->participant);

        if ($staff === null) {
            $this->audit->record(self::NAME, AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::DENIED, $context, $params, self::DENIED_MESSAGE);

            return self::DENIED_MESSAGE;
        }

        $earlier = $this->audit->createdEntryFor(self::NAME, $context->toolCallId);

        if ($earlier !== null) {
            return $this->alreadyCreated($earlier);
        }

        try {
            return DB::transaction(fn (): string => $this->createApproved($params, $context, $staff));
        } catch (InvalidDiscountRequest $invalid) {
            $message = "The discount was not created:\n{$invalid->getMessage()}";
            $this->audit->record(self::NAME, AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::INVALID, $context, $params, $message);

            return $message;
        } catch (Throwable $exception) {
            $this->fail(AiToolAuditLogger::STEP_EXECUTE, $exception, $params, $context);

            return self::FAILED_MESSAGE;
        }
    }

    /**
     * Rebuilds the draft, checks it still renders the approved summary, creates the discount
     * and writes the `created` audit entry. Runs inside the creation transaction.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws InvalidDiscountRequest When the request is no longer valid or would create something else.
     */
    private function createApproved(array $params, ToolContext $context, Staff $staff): string
    {
        $draft = $this->drafts->make($params);
        $summary = $this->summary->render($draft);

        if ($summary !== $context->approvedSummary) {
            throw InvalidDiscountRequest::because(
                "It would no longer create what the user approved. Call create_discount again with the same arguments so the user can approve the new summary:\n{$summary}"
            );
        }

        $discount = $this->createAs($staff, $draft);
        $result = "Created the discount \"{$discount->name}\" (id:{$discount->getKey()}). Admin link: "
            .DiscountResource::getUrl('edit', ['record' => $discount], panel: 'lunar');

        $this->audit->record(self::NAME, AiToolAuditLogger::STEP_EXECUTE, AiToolAuditLogger::CREATED, $context, $params, $result, $discount);

        return $result;
    }

    /**
     * Creates the discount with the staff member as the causer of its own activity entries.
     */
    private function createAs(Staff $staff, DiscountDraft $draft): Discount
    {
        $causer = app(CauserResolver::class);
        $causer->setCauser($staff);

        try {
            return $this->creator->create($draft);
        } finally {
            $causer->setCauser(null);
        }
    }

    /**
     * The result of an earlier execution of the same tool call, which already created the discount.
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
        Log::error('The AI assistant could not create a discount: '.$exception->getMessage(), [
            'exception' => $exception,
            'arguments' => $params,
            'tool_call_id' => $context->toolCallId,
        ]);

        $this->audit->record(self::NAME, $step, AiToolAuditLogger::FAILED, $context, $params, self::FAILED_MESSAGE);
    }

    /**
     * The participant when it is a staff member who may manage discounts, otherwise null.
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
