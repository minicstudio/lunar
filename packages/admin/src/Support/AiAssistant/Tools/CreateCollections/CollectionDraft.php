<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateCollections;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Lunar\Models\Attribute;
use Lunar\Models\Contracts\Channel;
use Lunar\Models\Contracts\Collection as CollectionContract;
use Lunar\Models\Contracts\CollectionGroup;
use Lunar\Models\Contracts\CustomerGroup;

final readonly class CollectionDraft
{
    /**
     * @param  CollectionContract|null  $parent  The existing collection the top-level new collections go under; null for root collections.
     * @param  CollectionGroup  $group  The collection group of every new collection: the parent's group when there is a parent.
     * @param  bool  $visible  Whether the new collections are enabled in the default channels; otherwise disabled in every channel.
     * @param  bool  $displayInHeader  Whether they have Display in header on for every customer group.
     * @param  CarbonImmutable|null  $startsAt  When they become available in their channels and customer groups; null means "when created".
     * @param  CarbonImmutable|null  $endsAt  When they stop being available; null means no end.
     * @param  Collection<int, Channel>  $channels  The channels the new collections are enabled in.
     * @param  Collection<int, CustomerGroup>  $customerGroups  The customer groups they are enabled and visible for.
     * @param  array<int, NewCollection>  $collections  In tree order: each one after its parent, siblings by number.
     * @param  array<int, string>  $notes  Existing collections the staff member should know about, in the app locale.
     * @param  array<int, string>  $defaults  The settings filled in by default (collection_group, visible, display_in_header, starts_at, ends_at).
     * @param  Collection<string, Attribute>  $textAttributes  The shop's translatable text collection attributes with their groups, keyed by handle in the edit page's order, the name included: they label the attribute texts.
     */
    public function __construct(
        public ?CollectionContract $parent,
        public CollectionGroup $group,
        public bool $visible,
        public bool $displayInHeader,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public Collection $channels,
        public Collection $customerGroups,
        public array $collections,
        public array $notes,
        public array $defaults,
        public Collection $textAttributes,
    ) {}

    /**
     * Whether the setting was filled in by default rather than given in the request.
     */
    public function isDefault(string $setting): bool
    {
        return in_array($setting, $this->defaults, true);
    }
}
