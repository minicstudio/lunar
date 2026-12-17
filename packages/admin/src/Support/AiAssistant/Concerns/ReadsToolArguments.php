<?php

namespace Lunar\Admin\Support\AiAssistant\Concerns;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads the arguments an AI assistant tool was called with. A value of the wrong kind is
 * reported in the using class's `$problems` list (one sentence per problem, written for
 * the assistant) and read as not given.
 *
 * The using class declares the `$problems` property (array<int, string>).
 */
trait ReadsToolArguments
{
    /**
     * Whether the argument has a value: null, empty text, an empty list and false count as not given.
     *
     * @param  array<string, mixed>  $params
     */
    protected function given(array $params, string $key): bool
    {
        return ! in_array($params[$key] ?? null, [null, '', [], false], true);
    }

    /**
     * A trimmed text argument, or null when it is not given.
     *
     * @param  array<string, mixed>  $params
     */
    protected function text(array $params, string $key): ?string
    {
        $value = $params[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_scalar($value)) {
            $this->problems[] = "{$key} must be text.";

            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * A whole-number argument, or null when it is not given or not a whole number.
     *
     * @param  array<string, mixed>  $params
     */
    protected function integer(array $params, string $key): ?int
    {
        $value = $params[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if ((is_float($value) && floor($value) === $value) || (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1)) {
            return (int) $value;
        }

        $this->problems[] = "{$key} must be a whole number.";

        return null;
    }

    /**
     * A numeric argument, or null when it is not given or not a number.
     *
     * @param  array<string, mixed>  $params
     */
    protected function number(array $params, string $key): ?float
    {
        $value = $params[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            return (float) $value;
        }

        $this->problems[] = "{$key} must be a number.";

        return null;
    }

    /**
     * A true/false argument, or null when it is not given or not a boolean.
     *
     * @param  array<string, mixed>  $params
     */
    protected function boolean(array $params, string $key): ?bool
    {
        $value = $params[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        $boolean = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($boolean === null || is_array($value)) {
            $this->problems[] = "{$key} must be true or false.";
        }

        return $boolean;
    }

    /**
     * A list-of-strings argument; a single string counts as a list of one.
     *
     * @param  array<string, mixed>  $params
     * @return array<int, string>
     */
    protected function strings(array $params, string $key): array
    {
        $value = $params[$key] ?? null;

        if ($value === null || $value === '') {
            return [];
        }

        $entries = is_array($value) ? $value : [$value];

        if (collect($entries)->contains(fn (mixed $entry): bool => ! is_scalar($entry))) {
            $this->problems[] = "{$key} must be a list of strings.";

            return [];
        }

        return collect($entries)
            ->map(fn (string|int|float|bool $entry): string => trim((string) $entry))
            ->reject(fn (string $entry): bool => $entry === '')
            ->values()
            ->all();
    }

    /**
     * A date argument in the application timezone; a date without a time starts at the
     * beginning of the day, or ends at the end of the day.
     *
     * @param  array<string, mixed>  $params
     */
    protected function date(array $params, string $key, bool $endOfDay): ?CarbonImmutable
    {
        $value = $this->text($params, $key);

        if ($value === null) {
            return null;
        }

        $timezone = config('app.timezone');

        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

                if ($date !== null && $date->format('Y-m-d') === $value) {
                    return $endOfDay ? $date->endOfDay() : $date->startOfDay();
                }
            } else {
                return CarbonImmutable::parse($value, $timezone)->setTimezone($timezone);
            }
        } catch (Throwable) {
            // Reported below, like an impossible calendar date.
        }

        $this->problems[] = "{$key} \"{$value}\" is not a date: use YYYY-MM-DD or YYYY-MM-DD HH:MM.";

        return null;
    }
}
