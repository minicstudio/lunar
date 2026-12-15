<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lunar\Admin\Events\ModelChannelsUpdated;
use Lunar\Models\Channel;
use Lunar\Models\Contracts\Brand as BrandContract;
use Lunar\Models\Contracts\Collection as CollectionContract;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;

final class DiscountCreator
{
    /**
     * Creates the discount with its availability, customers, limitations, exclusions,
     * conditions and rewards. ModelChannelsUpdated is dispatched once the outermost
     * transaction has committed.
     */
    public function create(DiscountDraft $draft): Discount
    {
        $discount = DB::transaction(function () use ($draft): Discount {
            /** @var Discount $discount */
            $discount = Discount::modelClass()::query()->create([
                'name' => $draft->name,
                'handle' => $draft->handle,
                'type' => $draft->type,
                'starts_at' => $draft->startsAt ?? now(),
                'ends_at' => $draft->endsAt,
                'priority' => $draft->priority,
                'stop' => $draft->stop,
                'coupon' => $draft->coupon,
                'max_uses' => $draft->maxUses,
                'max_uses_per_user' => $draft->maxUsesPerUser,
                'data' => $draft->data,
                'created_by_ai' => true,
            ]);

            $this->syncChannels($discount, $draft->channels);
            $this->syncCustomerGroups($discount, $draft->customerGroups);
            $discount->customers()->sync($this->keys($draft->customers));

            $this->attach($discount, $draft->limitations, 'limitation');
            $this->attach($discount, $draft->exclusions, 'exclusion');
            $this->attach($discount, $draft->conditions, 'condition');
            $this->attach($discount, $draft->rewards, 'reward');

            return $discount;
        });

        DB::afterCommit(fn () => ModelChannelsUpdated::dispatch($discount));

        return $discount;
    }

    /**
     * Enables the discount from now in the given channels, and disables it in every other
     * channel, as the admin availability page stores channel availability.
     *
     * @param  Collection<int, Model>  $channels
     */
    private function syncChannels(Discount $discount, Collection $channels): void
    {
        $enabledIds = $this->keys($channels);

        $discount->channels()->sync(
            Channel::modelClass()::query()->pluck('id')->mapWithKeys(fn (int|string $id): array => [$id => in_array($id, $enabledIds)
                ? ['enabled' => true, 'starts_at' => now(), 'ends_at' => null]
                : ['enabled' => false, 'starts_at' => null, 'ends_at' => null],
            ])->all()
        );
    }

    /**
     * Enables and shows the discount from now for the given customer groups, and disables
     * and hides it for every other group.
     *
     * @param  Collection<int, Model>  $customerGroups
     */
    private function syncCustomerGroups(Discount $discount, Collection $customerGroups): void
    {
        $enabledIds = $this->keys($customerGroups);

        $discount->customerGroups()->sync(
            CustomerGroup::modelClass()::query()->pluck('id')->mapWithKeys(function (int|string $id) use ($enabledIds): array {
                $enabled = in_array($id, $enabledIds);

                return [$id => ['enabled' => $enabled, 'visible' => $enabled, 'starts_at' => now(), 'ends_at' => null]];
            })->all()
        );
    }

    /**
     * Stores limitation, exclusion, condition or reward records: Advanced amount off collection
     * and brand limitations and exclusions in their typed pivots, everything else as discountables.
     *
     * @param  Collection<int, Model>  $records
     * @param  string  $type  limitation, exclusion, condition or reward.
     */
    private function attach(Discount $discount, Collection $records, string $type): void
    {
        $isLimitation = in_array($type, ['limitation', 'exclusion'], true);

        foreach ($records as $record) {
            if ($isLimitation && $record instanceof CollectionContract) {
                $discount->collections()->attach($record->getKey(), ['type' => $type]);

                continue;
            }

            if ($isLimitation && $record instanceof BrandContract) {
                $discount->brands()->attach($record->getKey(), ['type' => $type]);

                continue;
            }

            $discount->discountables()->create([
                'discountable_type' => $record->getMorphClass(),
                'discountable_id' => $record->getKey(),
                'type' => $type,
            ]);
        }
    }

    /**
     * The primary keys of the records.
     *
     * @param  Collection<int, Model>  $records
     * @return array<int, int|string>
     */
    private function keys(Collection $records): array
    {
        return $records->map(fn (Model $record): int|string => $record->getKey())->all();
    }
}
