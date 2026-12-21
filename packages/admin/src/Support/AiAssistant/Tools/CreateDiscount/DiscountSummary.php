<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Lunar\Admin\Support\AiAssistant\ReferenceResolver;
use Lunar\Models\Contracts\Brand as BrandContract;
use Lunar\Models\Contracts\Collection as CollectionContract;
use Lunar\Models\Contracts\ProductVariant as ProductVariantContract;
use Lunar\Models\Currency;

final class DiscountSummary
{
    public function __construct(
        private readonly ReferenceResolver $references,
    ) {}

    /**
     * The summary of everything the draft will create.
     */
    public function render(DiscountDraft $draft): string
    {
        $lines = [
            $this->line(__('lunarpanel::discount.form.name.label'), $draft->name),
            $this->line(__('lunarpanel::discount.form.handle.label'), $draft->handle, $draft->isDefault('handle')),
            $this->line(__('lunarpanel::discount.form.type.label'), (new $draft->type)->getName()),
            ...($draft->isBuyXGetY() ? $this->buyXGetYValueLines($draft) : $this->amountOffValueLines($draft)),
            $this->line(__('lunarpanel::discount.form.coupon.label'), $draft->coupon ?? $this->text('none')),
            $this->line(__('lunarpanel::discount.form.max_uses.label'), $draft->maxUses ?? $this->text('unlimited')),
            $this->line(__('lunarpanel::discount.form.max_uses_per_user.label'), $draft->maxUsesPerUser ?? $this->text('unlimited')),
            $this->line(__('lunarpanel::discount.form.minimum_cart_amount.label'), $this->amounts($draft->data['min_prices'] ?? [])),
            $this->line($this->text('starts_at'), $this->date($draft->startsAt) ?? $this->text('when_created'), $draft->isDefault('starts_at')),
            $this->line($this->text('ends_at'), $this->date($draft->endsAt) ?? $this->text('no_end'), $draft->isDefault('ends_at')),
            $this->line(__('lunarpanel::discount.form.priority.label'), $draft->priority, $draft->isDefault('priority')),
            $this->line(__('lunarpanel::discount.form.stop.label'), $this->yesNo($draft->stop), $draft->isDefault('stop')),
            $this->line(__('lunarpanel::channel.plural_label'), $this->records($draft->channels), $draft->isDefault('channels')),
            $this->line(__('lunarpanel::customergroup.plural_label'), $this->records($draft->customerGroups), $draft->isDefault('customer_groups')),
            $this->line(__('lunarpanel::customer.plural_label'), $draft->customers->isEmpty() ? $this->text('all_customers') : $this->records($draft->customers)),
            ...($draft->isBuyXGetY() ? $this->buyXGetYItemLines($draft) : $this->amountOffItemLines($draft)),
        ];

        return implode("\n", $lines);
    }

    /**
     * The percentage or fixed amount and free shipping lines of an Advanced amount off discount.
     *
     * @return array<int, string>
     */
    private function amountOffValueLines(DiscountDraft $draft): array
    {
        $value = $draft->data['fixed_value']
            ? $this->line(__('lunarpanel::discount.form.fixed_value.label'), $this->amounts($draft->data['fixed_values']))
            : $this->line(__('lunarpanel::discount.form.percentage.label'), $draft->data['percentage'] === null ? $this->text('none') : $draft->data['percentage'].'%');

        return [
            $value,
            $this->line(__('lunarpanel::discount.form.free_shipping.label'), $this->yesNo($draft->data['free_shipping'])),
        ];
    }

    /**
     * The limitation and exclusion lines of an Advanced amount off discount.
     *
     * @return array<int, string>
     */
    private function amountOffItemLines(DiscountDraft $draft): array
    {
        return [
            $this->line($this->text('limitations'), $this->items($draft->limitations)),
            $this->line($this->text('exclusions'), $this->items($draft->exclusions)),
        ];
    }

