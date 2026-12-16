<?php

namespace Lunar\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\Attribute as EloquentAttribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Lunar\Base\BaseModel;
use Lunar\Base\Casts\DiscountBreakdown;
use Lunar\Base\Casts\Price;
use Lunar\Base\Casts\ShippingBreakdown;
use Lunar\Base\Casts\TaxBreakdown;
use Lunar\Base\Traits\HasMacros;
use Lunar\Base\Traits\HasTags;
use Lunar\Base\Traits\LogsActivity;
use Lunar\Base\Traits\Searchable;
use Lunar\Base\ValueObjects\Cart\ShippingBreakdown as ShippingBreakdownValue;
use Lunar\Base\ValueObjects\Cart\TaxBreakdown as TaxBreakdownValue;
use Lunar\Database\Factories\OrderFactory;
use Lunar\DataTypes\Price as PriceDataType;
use Lunar\Exceptions\UnsupportedWeightUnitException;
use Lunar\Loyalty\Models\LoyaltyTransaction;
use Lunar\Review\Models\Review;
use Lunar\Shipping\Models\ShippingZone;

/**
 * @property int $id
 * @property ?int $customer_id
 * @property ?int $user_id
 * @property int $channel_id
 * @property bool $new_customer
 * @property string $status
 * @property ?string $reference
 * @property ?string $customer_reference
 * @property PriceDataType $sub_total
 * @property PriceDataType $discount_total
 * @property PriceDataType $shipping_total
 * @property Collection<int, mixed> $discount_breakdown
 * @property ShippingBreakdownValue $shipping_breakdown
 * @property TaxBreakdownValue $tax_breakdown
 * @property PriceDataType $tax_total
 * @property PriceDataType $total
 * @property ?string $notes
 * @property string $currency_code
 * @property ?string $compare_currency_code
 * @property float $exchange_rate
 * @property ?Carbon $placed_at
 * @property array<string, mixed>|\ArrayObject<array-key, mixed>|null $meta
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read PriceDataType $coupon_total
 * @property-read PriceDataType $coupon_total_without_tax
 * @property-read PriceDataType $shipping_discount_total
 *
 * @method HasMany<Review, $this> reviews()
 * @method HasOne<LoyaltyTransaction, $this> loyaltyEarnTransaction()
 * @method BelongsToMany<ShippingZone, $this> shippingZone()
 */
class Order extends BaseModel implements Contracts\Order
{
    use HasFactory,
        HasMacros,
        HasTags,
        LogsActivity,
        Searchable;

    /**
     * {@inheritDoc}
     */
    protected $casts = [
        'tax_breakdown' => TaxBreakdown::class,
        'meta' => AsArrayObject::class,
        'placed_at' => 'datetime',
        'sub_total' => Price::class,
        'discount_total' => Price::class,
        'discount_breakdown' => DiscountBreakdown::class,
        'shipping_breakdown' => ShippingBreakdown::class,
        'tax_total' => Price::class,
        'total' => Price::class,
        'shipping_total' => Price::class,
        'new_customer' => 'boolean',
    ];

    /**
     * {@inheritDoc}
     */
    protected $guarded = [];

    protected static function newFactory()
    {
        return OrderFactory::new();
    }

    public function getStatusLabelAttribute(): string
    {
        $label = config('lunar.orders.statuses.'.$this->status.'.label');

        if (filled($label)) {
            return __($label);
        }

        $key = 'lunarpanel::order.statuses.'.$this->status;

        if (filled($this->status) && Lang::has($key)) {
            return __($key);
        }

        return filled($this->status) ? $this->status : 'N/A';
    }

