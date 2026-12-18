<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateCollections;

use Illuminate\Support\Facades\DB;
use Lunar\Admin\Events\ModelChannelsUpdated;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CustomerGroup;

final class CollectionCreator
{
    /**
     * Creates the new collections as the admin collection tree creates them, each one under its
     * parent after the siblings before it, then applies the availability period and the
     * storefront switches.
     * ModelChannelsUpdated is dispatched for each one once the outermost transaction has
     * committed, so the storefront forgets its header menu after the commit.
     *
     * @return array<int, Collection> The created collections, in tree order.
     */
    public function create(CollectionDraft $draft): array
    {
        $created = DB::transaction(function () use ($draft): array {
            $created = [];

            foreach ($draft->collections as $new) {
                $collection = $this->createRoot($draft, $new);
                $parent = $new->parentNumber === null ? $draft->parent : $created[$new->parentNumber];

                $parent?->appendNode($collection);

                $this->applySwitches($draft, $collection);

                $created[$new->number] = $collection;
            }

            return array_values($created);
        });

        foreach ($created as $collection) {
            DB::afterCommit(fn () => ModelChannelsUpdated::dispatch($collection));
        }

        return $created;
    }

    /**
     * Saves the collection as a root of the group first, as the admin and the product import do,
     * so Lunar's creation hooks add its channels, customer groups and URLs. Its attribute data
     * holds the name and every given text attribute; other attributes stay unset, as in the admin.
     */
    private function createRoot(CollectionDraft $draft, NewCollection $new): Collection
    {
        $attributeData = ['name' => $this->translated($new->names)];

        foreach ($new->attributeValues as $handle => $values) {
            $attributeData[$handle] = $this->translated($values);
        }

        /** @var Collection $collection */
        $collection = new (Collection::modelClass())([
            'collection_group_id' => $draft->group->getKey(),
            'attribute_data' => $attributeData,
            'created_by_ai' => true,
        ]);

        $collection->save();

        return $collection;
    }

    /**
     * Sets the availability period on the channels and customer groups that show the collection
     * when a start or an end is given, disables it in every channel when it is created hidden,
     * and turns Display in header off for every customer group when it is kept out of the header.
     */
    private function applySwitches(CollectionDraft $draft, Collection $collection): void
    {
        if ($draft->visible && ($draft->startsAt !== null || $draft->endsAt !== null)) {
            $period = ['starts_at' => $draft->startsAt ?? now(), 'ends_at' => $draft->endsAt];

            $collection->channels()->updateExistingPivot($draft->channels->pluck('id')->all(), $period);
            $collection->customerGroups()->updateExistingPivot($draft->customerGroups->pluck('id')->all(), $period);
        }

        if (! $draft->visible) {
            $collection->channels()->sync(
                Channel::modelClass()::query()->pluck('id')
                    ->mapWithKeys(fn (int|string $id): array => [$id => ['enabled' => false, 'starts_at' => null, 'ends_at' => null]])
                    ->all()
            );
        }

        if (! $draft->displayInHeader) {
            $collection->customerGroups()->updateExistingPivot(
                CustomerGroup::modelClass()::query()->pluck('id')->all(),
                ['display_in_header' => false],
            );
        }
    }

    /**
     * A translated text of one Text per language, as the admin's translated text field stores it.
     *
     * @param  array<string, string>  $texts  Language code => text.
     */
    private function translated(array $texts): TranslatedText
    {
        return new TranslatedText(collect($texts)->map(fn (string $text): Text => new Text($text)));
    }
}
