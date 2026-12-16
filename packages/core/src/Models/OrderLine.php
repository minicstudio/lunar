<?php

namespace Lunar\Models;

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Lunar\Base\BaseModel;
use Lunar\Base\Casts\Price;
use Lunar\Base\Casts\TaxBreakdown;
use Lunar\Base\Traits\HasMacros;
use Lunar\Base\Traits\LogsActivity;
use Lunar\Base\ValueObjects\Cart\TaxBreakdown as TaxBreakdownValue;
use Lunar\Database\Factories\OrderLineFactory;
use Lunar\DataTypes\Price as PriceDataType;

/**
 * @property int $id
 * @property int $order_id
 * @property string $purchasable_type
 * @property int $purchasable_id
 * @property string $type
 * @property string $description
 * @property ?string $option
 * @property string $identifier
 * @property PriceDataType $unit_price
 * @property int $unit_quantity
 * @property int $quantity
 * @property PriceDataType $sub_total
 * @property PriceDataType $discount_total
 * @property TaxBreakdownValue $tax_breakdown
 * @property PriceDataType $tax_total
 * @property PriceDataType $total
 * @property ?string $notes
 * @property array<string, mixed>|\ArrayObject<array-key, mixed>|null $meta
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read ProductVariant $purchasable
 */
class OrderLine extends BaseModel implements Contracts\OrderLine
{
    use HasFactory;
    use HasMacros;
    use LogsActivity;

