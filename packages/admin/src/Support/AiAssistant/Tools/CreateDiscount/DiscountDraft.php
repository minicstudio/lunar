<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Lunar\DiscountTypes\AbstractDiscountType;
use Lunar\DiscountTypes\BuyXGetY;
use Lunar\Models\Contracts\Channel;
use Lunar\Models\Contracts\Customer;
use Lunar\Models\Contracts\CustomerGroup;

final readonly class DiscountDraft
{
    /**
     * @param  class-string<AbstractDiscountType>  $type  The discount type class.
     * @param  CarbonImmutable|null  $startsAt  Null means "when created".
     * @param  CarbonImmutable|null  $endsAt  Null means no end.
     * @param  array<string, mixed>  $data  The discount's data column, keyed as the admin form keys it.
     * @param  Collection<int, Channel>  $channels  The channels the discount is enabled in.
     * @param  Collection<int, CustomerGroup>  $customerGroups  The customer groups it is enabled and visible for.
     * @param  Collection<int, Customer>  $customers  The customers it is restricted to; empty for everyone.
     * @param  Collection<int, Model>  $limitations  Products, variants, collections and brands it is limited to.
     * @param  Collection<int, Model>  $exclusions  Products, variants, collections and brands it never discounts.
     * @param  Collection<int, Model>  $conditions  Buy X Get Y products, variants and collections to buy.
     * @param  Collection<int, Model>  $rewards  Buy X Get Y products, variants and collections given.
     * @param  array<int, string>  $defaults  The settings filled in by default (handle, starts_at, ends_at, priority, stop, channels, customer_groups, min_qty, automatically_add_rewards).
     */
    public function __construct(
        public string $type,
        public string $name,
        public string $handle,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public int $priority,
        public bool $stop,
        public ?string $coupon,
        public ?int $maxUses,
        public ?int $maxUsesPerUser,
        public array $data,
        public Collection $channels,
        public Collection $customerGroups,
        public Collection $customers,
        public Collection $limitations,
        public Collection $exclusions,
        public Collection $conditions,
        public Collection $rewards,
        public array $defaults,
    ) {}

    /**
     * Whether the setting was filled in by default rather than given in the request.
     */
    public function isDefault(string $setting): bool
    {
        return in_array($setting, $this->defaults, true);
    }

    /**
     * Whether this is a Buy X Get Y discount (otherwise Advanced amount off).
     */
    public function isBuyXGetY(): bool
    {
        return $this->type === BuyXGetY::class;
    }
}
