<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lunar\DiscountTypes\AdvancedAmountOff;
use Lunar\DiscountTypes\BuyXGetY;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;
use Throwable;

final class DiscountDraftFactory
{
    /**
     * The type values the tool accepts, and the discount type each one creates.
     *
     * @var array<string, class-string>
     */
    public const TYPES = [
        'amount_off' => AdvancedAmountOff::class,
        'buy_x_get_y' => BuyXGetY::class,
    ];

    /**
     * The kinds of records an Advanced amount off discount can be limited to or exclude.
     *
     * @var array<int, string>
     */
    public const LIMITATION_KINDS = [
        ReferenceResolver::PRODUCT,
        ReferenceResolver::VARIANT,
        ReferenceResolver::COLLECTION,
        ReferenceResolver::BRAND,
    ];

    /**
     * The kinds of records a Buy X Get Y discount can have as conditions and rewards.
     *
     * @var array<int, string>
     */
    public const CONDITION_KINDS = [
        ReferenceResolver::PRODUCT,
        ReferenceResolver::VARIANT,
        ReferenceResolver::COLLECTION,
    ];

    /**
     * The problems found in the request being validated.
     *
     * @var array<int, string>
     */
    private array $problems = [];

    /**
     * The settings filled in by default in the request being validated.
     *
     * @var array<int, string>
     */
    private array $defaults = [];

    public function __construct(
        private readonly ReferenceResolver $references,
    ) {}

    /**
     * Validates the arguments and returns the discount they describe.
     *
     * @param  array<string, mixed>  $params  The arguments the assistant passed to create_discount.
     *
     * @throws InvalidDiscountRequest Listing every problem when the arguments are missing, invalid or ambiguous.
     */
    public function make(array $params): DiscountDraft
    {
        $this->problems = [];
        $this->defaults = [];

        $type = $this->type($params);
        $name = $this->name($params);
        $handle = $this->handle($params, $name);
        [$startsAt, $endsAt] = $this->period($params);
        $priority = $this->priority($params);
        $stop = $this->stop($params);
        $coupon = $this->coupon($params);
        $maxUses = $this->usageLimit($params, 'max_uses');
        $maxUsesPerUser = $this->usageLimit($params, 'max_uses_per_user');
        $currencies = $this->enabledCurrencies();
        $minCartAmounts = $this->amounts($params, 'min_cart_amounts', $currencies);
        $channels = $this->availability($params, 'channels', ReferenceResolver::CHANNEL, Channel::modelClass());
        $customerGroups = $this->availability($params, 'customer_groups', ReferenceResolver::CUSTOMER_GROUP, CustomerGroup::modelClass());
        $customers = $this->references($params, 'customers', ReferenceResolver::CUSTOMER);

        $data = ['min_prices' => $minCartAmounts];
        $limitations = $exclusions = $conditions = $rewards = collect();

        if ($type === AdvancedAmountOff::class) {
            $data = $this->amountOffData($params, $currencies, $coupon, $minCartAmounts);
            $limitations = $this->items($params, 'limitations', self::LIMITATION_KINDS);
            $exclusions = $this->items($params, 'exclusions', self::LIMITATION_KINDS);
            $this->rejectSettingsOf($params, ['conditions', 'rewards', 'min_qty', 'automatically_add_rewards'], 'buy_x_get_y');
        }

        if ($type === BuyXGetY::class) {
            $data = $this->buyXGetYData($params, $minCartAmounts);
            $conditions = $this->requiredItems($params, 'conditions', 'condition item (a product, variant or collection to buy)');
            $rewards = $this->requiredItems($params, 'rewards', 'reward item (a product, variant or collection given)');
            $this->rejectSettingsOf($params, ['percentage', 'fixed_amounts', 'free_shipping', 'limitations', 'exclusions'], 'amount_off');
        }

        if ($this->problems !== []) {
            throw new InvalidDiscountRequest($this->problems);
        }

        return new DiscountDraft(
            type: $type,
            name: $name,
            handle: $handle,
            startsAt: $startsAt,
            endsAt: $endsAt,
            priority: $priority,
            stop: $stop,
            coupon: $coupon,
            maxUses: $maxUses,
            maxUsesPerUser: $maxUsesPerUser,
            data: $data,
            channels: $channels,
            customerGroups: $customerGroups,
            customers: $customers,
            limitations: $limitations,
            exclusions: $exclusions,
            conditions: $conditions,
            rewards: $rewards,
            defaults: $this->defaults,
        );
    }

