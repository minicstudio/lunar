<?php

namespace Lunar\Content\Support\AiAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Lunar\Admin\Support\AiAssistant\Concerns\ReadsToolArguments;
use Lunar\Admin\Support\AiAssistant\InvalidToolRequest;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;

/**
 * Validates the arguments of a content block tool and builds its draft. Every problem is
 * collected, so one refusal names all of them.
 */
abstract class ContentBlockDraftFactory
{
    use ReadsToolArguments;

    /**
     * The longest URL the admin forms accept.
     */
    public const MAX_URL_LENGTH = 2048;

    /**
     * The problems found in the request being validated.
     *
     * @var array<int, string>
     */
    protected array $problems = [];

    public function __construct(
        protected readonly TranslatedTexts $texts,
    ) {}

    /**
     * Validates the arguments and returns the content block they describe.
     *
     * @param  array<string, mixed>  $params  The arguments the assistant passed to the tool.
     *
     * @throws InvalidContentRequest Listing every problem when the arguments are missing or invalid.
     */
    abstract public function make(array $params): ContentBlockDraft;

    /**
     * The common settings every content block has: active, sort order, start and end. Null
     * means not given, so the default applies.
     *
     * @param  array<string, mixed>  $params
     * @return array{active: bool|null, sort_order: int|null, starts_at: CarbonImmutable|null, ends_at: CarbonImmutable|null}
     */
    protected function common(array $params): array
    {
        $active = $this->boolean($params, 'active');
        $sortOrder = $this->integer($params, 'sort_order');

        if ($sortOrder !== null && $sortOrder < 0) {
            $this->problems[] = 'sort_order must be a whole number of 0 or more.';
        }

        [$startsAt, $endsAt] = $this->period($params);

        return [
            'active' => $active,
            'sort_order' => $sortOrder,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ];
    }

    /**
     * Builds the draft, or refuses the request with every problem found.
     *
     * @param  string  $translationPrefix  The translation group of the type's admin form, e.g. lunarpanel.content::popup.
     * @param  array<string, mixed>  $data  The block's data column.
     * @param  array<int, SummaryLine>  $lines  The type's own summary lines; the common settings follow them.
     * @param  array{active: bool|null, sort_order: int|null, starts_at: CarbonImmutable|null, ends_at: CarbonImmutable|null}  $common
     * @param  array<int, string>  $notes
     *
     * @throws InvalidContentRequest
     */
    protected function draft(string $type, string $translationPrefix, array $data, array $lines, array $common, array $notes = []): ContentBlockDraft
    {
        if ($this->problems !== []) {
            throw new InvalidContentRequest($this->problems);
        }

        return new ContentBlockDraft(
            type: $type,
            data: $data,
            isActive: $common['active'] ?? true,
            sortOrder: $common['sort_order'] ?? 0,
            startsAt: $common['starts_at'],
            endsAt: $common['ends_at'],
            lines: [
                ...$lines,
                new SummaryLine("{$translationPrefix}.form.is_active.label", $common['active'] ?? true, isDefault: $common['active'] === null),
                new SummaryLine("{$translationPrefix}.form.sort_order.label", $common['sort_order'] ?? 0, isDefault: $common['sort_order'] === null),
                new SummaryLine("{$translationPrefix}.form.starts_at.label", $common['starts_at'], isDefault: $common['starts_at'] === null, whenEmpty: 'immediately'),
                new SummaryLine("{$translationPrefix}.form.ends_at.label", $common['ends_at'], isDefault: $common['ends_at'] === null, whenEmpty: 'no_end'),
            ],
            notes: $notes,
        );
    }

    /**
     * The start and end; null means "from when it is created" and "no end".
     *
     * @param  array<string, mixed>  $params
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    protected function period(array $params): array
    {
        $startsAt = $this->date($params, 'starts_at', endOfDay: false);
        $endsAt = $this->date($params, 'ends_at', endOfDay: true);

        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt ?? CarbonImmutable::now())) {
            $start = $startsAt?->format('Y-m-d H:i') ?? 'now, when it is created';
            $this->problems[] = "The end ({$endsAt->format('Y-m-d H:i')}) must be after the start ({$start}).";
        }

        return [$startsAt, $endsAt];
    }

    /**
     * A translated text: one text per shop language.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string> Language code => text; empty when not given or invalid.
     */
    protected function translated(array $params, string $key, bool $required, ?int $maxLength = null): array
    {
        try {
            return $this->texts->parse($key, $this->strings($params, $key), $required, $maxLength);
        } catch (InvalidToolRequest $invalid) {
            array_push($this->problems, ...$invalid->problems);

            return [];
        }
    }

    /**
     * An absolute http or https URL of at most 2048 characters.
     *
     * @param  array<string, mixed>  $params
     */
    protected function url(array $params, string $key): ?string
    {
        $url = $this->text($params, $key);

        if ($url === null) {
            return null;
        }

        $scheme = Str::lower((string) parse_url($url, PHP_URL_SCHEME));

        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! in_array($scheme, ['http', 'https'], true)) {
            $this->problems[] = "{$key} \"{$url}\" must be an absolute http or https address, such as https://example.com/sale: ask the user for the full address.";
        } elseif (mb_strlen($url) > self::MAX_URL_LENGTH) {
            $this->problems[] = "{$key} must be at most ".self::MAX_URL_LENGTH.' characters.';
        }

        return $url;
    }

    /**
     * Requires a link's or button's URL and label together, or neither.
     *
     * @param  array<string, mixed>  $params
     * @param  string  $what  What the URL and label belong to, e.g. "The link".
     */
    protected function requireUrlWithLabel(array $params, string $what, string $urlKey, string $labelKey): void
    {
        $hasUrl = $this->given($params, $urlKey);
        $hasLabel = $this->given($params, $labelKey);

        if ($hasLabel && ! $hasUrl) {
            $this->problems[] = "{$what} needs a URL ({$urlKey}) as well as its label: ask the user for the address; never make one up.";
        }

        if ($hasUrl && ! $hasLabel) {
            $this->problems[] = "{$what} needs a label ({$labelKey}) as well as its URL: word one from what the user asked for, in every shop language.";
        }
    }
}
