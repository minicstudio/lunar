<?php

namespace Lunar\Admin\Support\AiAssistant;

use Illuminate\Database\Eloquent\Model;
use Lunar\Admin\Models\Staff;
use Minic\LaravelAiAssistant\Support\ToolContext;
use Spatie\Activitylog\ActivitylogServiceProvider;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Writes one `ai-assistant` activity log entry per call of an AI assistant write tool.
 */
final class AiToolAuditLogger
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
     * Records one call of a tool.
     *
     * @param  string  $tool  The tool name, e.g. create_discount.
     * @param  string  $step  prepare or execute.
     * @param  string  $outcome  requested, created, invalid, denied or failed.
     * @param  array<string, mixed>  $arguments  The arguments the assistant passed.
     * @param  string  $result  The summary shown for approval, or the message returned to the assistant.
     * @param  Model|null  $subject  The created record, as the entry's subject.
     */
    public function record(string $tool, string $step, string $outcome, ToolContext $context, array $arguments, string $result, ?Model $subject = null): void
    {
        $logger = activity(self::LOG_NAME)
            ->event($step)
            ->withProperties([
                'tool' => $tool,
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

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        $logger->log($outcome);
    }

    /**
     * The entry of the record this tool call already created, if it created one.
     *
     * @param  string  $tool  The tool name, e.g. create_discount.
     */
    public function createdEntryFor(string $tool, ?string $toolCallId): ?Activity
    {
        if ($toolCallId === null) {
            return null;
        }

        return ActivitylogServiceProvider::getActivityModelInstance()->newQuery()
            ->where('log_name', self::LOG_NAME)
            ->where('description', self::CREATED)
            ->where('properties->tool', $tool)
            ->where('properties->tool_call_id', $toolCallId)
            ->latest('id')
            ->first();
    }
}