    /**
     * The discount type class for the type argument.
     *
     * @param  array<string, mixed>  $params
     * @return class-string|null
     */
    private function type(array $params): ?string
    {
        $value = $this->text($params, 'type');

        if ($value === null) {
            $this->problems[] = 'The discount type is missing: ask the user whether they want amount_off (a percentage or fixed amount off, or free shipping) or buy_x_get_y (buy items, get an item free).';

            return null;
        }

        $type = self::TYPES[Str::lower($value)] ?? null;

        if ($type === null) {
            $this->problems[] = "Unknown type \"{$value}\": use amount_off or buy_x_get_y.";
        }

        return $type;
    }

    /**
     * The discount name, which has no default.
     *
     * @param  array<string, mixed>  $params
     */
    private function name(array $params): ?string
    {
        $name = $this->text($params, 'name');

        if ($name === null) {
            $this->problems[] = 'The discount name is missing: ask the user for one.';
        } elseif (mb_strlen($name) > 255) {
            $this->problems[] = 'The name must be at most 255 characters.';
        }

        return $name;
    }

    /**
     * The given handle, which must be free, or a free slug of the name.
     *
     * @param  array<string, mixed>  $params
     */
    private function handle(array $params, ?string $name): ?string
    {
        $handle = $this->text($params, 'handle');

        if ($handle === null) {
            $this->defaults[] = 'handle';

            return $name === null ? null : $this->uniqueHandle($name);
        }

        if (mb_strlen($handle) > 255) {
            $this->problems[] = 'The handle must be at most 255 characters.';
        } elseif (Discount::modelClass()::query()->where('handle', $handle)->exists()) {
            $this->problems[] = "The handle \"{$handle}\" is already used by another discount: ask the user for another one, or leave handle out to generate one.";
        }

        return $handle;
    }

    /**
     * A slug of the name that no discount uses yet, with a -2, -3 ... suffix when needed.
     */
    private function uniqueHandle(string $name): string
    {
        $base = Str::slug($name) ?: 'discount';
        $handle = $base;
        $suffix = 2;

        while (Discount::modelClass()::query()->where('handle', $handle)->exists()) {
            $handle = $base.'-'.$suffix++;
        }

        return $handle;
    }

    /**
     * The start and end; null means "when created" and "no end".
     *
     * @param  array<string, mixed>  $params
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function period(array $params): array
    {
        $startsAt = $this->date($params, 'starts_at', endOfDay: false);
        $endsAt = $this->date($params, 'ends_at', endOfDay: true);

        if (! $this->given($params, 'starts_at')) {
            $this->defaults[] = 'starts_at';
        }

        if (! $this->given($params, 'ends_at')) {
            $this->defaults[] = 'ends_at';
        }

        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt ?? CarbonImmutable::now())) {
            $start = $startsAt?->format('Y-m-d H:i') ?? 'now, when it is created';
            $this->problems[] = "The end ({$endsAt->format('Y-m-d H:i')}) must be after the start ({$start}).";
        }

        return [$startsAt, $endsAt];
    }

    /**
     * A date argument in the application timezone; a date without a time starts at the
     * beginning of the day, or ends at the end of the day.
     *
     * @param  array<string, mixed>  $params
     */
    private function date(array $params, string $key, bool $endOfDay): ?CarbonImmutable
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