    /**
     * Leave test orders and split originals out of revenue figures, statistics, and charts.
     *
     * Statuses flagged with `exclude_from_reports` are skipped. `split` is always
     * skipped, including when a published status list omits that flag, so the
     * original order is not counted again beside the orders it was split into.
     */
    public function scopeReportable(Builder $query): Builder
    {
        $excludedStatuses = collect(config('lunar.orders.statuses', []))
            ->filter(fn (array $status): bool => (bool) ($status['exclude_from_reports'] ?? false))
            ->keys()
            ->push('split')
            ->filter(fn (mixed $status): bool => is_string($status) && $status !== '')
            ->unique()
            ->values();

        return $query->whereNotIn($query->qualifyColumn('status'), $excludedStatuses->all());
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::modelClass());
    }

    /**
     * @return BelongsTo<Cart, $this>
     */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::modelClass());
    }

    /**
     * @return HasMany<OrderLine>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::modelClass())->orderBy('id');
    }

    public function physicalLines(): HasMany
    {
        return $this->lines()->whereType('physical');
    }

    public function digitalLines(): HasMany
    {
        return $this->lines()->whereType('digital');
    }

    /**
     * @return HasMany<OrderLine>
     */
    public function shippingLines(): HasMany
    {
        return $this->lines()->whereType('shipping');
    }

    /**
     * @return HasMany<OrderLine>
     */
    public function productLines(): HasMany
    {
        return $this->lines()->where('type', '!=', 'shipping');
    }

    /**
     * Whether staff still need to call the customer about a recorded preorder line.
     */
    public function awaitsPreorderConsultation(): bool
    {
        $this->loadMissing('productLines');

        return $this->productLines->contains(function (object $line): bool {
            if (! $this->lineIsRecordedPreorder($line)) {
                return false;
            }

            return blank($this->lineMeta($line)['preorder_consultation_completed_at'] ?? null);
        });
    }

    /**
     * When staff marked the phone consultation done, from the latest stamped product line.
     */
    public function preorderConsultationCompletedAt(): ?Carbon
    {
        $this->loadMissing('productLines');

        $completedAt = null;

        foreach ($this->productLines as $line) {
            $value = $this->lineMeta($line)['preorder_consultation_completed_at'] ?? null;

            if (! is_string($value) || blank($value)) {
                continue;
            }

            try {
                $parsed = Carbon::parse($value);
            } catch (\Throwable) {
                continue;
            }

            if ($completedAt === null || $parsed->greaterThan($completedAt)) {
                $completedAt = $parsed;
            }
        }

        return $completedAt;
    }

    /**
     * The order has a recorded preorder line and another product line.
     */
    public function hasMixedPreorderLines(): bool
    {
        $this->loadMissing('productLines');

        $recorded = false;
        $other = false;

        foreach ($this->productLines as $line) {
            if ($this->lineIsRecordedPreorder($line)) {
                $recorded = true;
            } else {
                $other = true;
            }
        }

        return $recorded && $other;
    }

    private function lineIsRecordedPreorder(object $line): bool
    {
        return ($this->lineMeta($line)['preorder'] ?? null) === true;
    }

    /**
     * @return array<string, mixed>
     */
    private function lineMeta(object $line): array
    {
        $meta = $line->meta ?? null;

        if ($meta instanceof \ArrayObject) {
            return $meta->getArrayCopy();
        }

        return is_array($meta) ? $meta : [];
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::modelClass(), 'currency_code', 'code');
    }

    /**
     * @return HasMany<OrderAddress>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(OrderAddress::modelClass(), 'order_id');
    }

    /**
     * @return HasOne<OrderAddress>
     */
    public function shippingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::modelClass(), 'order_id')->whereType('shipping');
    }

    /**
     * @return HasOne<OrderAddress>
     */
    public function billingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::modelClass(), 'order_id')->whereType('billing');
    }

    /**
     * @return HasMany<Transaction>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::modelClass())->orderBy('created_at', 'desc');
    }

    /**
     * @return HasMany<Transaction>
     */
    public function captures(): HasMany
    {
        return $this->transactions()->whereType('capture');
    }

    /**
     * @return HasMany<Transaction>
     */
    public function intents(): HasMany
    {
        return $this->transactions()->whereType('intent');
    }

    /**
     * @return HasMany<Transaction>
     */
    public function refunds(): HasMany
    {
        return $this->transactions()->whereType('refund');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::modelClass());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            config('auth.providers.users.model')
        );
    }

    public function isDraft(): bool
    {
        return ! $this->isPlaced();
    }

    public function isPlaced(): bool
    {
        return ! blank($this->placed_at);
    }

    public static function getDefaultLogExcept(): array
    {
        return [
            'status',
        ];
    }

    /**
     * Sum of coupon discounts.
     */
    protected function couponTotal(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: fn () => new PriceDataType($this->couponDiscountTotals()['inc_tax'], $this->currency, 1),
        );
    }

    /**
     * Sum of coupon discounts excluding tax.
     */
    protected function couponTotalWithoutTax(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: fn () => new PriceDataType($this->couponDiscountTotals()['net'], $this->currency, 1),
        );
    }

    /**
     * Calculate the coupon discount total, both excluding and including tax.
     *
     * @return array{net: int, inc_tax: int}
     */
    protected function couponDiscountTotals(): array
    {
        $net = 0;
        $incTax = 0;

        $couponBreakdowns = $this->discount_breakdown->filter(function ($breakdown) {
            return $breakdown->discount->coupon !== null;
        });

        foreach ($couponBreakdowns as $breakdown) {
            if ($breakdown->discount->data->fixed_value ?? false) {
                $couponNet = 0;
                $taxRate = 0.0;

                foreach ($breakdown->lines as $lineData) {
                    $amount = (int) ($lineData->amount?->value ?? 0);

                    if ($amount <= 0) {
                        continue;
                    }

                    $couponNet += $amount;
                    $taxRate = $lineData->line?->tax_rate ?? 0.0;
                }

                $net += $couponNet;

                $incTax += config('lunar.pricing.stored_inclusive_of_tax', false)
                    ? $couponNet
                    : (int) round($couponNet * (1 + $taxRate));

                continue;
            }

            $percentage = $breakdown->discount->data->percentage ?? 0;

            foreach ($breakdown->lines as $lineData) {
                $orderLine = $lineData->line;

                if (! $orderLine) {
                    continue;
                }

                $unitPriceExcTax = $orderLine->unit_price_without_coupon->value;

                $discountAmount = ($unitPriceExcTax * $lineData->quantity) * ($percentage / 100);

                $net += (int) $discountAmount;

                $discountAmountIncTax = $discountAmount;

                if (! config('lunar.pricing.stored_inclusive_of_tax', false)) {
                    $discountAmountIncTax = $discountAmount * (1 + $orderLine->tax_rate);
                }

                $incTax += (int) $discountAmountIncTax;
            }
        }

        return ['net' => $net, 'inc_tax' => $incTax];
    }

    /**
     * Sum of percentage discounts without coupons
     */
    protected function discountTotalWithoutCoupon(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: function () {
                $total = $this->discount_breakdown->filter(function ($breakdown) {
                    return $breakdown->discount->coupon === null;
                })->sum('total.value');

                return new PriceDataType($total, $this->currency, 1);
            },
        );
    }

    /**
     * Get the subtotal discounted without coupon, excluding tax.
     */
    protected function subTotalDiscountedWithoutCoupon(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: function () {
                return new PriceDataType($this->sub_total->value - $this->discount_total_without_coupon->value, $this->currency, 1);
            },
        );
    }

    /**
     * Get the subtotal discounted without coupon including tax.
     */
    protected function subTotalDiscountedWithoutCouponIncTax(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: function () {
                if (config('lunar.pricing.stored_inclusive_of_tax', false)) {
                    return $this->sub_total_discounted_without_coupon;
                }

                $total = $this->productLines->sum(function ($line) {
                    return $line->price_without_coupon_inc_tax->value;
                });

                return new PriceDataType((int) $total, $this->currency, 1);
            },
        );
    }

    /**
     * Get the shipping subtotal excluding tax.
     */
    protected function shippingSubTotal(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: function () {
                return new PriceDataType((int) $this->shipping_breakdown->items->sum('price.value'), $this->currency, 1);
            },
        );
    }

    /**
     * Get the shipping amount waived by a free-shipping discount.
     */
    protected function shippingDiscountTotal(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: function () {
                return new PriceDataType((int) $this->shippingLines->sum('discount_total.value'), $this->currency, 1);
            },
        );
    }

    /**
     * Get the total weight in kg of the package based on order items.
     */
    public function getPackageWeightAttribute(): float
    {
        return $this->productLines->sum(function ($item) {
            // in case of weight in grams, convert to kg and if nor g nor kg then throw exception
            switch ($item->purchasable->weight_unit) {
                case 'kg':
                    return $item->quantity * $item->purchasable->weight_value;
                case 'g':
                    // convert grams to kg
                    return ($item->quantity * $item->purchasable->weight_value) / 1000;
                case 'lbs':
                    // convert pounds to kg (1 lb = 0.453592 kg)
                    return ($item->quantity * $item->purchasable->weight_value) * 0.453592;
                default:
                    // if the weight unit is not recognized, throw an exception
                    throw new UnsupportedWeightUnitException('Unsupported weight unit: '.$item->purchasable->weight_unit.'. Please change the weight unit of the product to kg, g, or lbs.');
            }
        });
    }

    /**
     * Get the applied coupon.
     */
    public function getAppliedCouponAttribute(): ?Discount
    {
        return Discount::whereIn(
            'id',
            collect($this->discount_breakdown)
                ->pluck('discount_id')
                ->unique()
        )
            ->whereNotNull('coupon')
            ->first();
    }

    /**
     * Get the status history activities for the order.
     */
    public function getActivitiesByStatuses(array|Collection $statuses): Collection
    {
        return $this->activities()
            ->where('description', 'status-update')
            ->whereIn('properties->new', $statuses)
            ->latest('created_at')
            ->latest('id')
            ->get();
    }
}