    /**
     * The quantity and reward lines of a Buy X Get Y discount.
     *
     * @return array<int, string>
     */
    private function buyXGetYValueLines(DiscountDraft $draft): array
    {
        return [
            $this->line(__('lunarpanel::discount.form.min_qty.label'), $draft->data['min_qty'], $draft->isDefault('min_qty')),
            $this->line(__('lunarpanel::discount.form.reward_qty.label'), $draft->data['reward_qty']),
            $this->line(__('lunarpanel::discount.form.max_reward_qty.label'), $draft->data['max_reward_qty']),
            $this->line(__('lunarpanel::discount.form.automatic_rewards.label'), $this->yesNo($draft->data['automatically_add_rewards']), $draft->isDefault('automatically_add_rewards')),
        ];
    }

    /**
     * The condition and reward item lines of a Buy X Get Y discount.
     *
     * @return array<int, string>
     */
    private function buyXGetYItemLines(DiscountDraft $draft): array
    {
        return [
            $this->line(__('lunarpanel::discount.form.conditions.heading'), $this->items($draft->conditions)),
            $this->line(__('lunarpanel::discount.relationmanagers.rewards.title'), $this->items($draft->rewards)),
        ];
    }

    /**
     * One "Label: value" line, marked when the value is a default.
     */
    private function line(string $label, string|int $value, bool $isDefault = false): string
    {
        return "{$label}: {$value}".($isDefault ? ' ('.$this->text('default').')' : '');
    }

    /**
     * Records as "name (id:n)", separated by semicolons.
     *
     * @param  Collection<int, Model>  $records
     */
    private function records(Collection $records): string
    {
        if ($records->isEmpty()) {
            return $this->text('none');
        }

        return $records->map(fn (Model $record): string => $this->references->label($record))->implode('; ');
    }

    /**
     * Limitation, exclusion, condition or reward records, each with its kind, e.g. "Collection: Summer (id:3)".
     *
     * @param  Collection<int, Model>  $records
     */
    private function items(Collection $records): string
    {
        if ($records->isEmpty()) {
            return $this->text('none');
        }

        return $records->map(fn (Model $record): string => $this->kind($record).': '.$this->references->label($record))->implode('; ');
    }

    /**
     * The translated name of a record's kind.
     */
    private function kind(Model $record): string
    {
        return match (true) {
            $record instanceof ProductVariantContract => __('lunarpanel::productvariant.label'),
            $record instanceof CollectionContract => __('lunarpanel::collection.label'),
            $record instanceof BrandContract => __('lunarpanel::brand.label'),
            default => __('lunarpanel::product.label'),
        };
    }

    /**
     * Minor-unit amounts per currency as "10.00 RON, 5.00 EUR".
     *
     * @param  array<string, int>  $amounts
     */
    private function amounts(array $amounts): string
    {
        if ($amounts === []) {
            return $this->text('none');
        }

        $currencies = Currency::modelClass()::query()
            ->whereIn('code', array_keys($amounts))
            ->get()
            ->keyBy('code');

        return collect($amounts)
            ->map(function (int $amount, string $code) use ($currencies): string {
                $currency = $currencies->get($code);

                return number_format($amount / (int) $currency->factor, (int) $currency->decimal_places, '.', '').' '.$code;
            })
            ->implode(', ');
    }

    /**
     * A date with its timezone, e.g. "2027-08-31 23:59:59 UTC".
     */
    private function date(?CarbonImmutable $date): ?string
    {
        return $date?->format('Y-m-d H:i:s T');
    }

    /**
     * The translated yes or no.
     */
    private function yesNo(bool $value): string
    {
        return __($value ? 'lunarpanel::global.yes' : 'lunarpanel::global.no');
    }

    /**
     * A summary text of the create_discount tool.
     */
    private function text(string $key): string
    {
        return __("lunarpanel::discount.ai_tool.summary.{$key}");
    }
}