    /**
     * The priority from 1 to 100, 1 by default.
     *
     * @param  array<string, mixed>  $params
     */
    private function priority(array $params): int
    {
        $priority = $this->integer($params, 'priority');

        if ($priority === null) {
            if (! $this->given($params, 'priority')) {
                $this->defaults[] = 'priority';
            }

            return 1;
        }

        if ($priority < 1 || $priority > 100) {
            $this->problems[] = 'priority must be a whole number from 1 to 100.';
        }

        return $priority;
    }

    /**
     * Whether lower-priority discounts are skipped after this one, off by default.
     *
     * @param  array<string, mixed>  $params
     */
    private function stop(array $params): bool
    {
        $stop = $this->boolean($params, 'stop');

        if ($stop === null) {
            $this->defaults[] = 'stop';
        }

        return $stop ?? false;
    }

    /**
     * The coupon in upper case, which no other discount may use in any case.
     *
     * @param  array<string, mixed>  $params
     */
    private function coupon(array $params): ?string
    {
        $coupon = $this->text($params, 'coupon');

        if ($coupon === null) {
            return null;
        }

        $coupon = Str::upper($coupon);

        if (mb_strlen($coupon) > 255) {
            $this->problems[] = 'The coupon must be at most 255 characters.';
        } elseif (Discount::modelClass()::query()->whereRaw('UPPER(coupon) = ?', [$coupon])->exists()) {
            $this->problems[] = "The coupon \"{$coupon}\" is already used by another discount: ask the user for another code.";
        }

        return $coupon;
    }

    /**
     * A usage limit, which must be a positive whole number when given.
     *
     * @param  array<string, mixed>  $params
     */
    private function usageLimit(array $params, string $key): ?int
    {
        $limit = $this->integer($params, $key);

        if ($limit !== null && $limit < 1) {
            $this->problems[] = "{$key} must be a positive whole number.";
        }

        return $limit;
    }

    /**
     * The enabled currencies, keyed by upper-case code.
     *
     * @return Collection<string, Currency>
     */
    private function enabledCurrencies(): Collection
    {
        return Currency::modelClass()::query()
            ->where('enabled', true)
            ->get()
            ->keyBy(fn (Currency $currency): string => Str::upper($currency->code));
    }

    /**
     * Amounts given as "10" (default currency) or "EUR=10", in each currency's minor units.
     *
     * @param  array<string, mixed>  $params
     * @param  Collection<string, Currency>  $currencies  The enabled currencies, keyed by code.
     * @return array<string, int> Currency code => amount in minor units.
     */
    private function amounts(array $params, string $key, Collection $currencies): array
    {
        $amounts = [];

        foreach ($this->strings($params, $key) as $entry) {
            [$code, $amount] = str_contains($entry, '=')
                ? array_map(trim(...), explode('=', $entry, 2))
                : [null, $entry];

            $currency = $code === null
                ? $currencies->first(fn (Currency $currency): bool => (bool) $currency->default)
                : $currencies->get(Str::upper($code));

            if ($currency === null) {
                $this->problems[] = $code === null
                    ? "{$key}: there is no enabled default currency, so give the currency as CODE=amount."
                    : "{$key}: \"{$code}\" is not an enabled currency. Enabled currencies: {$currencies->keys()->implode(', ')}.";

                continue;
            }

            if (! is_numeric($amount) || (float) $amount <= 0) {
                $this->problems[] = "{$key}: \"{$entry}\" is not a positive amount; use \"10\" for the default currency or \"EUR=10\".";

                continue;
            }

            if (isset($amounts[$currency->code])) {
                $this->problems[] = "{$key} gives an amount in {$currency->code} more than once.";

                continue;
            }

            $amounts[$currency->code] = (int) round((float) $amount * (int) $currency->factor);
        }

        return $amounts;
    }