    /**
     * Return a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return OrderLineFactory::new();
    }

    /**
     * Define which attributes should be
     * protected from mass assignment.
     *
     * @var array
     */
    protected $guarded = [];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'unit_quantity' => 'integer',
        'quantity' => 'integer',
        'meta' => AsArrayObject::class,
        'tax_breakdown' => TaxBreakdown::class,
        'unit_price' => Price::class,
        'sub_total' => Price::class,
        'tax_total' => Price::class,
        'discount_total' => Price::class,
        'total' => Price::class,
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::modelClass());
    }

    public function purchasable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Smallest quantity that can be placed on one order when this line is split.
     *
     * Uses the variant's purchase step and the pack size stored on the line.
     */
    public function splitQuantityStep(): int
    {
        $stored = max(1, (int) $this->unit_quantity);
        $purchasable = $this->purchasable;

        if (! $purchasable instanceof ProductVariant) {
            return $stored;
        }

        return max($stored, $purchasable->effectiveQuantityIncrement());
    }

    public function currency(): HasOneThrough
    {
        return $this->hasOneThrough(
            Currency::modelClass(),
            Order::modelClass(),
            'id',
            'code',
            'order_id',
            'currency_code'
        );
    }

    /**
     * Get the unit price excluding tax before coupon and loyalty discounts.
     *
     * Matches cart `unitPriceWithoutCoupon`: after catalog discounts, before coupon
     * and before loyalty redemption (which is stored on line totals but shown as a
     * separate order-level row).
     */
    protected function unitPriceWithoutCoupon(): Attribute
    {
        return Attribute::make(
            get: fn () => new PriceDataType(
                (int) ($this->lineAmountWithoutCoupon() / $this->quantity),
                $this->order->currency,
            ),
        );
    }

    /**
     * Get the line amount excluding tax before coupon and loyalty discounts (minor units, unrounded).
     *
     * Base of `unit_price_without_coupon`. Kept unrounded so a pack price can be
     * derived from it without multiplying a truncated per-piece price back up.
     */
    protected function lineAmountWithoutCoupon(): float
    {
        $breakdown = $this->order->discount_breakdown->whereNotNull('discount.coupon')->first();

        $taxTotal = 0;

        if (! config('lunar.pricing.stored_inclusive_of_tax', false)) {
            $taxTotal = $this->tax_total->value;
        }

        // Loyalty is folded into line totals at placement; add this line's
        // share back so storefront prices match the checkout summary.
        $net = ($this->total->value - $taxTotal) + $this->loyaltyDiscountAmount();

        if (! $breakdown) {
            return $net;
        }

        // Fixed-value coupons have no percentage to reverse, so instead add this
        // line's recorded coupon amount back onto the net line total. Lines the
        // coupon didn't touch (no matching breakdown line) get 0.
        if ($breakdown->discount->data->fixed_value ?? false) {
            $breakdownLine = $breakdown->lines->first(fn ($lineData) => $lineData->line?->id === $this->id);

            $couponAmount = $breakdownLine ? ($breakdownLine->amount?->value ?? 0) : 0;

            return $net + $couponAmount;
        }

        $percentage = $breakdown->discount->data->percentage;

        // We need to calculate the original price without the percentage discount applied.
        return $net / (1 - ($percentage / 100));
    }

    /**
     * Loyalty discount attributed to this line (ex-tax minor units).
     *
     * Loyalty is not recorded in `discount_breakdown`; it is the residual of
     * `discount_total` after every breakdown amount for this line.
     */
    protected function loyaltyDiscountAmount(): int
    {
        $orderLoyalty = (int) ($this->order->meta['loyalty_discount_minor'] ?? 0);

        if ($orderLoyalty <= 0) {
            return 0;
        }

        $attributed = $this->order->discount_breakdown
            ->flatMap(fn ($breakdown) => $breakdown->lines)
            ->filter(fn ($lineData) => $lineData->line?->id === $this->id)
            ->sum(fn ($lineData) => $lineData->amount?->value ?? 0);

        return max(0, $this->discount_total->value - $attributed);
    }

    /**
     * Get the unit price including tax before coupon discount.
     */
    protected function unitPriceWithoutCouponIncTax(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (config('lunar.pricing.stored_inclusive_of_tax', false)) {
                    return $this->unit_price_without_coupon;
                }

                $unitPriceExcTax = $this->unit_price_without_coupon->value;
                $unitPriceIncTax = $unitPriceExcTax * (1 + $this->tax_rate);

                return new PriceDataType((int) $unitPriceIncTax, $this->order->currency);
            },
        );
    }

    /**
     * Get the price (subtotal) excluding tax before coupon discount.
     */
    protected function priceWithoutCoupon(): Attribute
    {
        return Attribute::make(
            get: function () {
                $priceExcTax = $this->unit_price_without_coupon->value * $this->quantity;

                return new PriceDataType((int) $priceExcTax, $this->order->currency);
            },
        );
    }

    /**
     * Get the unit price including tax before coupon discount.
     */
    protected function priceWithoutCouponIncTax(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (config('lunar.pricing.stored_inclusive_of_tax', false)) {
                    return $this->price_without_coupon;
                }

                $priceIncTax = $this->price_without_coupon->value * (1 + $this->tax_rate);

                return new PriceDataType((int) $priceIncTax, $this->order->currency);
            },
        );
    }

    protected function taxRate(): Attribute
    {
        return Attribute::make(
            get: function () {
                return $this->tax_breakdown?->amounts?->first()?->percentage / 100 ?? 0;
            }
        );
    }

    /**
     * Whether the line is a complimentary / BXGY gift line.
     */
    public function isComplimentary(): bool
    {
        $netUnit = (int) (($this->total->value - $this->tax_total->value) / max(1, (int) $this->quantity));

        return filled(data_get($this->meta, 'added_by_discount')) || $netUnit <= 0;
    }

    /**
     * Unit price for invoicing (zero when complimentary).
     */
    public function invoiceUnitPrice(): PriceDataType
    {
        if ($this->isComplimentary()) {
            return new PriceDataType(0, $this->unit_price->currency, $this->unit_price->unitQty);
        }

        return $this->unit_price_without_coupon;
    }

    /**
     * Number of pieces in one priced pack (the variant's `unit_quantity` at order time).
     */
    public function packSize(): int
    {
        return max(1, (int) $this->unit_quantity);
    }

    /**
     * Whether the line can be invoiced as whole packs instead of pieces.
     *
     * True for pack-priced lines (`unit_quantity` > 1) whose piece quantity is a
     * whole number of packs. Every other line is invoiced per piece.
     */
    public function isInvoicedInPacks(): bool
    {
        $packSize = $this->packSize();

        return $packSize > 1
            && $this->quantity > 0
            && $this->quantity % $packSize === 0;
    }

    /**
     * Number of whole packs on the line (pieces ÷ pack size).
     */
    public function invoicePackQuantity(): int
    {
        return intdiv(max(0, (int) $this->quantity), $this->packSize());
    }

    /**
     * Pack price for invoicing (zero when complimentary).
     *
     * Divides the unrounded line amount by the pack count, so packs × pack price
     * equals the line amount even when the per-piece price does not divide evenly.
     */
    public function invoicePackPrice(): PriceDataType
    {
        if ($this->isComplimentary()) {
            return new PriceDataType(0, $this->unit_price->currency);
        }

        $packs = max(1, $this->invoicePackQuantity());

        return new PriceDataType(
            (int) round($this->lineAmountWithoutCoupon() / $packs),
            $this->order->currency,
        );
    }
}
