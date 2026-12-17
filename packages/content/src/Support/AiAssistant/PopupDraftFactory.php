<?php

namespace Lunar\Content\Support\AiAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Lunar\Content\Models\ContentBlock;
use Lunar\Content\Support\PopupDisplayPages;
use Lunar\Models\Discount;

/**
 * Validates the arguments of create_popup and builds the popup as the admin Create popup page
 * stores it, with notes about the popups it competes with and its discount code.
 */
final class PopupDraftFactory extends ContentBlockDraftFactory
{
    public const TYPE = 'popup';

    public const MAX_TITLE_LENGTH = 255;

    public const MAX_LABEL_LENGTH = 100;

    public const MAX_DISCOUNT_CODE_LENGTH = 100;

    public const DEFAULT_DELAY_SECONDS = 5;

    public const DEFAULT_WIDTH_PERCENTAGE = 60;

    public const MIN_WIDTH_PERCENTAGE = 30;

    public const MAX_WIDTH_PERCENTAGE = 100;

    private const TRANSLATIONS = 'lunarpanel.content::popup';

    /**
     * Validates the arguments and returns the popup they describe.
     *
     * @param  array<string, mixed>  $params  The arguments the assistant passed to create_popup.
     *
     * @throws InvalidContentRequest Listing every problem when the arguments are missing or invalid.
     */
    public function make(array $params): ContentBlockDraft
    {
        $this->problems = [];

        $title = $this->translated($params, 'title', required: true, maxLength: self::MAX_TITLE_LENGTH);
        $body = $this->translated($params, 'body', required: false);
        $discountCode = $this->discountCode($params);
        $buttonLabel = $this->translated($params, 'button_label', required: false, maxLength: self::MAX_LABEL_LENGTH);
        $buttonUrl = $this->url($params, 'button_url');
        $this->requireUrlWithLabel($params, 'The button', 'button_url', 'button_label');
        $pages = $this->pages($params);
        $delay = $this->delay($params);
        $width = $this->width($params);
        $showOnce = $this->boolean($params, 'show_once');
        $common = $this->common($params);

        $data = [
            'title' => $title,
            'body' => $body === [] ? null : $this->texts->html($body),
            'discount_code' => $discountCode,
            'cta_label' => $buttonLabel === [] ? null : $buttonLabel,
            'cta_url' => $buttonUrl,
            'display_on' => $pages ?? PopupDisplayPages::defaults(),
            'delay_seconds' => $delay ?? self::DEFAULT_DELAY_SECONDS,
            'width_percentage' => $width ?? self::DEFAULT_WIDTH_PERCENTAGE,
            'show_once' => $showOnce ?? true,
        ];

        $codeNotes = [];
        $lines = [new SummaryLine(self::TRANSLATIONS.'.form.title.label', $title)];

        if ($body !== []) {
            $lines[] = new SummaryLine(self::TRANSLATIONS.'.form.body.label', $body);
        }

        if ($discountCode !== null) {
            $discount = $this->discountWithCoupon($discountCode);
            $lines[] = new SummaryLine(
                self::TRANSLATIONS.'.form.discount_code.label',
                $discount === null ? $discountCode : "{$discountCode} ({$discount->name}, id:{$discount->getKey()})",
            );

            if ($discount === null) {
                $codeNotes[] = __(self::TRANSLATIONS.'.ai_tool.notes.unknown_discount_code', ['code' => $discountCode]);
            }
        }

        if ($buttonUrl !== null) {
            $lines[] = new SummaryLine(self::TRANSLATIONS.'.form.cta_label.label', $buttonLabel);
            $lines[] = new SummaryLine(self::TRANSLATIONS.'.form.cta_url.label', $buttonUrl);
        }

        array_push(
            $lines,
            new SummaryLine(self::TRANSLATIONS.'.form.display_on.label', $this->pageLabels($data['display_on']), isDefault: $pages === null),
            new SummaryLine(self::TRANSLATIONS.'.form.delay_seconds.label', $data['delay_seconds'], isDefault: $delay === null),
            new SummaryLine(self::TRANSLATIONS.'.form.width_percentage.label', $data['width_percentage'].'%', isDefault: $width === null),
            new SummaryLine(self::TRANSLATIONS.'.form.show_once.label', $data['show_once'], isDefault: $showOnce === null),
        );

        $overlapNotes = $this->problems === [] && ($common['active'] ?? true)
            ? $this->overlapNotes($data['display_on'], $common['sort_order'] ?? 0, $common['starts_at'], $common['ends_at'])
            : [];

        return $this->draft(self::TYPE, self::TRANSLATIONS, $data, $lines, $common, [...$overlapNotes, ...$codeNotes]);
    }