    /**
     * The channels or customer groups given. When none are given, the shop's only one by
     * default, or a problem listing every one when the shop has several to choose from.
     *
     * @param  array<string, mixed>  $params
     * @param  class-string<Model>  $modelClass
     * @return Collection<int, Model>
     */
    private function availability(array $params, string $key, string $kind, string $modelClass): Collection
    {
        if ($this->given($params, $key)) {
            return $this->references($params, $key, $kind);
        }

        $records = $modelClass::query()->orderBy((new $modelClass)->getKeyName())->get();

        if ($records->count() > 1) {
            $noun = str_replace('_', ' ', $key);
            $listed = $records->map(fn (Model $record): string => $this->references->label($record))->implode(', ');
            $this->problems[] = "The shop has several {$noun}: {$listed}. Ask the user which ones the discount applies to (all of them is a valid answer), then pass them in {$key}.";

            return collect();
        }

        $this->defaults[] = $key;

        return $records;
    }

    /**
     * The records of one kind a list of references names.
     *
     * @param  array<string, mixed>  $params
     * @return Collection<int, Model>
     */
    private function references(array $params, string $key, string $kind): Collection
    {
        return collect($this->strings($params, $key))
            ->map(fn (string $reference): ?Model => $this->resolve($kind, $reference))
            ->filter()
            ->unique(fn (Model $record): mixed => $record->getKey())
            ->values();
    }

    /**
     * The records a list of "kind:reference" entries names, e.g. "collection:Summer".
     *
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $kinds  The kinds allowed in this list.
     * @return Collection<int, Model>
     */
    private function items(array $params, string $key, array $kinds): Collection
    {
        $items = collect();

        foreach ($this->strings($params, $key) as $entry) {
            [$kind, $reference] = array_pad(explode(':', $entry, 2), 2, '');
            $kind = Str::lower(trim($kind));

            if (! in_array($kind, $kinds, true) || trim($reference) === '') {
                $this->problems[] = "{$key}: \"{$entry}\" must be kind:reference, where kind is ".implode(', ', $kinds).' (e.g. collection:Summer or product:id:12).';

                continue;
            }

            $items->push($this->resolve($kind, $reference));
        }

        return $items->filter()
            ->unique(fn (Model $record): string => $record->getMorphClass().':'.$record->getKey())
            ->values();
    }

    /**
     * Buy X Get Y condition or reward items, of which there must be at least one.
     *
     * @param  array<string, mixed>  $params
     * @param  string  $description  What one item is, for the message when there is none.
     * @return Collection<int, Model>
     */
    private function requiredItems(array $params, string $key, string $description): Collection
    {
        if (! $this->given($params, $key)) {
            $this->problems[] = "A buy_x_get_y discount needs at least one {$description} in {$key}: ask the user.";

            return collect();
        }

        return $this->items($params, $key, self::CONDITION_KINDS);
    }

    /**
     * The data column of an Advanced amount off discount.
     *
     * @param  array<string, mixed>  $params
     * @param  Collection<string, Currency>  $currencies
     * @param  array<string, int>  $minCartAmounts
     * @return array<string, mixed>
     */
    private function amountOffData(array $params, Collection $currencies, ?string $coupon, array $minCartAmounts): array
    {
        $percentage = $this->percentage($params);
        $fixedAmounts = $this->amounts($params, 'fixed_amounts', $currencies);
        $freeShipping = $this->boolean($params, 'free_shipping') ?? false;

        if ($this->given($params, 'percentage') && $this->given($params, 'fixed_amounts')) {
            $this->problems[] = 'A discount takes either a percentage or fixed amounts, not both: ask the user which one they want.';
        }

        if (! $this->given($params, 'percentage') && ! $this->given($params, 'fixed_amounts') && ! $freeShipping) {
            $this->problems[] = 'The discount value is missing: ask the user for a percentage, a fixed amount or free shipping.';
        }

        if ($coupon !== null) {
            $this->checkFixedAmountCoupon($fixedAmounts, $minCartAmounts);
        }

        if ($fixedAmounts !== []) {
            return [
                'fixed_value' => true,
                'fixed_values' => $fixedAmounts,
                'free_shipping' => $freeShipping,
                'min_prices' => $minCartAmounts,
            ];
        }

        return [
            'fixed_value' => false,
            'percentage' => $percentage,
            'free_shipping' => $freeShipping,
            'min_prices' => $minCartAmounts,
        ];
    }

