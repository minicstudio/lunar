<?php

namespace Lunar\Admin\Support\AiAssistant;

use RuntimeException;

/**
 * Every problem a shared AI tool helper found in the arguments, so the calling tool can report
 * them together with its own.
 */
final class InvalidToolRequest extends RuntimeException
{
    /**
     * @param  array<int, string>  $problems  One sentence per problem, written for the assistant.
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(collect($problems)->map(fn (string $problem): string => '- '.$problem)->implode("\n"));
    }

    /**
     * A request with a single problem.
     */
    public static function because(string $problem): self
    {
        return new self([$problem]);
    }
}