    /**
     * The discount code shown in the popup, at most 100 characters.
     *
     * @param  array<string, mixed>  $params
     */
    private function discountCode(array $params): ?string
    {
        $code = $this->text($params, 'discount_code');

        if ($code !== null && mb_strlen($code) > self::MAX_DISCOUNT_CODE_LENGTH) {
            $this->problems[] = 'discount_code must be at most '.self::MAX_DISCOUNT_CODE_LENGTH.' characters.';
        }

        return $code;
    }

    /**
     * The page types the popup shows on, in the admin form's order; null when not given.
     *
     * @param  array<string, mixed>  $params
     * @return array<int, string>|null
     */
    private function pages(array $params): ?array
    {
        $given = $this->strings($params, 'pages');

        if ($given === []) {
            return null;
        }

        $known = PopupDisplayPages::defaults();
        $pages = array_map(Str::lower(...), $given);

        foreach (array_diff($pages, $known) as $unknown) {
            $this->problems[] = "pages: \"{$unknown}\" is not a page type. Page types: ".implode(', ', $known).'.';
        }

        return array_values(array_intersect($known, $pages));
    }

    /**
     * The delay in seconds before the popup shows, 0 or more.
     *
     * @param  array<string, mixed>  $params
     */
    private function delay(array $params): ?int
    {
        $delay = $this->integer($params, 'delay_seconds');

        if ($delay !== null && $delay < 0) {
            $this->problems[] = 'delay_seconds must be a whole number of 0 or more.';
        }

        return $delay;
    }

    /**
     * The popup width as a percentage of the screen, from 30 to 100.
     *
     * @param  array<string, mixed>  $params
     */
    private function width(array $params): ?int
    {
        $width = $this->integer($params, 'width_percentage');

        if ($width !== null && ($width < self::MIN_WIDTH_PERCENTAGE || $width > self::MAX_WIDTH_PERCENTAGE)) {
            $this->problems[] = 'width_percentage must be a whole number from '.self::MIN_WIDTH_PERCENTAGE.' to '.self::MAX_WIDTH_PERCENTAGE.'.';
        }

        return $width;
    }

    /**
     * The discount whose coupon is the code, ignoring case.
     */
    private function discountWithCoupon(string $code): ?Discount
    {
        return Discount::modelClass()::query()
            ->whereRaw('UPPER(coupon) = ?', [Str::upper($code)])
            ->orderBy('id')
            ->first();
    }

    /**
     * One note per active popup that shares page types and dates with the new one, saying which
     * of the two the storefront shows there: the first by sort order, then by age.
     *
     * @param  array<int, string>  $pages
     * @return array<int, string>
     */
    private function overlapNotes(array $pages, int $sortOrder, ?CarbonImmutable $startsAt, ?CarbonImmutable $endsAt): array
    {
        $now = CarbonImmutable::now();
        $from = $startsAt !== null && $startsAt->greaterThan($now) ? $startsAt : $now;

        return ContentBlock::query()
            ->ofType(self::TYPE)
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $from))
            ->when($endsAt !== null, fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $endsAt)
            ))
            ->ordered()
            ->get()
            ->map(function (ContentBlock $popup) use ($pages, $sortOrder): ?string {
                $shared = array_values(array_intersect($pages, (array) ($popup->data['display_on'] ?? [])));

                if ($shared === []) {
                    return null;
                }

                $key = $popup->sort_order <= $sortOrder ? 'shown_instead_of_new' : 'new_shown_instead';

                return __(self::TRANSLATIONS.".ai_tool.notes.{$key}", [
                    'title' => $popup->translateData('title') ?? '',
                    'id' => $popup->getKey(),
                    'pages' => $this->pageLabels($shared),
                ]);
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The admin labels of page types, e.g. "Homepage, Product pages".
     *
     * @param  array<int, string>  $pages
     */
    private function pageLabels(array $pages): string
    {
        $options = PopupDisplayPages::options();

        return collect($pages)->map(fn (string $page): string => $options[$page] ?? $page)->implode(', ');
    }
}