    /**
     * The percentage, greater than 0 and at most 100; a whole number is kept as an integer.
     *
     * @param  array<string, mixed>  $params
     */
    private function percentage(array $params): int|float|null
    {
        $percentage = $this->number($params, 'percentage');

        if ($percentage === null) {
            return null;
        }

        if ($percentage <= 0 || $percentage > 100) {
            $this->problems[] = 'percentage must be greater than 0 and at most 100.';
        }

        return floor($percentage) === $percentage ? (int) $percentage : $percentage;
    }

    /**
     * The admin edit form's rule for a coupon with a fixed amount: every currency with a fixed
     * amount needs a minimum cart amount that is at least that amount.
     *
     * @param  array<string, int>  $fixedAmounts
     * @param  array<string, int>  $minCartAmounts
     */
    private function checkFixedAmountCoupon(array $fixedAmounts, array $minCartAmounts): void
    {
        foreach ($fixedAmounts as $code => $amount) {
            if (! isset($minCartAmounts[$code])) {
                $this->problems[] = "A fixed-amount coupon needs a minimum cart amount in {$code} that is at least the fixed amount: ask the user for one.";

                continue;
            }

            if ($minCartAmounts[$code] < $amount) {
                $this->problems[] = "The minimum cart amount in {$code} must not be below the fixed amount.";
            }
        }
    }

    /**
     * The data column of a Buy X Get Y discount; reward and maximum reward quantity are always 1,
     * as the admin form fixes them.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, int>  $minCartAmounts
     * @return array<string, mixed>
     */
    private function buyXGetYData(array $params, array $minCartAmounts): array
    {
        $minQty = $this->integer($params, 'min_qty');
        $automaticallyAddRewards = $this->boolean($params, 'automatically_add_rewards');

        if ($minQty === null) {
            $this->defaults[] = 'min_qty';
        } elseif ($minQty < 1) {
            $this->problems[] = 'min_qty must be a whole number of at least 1.';
        }

        if ($automaticallyAddRewards === null) {
            $this->defaults[] = 'automatically_add_rewards';
        }

        return [
            'min_qty' => $minQty ?? 1,
            'reward_qty' => 1,
            'max_reward_qty' => 1,
            'automatically_add_rewards' => $automaticallyAddRewards ?? false,
            'min_prices' => $minCartAmounts,
        ];
    }

    /**
     * Refuses settings that belong to the other discount type.
     *
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $keys
     * @param  string  $otherType  The type the settings belong to.
     */
    private function rejectSettingsOf(array $params, array $keys, string $otherType): void
    {
        foreach ($keys as $key) {
            if ($this->given($params, $key)) {
                $this->problems[] = "{$key} is only available for {$otherType} discounts.";
            }
        }
    }

    /**
     * Resolves one reference, recording the problem when it matches no record or several.
     */
    private function resolve(string $kind, string $reference): ?Model
    {
        try {
            return $this->references->resolve($kind, $reference);
        } catch (InvalidDiscountRequest $unresolved) {
            array_push($this->problems, ...$unresolved->problems);

            return null;
        }
    }

    /**
     * Whether the argument has a value: null, empty text, an empty list and false count as not given.
     *
     * @param  array<string, mixed>  $params
     */
    private function given(array $params, string $key): bool
    {
        return ! in_array($params[$key] ?? null, [null, '', [], false], true);
    }

    /**
     * A trimmed text argument, or null when it is not given.
     *
     * @param  array<string, mixed>  $params
     */
    private function text(array $params, string $key): ?string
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
    private function integer(array $params, string $key): ?int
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
    private function number(array $params, string $key): ?float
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
    private function boolean(array $params, string $key): ?bool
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
    private function strings(array $params, string $key): array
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
}
