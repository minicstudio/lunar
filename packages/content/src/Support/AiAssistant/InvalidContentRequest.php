<?php

namespace Lunar\Content\Support\AiAssistant;

use RuntimeException;

final class InvalidContentRequest extends RuntimeException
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
