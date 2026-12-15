<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount;

use Lunar\Admin\Models\Staff;
use Lunar\Models\Discount;
use Minic\LaravelAiAssistant\Support\ToolContext;
use Spatie\Activitylog\ActivitylogServiceProvider;
use Spatie\Activitylog\Contracts\Activity;

final class AiDiscountAuditLogger
{
    public const LOG_NAME = 'ai-assistant';

    public const STEP_PREPARE = 'prepare';

    public const STEP_EXECUTE = 'execute';

    public const REQUESTED = 'requested';

    public const CREATED = 'created';

    public const INVALID = 'invalid';

    public const DENIED = 'denied';

    public const FAILED = 'failed';

    /**
     * Records one call of the tool.
     *
     * @param  string  $step  prepare or execute.
     * @param  string  $outcome  requested, created, invalid, denied or failed.
     * @param  array<string, mixed>  $arguments  The arguments the assistant passed.
     * @param  string  $result  The summary shown for approval, or the message returned to the assistant.
     * @param  Discount|null  $discount  The created discount, as the entry's subject.
     */
    public function record(string $step, string $outcome, ToolContext $context, array $arguments, string $result, ?Discount $discount = null): void
    {
        $logger = activity(self::LOG_NAME)
            ->event($step)
            ->withProperties([
                'tool' => CreateDiscountTool::NAME,
                'outcome' => $outcome,
                'prompt' => $context->userMessage,
                'conversation_id' => $context->conversationId,
                'tool_call_id' => $context->toolCallId,
                'arguments' => $arguments,
                'result' => $result,
            ]);

        if ($context->participant instanceof Staff) {
            $logger->causedBy($context->participant);
        } else {
            $logger->causedByAnonymous();
        }

        if ($discount !== null) {
            $logger->performedOn($discount);
        }

        $logger->log($outcome);
    }

    /**
     * The entry of the discount this tool call already created, if it created one.
     */
    public function createdEntryFor(?string $toolCallId): ?Activity
    {
        if ($toolCallId === null) {
            return null;
        }

        return ActivitylogServiceProvider::getActivityModelInstance()->newQuery()
            ->where('log_name', self::LOG_NAME)
            ->where('description', self::CREATED)
            ->where('properties->tool', CreateDiscountTool::NAME)
            ->where('properties->tool_call_id', $toolCallId)
            ->latest('id')
            ->first();
    }
}
