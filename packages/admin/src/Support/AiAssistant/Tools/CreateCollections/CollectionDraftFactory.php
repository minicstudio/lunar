<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateCollections;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Lunar\Admin\Support\AiAssistant\Concerns\ReadsToolArguments;
use Lunar\Admin\Support\AiAssistant\InvalidToolRequest;
use Lunar\Admin\Support\AiAssistant\ReferenceResolver;
use Lunar\Admin\Support\AiAssistant\TranslatedTexts;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Contracts\Collection as CollectionContract;
use Lunar\Models\Contracts\CollectionGroup as CollectionGroupContract;
use Lunar\Models\CustomerGroup;

/**
 * Validates the arguments of create_collections and builds its draft. Every problem is
 * collected, so one refusal names all of them.
 */
final class CollectionDraftFactory
{
    use ReadsToolArguments;

    /**
     * The most collections one request creates.
     */
    public const MAX_COLLECTIONS = 50;

    /**
     * The most collections one request creates when it fills attributes, so its summary stays readable.
     */
    public const MAX_COLLECTIONS_WITH_ATTRIBUTES = 10;

    /**
     * The longest name, in characters, of one language.
     */
    public const MAX_NAME_LENGTH = 255;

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

    /**
     * The shop's translatable text collection attributes, read for the request being validated.
     *
     * @var SupportCollection<string, Attribute>
     */
    private SupportCollection $attributes;

    public function __construct(
        private readonly TranslatedTexts $texts,
        private readonly ReferenceResolver $references,
    ) {}

    /**
     * Validates the arguments and returns the collections they describe.
     *
     * @param  array<string, mixed>  $params  The arguments the assistant passed to create_collections.
     *
     * @throws InvalidCollectionRequest Listing every problem when the arguments are missing, invalid or ambiguous.
     */
    public function make(array $params): CollectionDraft
    {
        $this->problems = [];
        $this->defaults = [];
        $this->attributes = $this->textAttributes();

        $collections = $this->collections($params);
        [$parent, $group] = $this->placement($params);
        $visible = $this->switch($params, 'visible');
        $displayInHeader = $this->switch($params, 'display_in_header');
        [$startsAt, $endsAt] = $this->period($params, $visible);

        if ($this->problems !== []) {
            throw new InvalidCollectionRequest($this->problems);
        }

        return new CollectionDraft(
            parent: $parent,
            group: $group,
            visible: $visible,
            displayInHeader: $displayInHeader,
            startsAt: $startsAt,
            endsAt: $endsAt,
            channels: $visible ? $this->defaultRecords(Channel::modelClass()) : collect(),
            customerGroups: $this->defaultRecords(CustomerGroup::modelClass()),
            collections: $collections,
            notes: $this->notes($collections, $parent, $group),
            defaults: $this->defaults,
            textAttributes: $this->attributes,
        );
    }

    /**
     * The shop's collection attributes of type TranslatedText with their groups, keyed by handle
     * in the edit page's order: by attribute group position, then attribute position.
     *
     * @return SupportCollection<string, Attribute>
     */
    public function textAttributes(): SupportCollection
    {
        return Attribute::modelClass()::query()
            ->where('attribute_type', Collection::morphName())
            ->where('type', TranslatedText::class)
            ->with('attributeGroup')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->sortBy(fn (Attribute $attribute): int => (int) $attribute->attributeGroup?->position)
            ->keyBy('handle');
    }

    /**
     * Whether the admin edits the attribute with a rich text editor, so the tool takes Markdown for it.
     */
    public function isRichText(Attribute $attribute): bool
    {
        return (bool) $attribute->configuration?->get('richtext') || (bool) $attribute->configuration?->get('disable_richtext_toolbar');
    }

    /**
     * The new collections from the numbered names and attributes, in tree order.
     *
     * @param  array<string, mixed>  $params
     * @return array<int, NewCollection>
     */
    private function collections(array $params): array
    {
        $nameAttribute = $this->attributes->get('name');

        if ($nameAttribute === null) {
            $this->problems[] = "The shop's collection name attribute is not a translatable text, so this tool cannot create collections in this shop: tell the user to create them in the admin.";
        }

        if (! $this->given($params, 'names')) {
            $this->problems[] = "names is missing: give each new collection's name as number:code=text in every shop language ({$this->texts->describe()}), or ask the user what the collections should be called.";

            return [];
        }

        $names = [];

        foreach ($this->numbered($params, 'names') as $number => $entries) {
            $names[$number] = $this->translated("names[{$number}]", $entries, self::MAX_NAME_LENGTH);

            if ($nameAttribute !== null) {
                $this->checkRules((string) $number, $nameAttribute, $names[$number]);
            }
        }

        [$texts, $values] = $this->attributeTexts($params, $names);

        $numbers = array_map(strval(...), array_keys($names));

        $this->checkCount($numbers, $this->given($params, 'attributes'));
        $this->checkParents($numbers);
        $this->checkSiblingNames($names);

        usort($numbers, $this->compareNumbers(...));

        return array_map(fn (string $number): NewCollection => new NewCollection(
            number: $number,
            parentNumber: $this->parentNumber($number),
            names: $names[$number],
            attributes: $texts[$number] ?? [],
            attributeValues: $values[$number] ?? [],
        ), $numbers);
    }

    /**
     * Each new collection's attribute texts, as given and as stored, in the edit page's order.
     * Numbers that are not in names, missing languages, required attributes left out and texts
     * that break their attribute's validation rules are problems.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, array<string, string>>  $names  Number => language code => name.
     * @return array{0: array<string, array<string, array<string, string>>>, 1: array<string, array<string, array<string, string>>>} Number => handle => language code => the text as given, and the value to store.
     */
    private function attributeTexts(array $params, array $names): array
    {
        $given = [];

        foreach ($this->attributeEntries($params) as $number => $handles) {
            if (! array_key_exists($number, $names)) {
                $this->problems[] = "attributes: there is no collection {$number} in names. Give attributes only for a collection numbered in names.";

                continue;
            }

            foreach ($handles as $handle => $entries) {
                $given[$number][$handle] = $this->translated("attributes[{$number}][{$handle}]", $entries);
            }
        }

        $texts = [];
        $values = [];

        foreach (array_map(strval(...), array_keys($names)) as $number) {
            $missing = [];

            foreach ($this->fillableAttributes() as $handle => $attribute) {
                if (! array_key_exists($handle, $given[$number] ?? [])) {
                    if ($attribute->required) {
                        $missing[] = $handle;
                    }

                    continue;
                }

                if ($given[$number][$handle] === []) {
                    continue;
                }

                $texts[$number][$handle] = $given[$number][$handle];
                $values[$number][$handle] = $this->isRichText($attribute) ? $this->texts->html($given[$number][$handle]) : $given[$number][$handle];

                $this->checkRules($number, $attribute, $values[$number][$handle]);
            }

            if ($missing !== []) {
                $this->problems[] = 'Collection '.$number.' has no '.implode(', ', $missing).', which the shop requires for every collection: write '.(count($missing) === 1 ? 'it' : 'them')." yourself in every shop language ({$this->texts->describe()}), worded from the collection's name and what the user asked for and within the limits in the tool description, then call the tool again.";
            }
        }

        return [$texts, $values];
    }

    /**
     * The `number:handle:code=text` entries of attributes, grouped by number and handle. A
     * malformed entry, and a handle that is not a text attribute the tool fills, are problems.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, array<string, array<int, string>>> Number => handle => its code=text entries.
     */
    private function attributeEntries(array $params): array
    {
        $grouped = [];
        $refused = [];

        foreach ($this->strings($params, 'attributes') as $entry) {
            $parts = explode(':', $entry, 3);
            $number = $this->treeNumber($parts[0]);
            $handle = trim($parts[1] ?? '');

            if (count($parts) < 3 || $number === null || $handle === '') {
                $example = $this->fillableAttributes()->keys()->first() ?? 'description';
                $this->problems[] = "attributes: \"{$entry}\" must be number:handle:code=text, such as \"1:{$example}:{$this->defaultCode()}=...\", where the number is the collection's number in names.";

                continue;
            }

            if (! $this->fillableAttributes()->has($handle)) {
                if (! in_array($handle, $refused, true)) {
                    $this->problems[] = $this->unfillable($handle);
                    $refused[] = $handle;
                }

                continue;
            }

            $grouped[$number][$handle][] = $parts[2];
        }

        return $grouped;
    }

    /**
     * Why the tool does not fill the attribute, with the attributes it fills.
     */
    private function unfillable(string $handle): string
    {
        $fillable = $this->fillableAttributes()->keys()->implode(', ') ?: 'none';

        if ($handle === 'name') {
            return "attributes: give the name in names, not in attributes. The attributes this tool fills are: {$fillable}.";
        }

        $exists = Attribute::modelClass()::query()
            ->where('attribute_type', Collection::morphName())
            ->where('handle', $handle)
            ->exists();

        return $exists
            ? "attributes: \"{$handle}\" is not a translatable text attribute, and this tool fills only text attributes: {$fillable}. Leave it out and tell the user it is set in the admin."
            : "attributes: the shop's collections have no \"{$handle}\" attribute. Leave it out and tell the user; the attributes this tool fills are: {$fillable}.";
    }

    /**
     * The text attributes the tool fills by handle: every one but the name, which names gives.
     *
     * @return SupportCollection<string, Attribute>
     */
    private function fillableAttributes(): SupportCollection
    {
        return $this->attributes->except('name');
    }

    /**
     * Checks each language's value on its own against the attribute's validation rules, as the
     * edit page means them: string sizes count characters. A size problem gives the text's
     * length and the limit, so the assistant can rewrite it precisely.
     *
     * @param  array<string, string>  $values  Language code => the value to store.
     */
    private function checkRules(string $number, Attribute $attribute, array $values): void
    {
        $rules = trim((string) $attribute->validation_rules);

        if ($rules === '') {
            return;
        }

        foreach ($values as $code => $value) {
            $validator = Validator::make(['text' => $value], ['text' => $rules], [], ['text' => $attribute->handle]);

            if ($validator->fails()) {
                $this->problems[] = "Collection {$number}, {$attribute->handle} ({$code}): ".$this->ruleProblem($validator, $value);
            }
        }
    }

    /**
     * A failed size rule as the text's length and the limit, or else the validator's messages.
     */
    private function ruleProblem(ValidatorContract $validator, string $value): string
    {
        $failed = $validator->failed()['text'] ?? [];

        $limit = match (true) {
            isset($failed['Between']) => "{$failed['Between'][0]}–{$failed['Between'][1]} allowed",
            isset($failed['Size']) => "exactly {$failed['Size'][0]} required",
            isset($failed['Max']) => "at most {$failed['Max'][0]} allowed",
            isset($failed['Min']) => "at least {$failed['Min'][0]} required",
            default => null,
        };

        if ($limit === null) {
            return implode(' ', $validator->errors()->get('text')).' Rewrite it so it passes.';
        }

        return mb_strlen($value)." characters, {$limit}. Rewrite it within the limit.";
    }

    /**
     * At most 50 collections at once, or 10 when the request fills attributes.
     *
     * @param  array<int, string>  $numbers
     */
    private function checkCount(array $numbers, bool $fillsAttributes): void
    {
        $max = $fillsAttributes ? self::MAX_COLLECTIONS_WITH_ATTRIBUTES : self::MAX_COLLECTIONS;

        if (count($numbers) > $max) {
            $this->problems[] = "At most {$max} collections can be created at once".($fillsAttributes ? ' when attributes are filled' : '').', and this request has '.count($numbers).': ask the user which ones to create first.';
        }
    }

    /**
     * The `number:code=text` entries of a parameter, grouped by number. A malformed entry is a problem.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, array<int, string>> Number => its code=text entries.
     */
    private function numbered(array $params, string $key): array
    {
        $numbered = [];

        foreach ($this->strings($params, $key) as $entry) {
            [$given, $text] = array_pad(explode(':', $entry, 2), 2, null);
            $number = $this->treeNumber($given);

            if ($text === null || $number === null) {
                $this->problems[] = "{$key}: \"{$entry}\" must be number:code=text, such as \"1.1:{$this->defaultCode()}=...\", where the number is the collection's place in the tree.";

                continue;
            }

            $numbered[$number][] = $text;
        }

        return $numbered;
    }

    /**
     * A collection's number in the tree, normalised ("01.2" is "1.2"); null when it is not one.
     */
    private function treeNumber(string $number): ?string
    {
        $number = trim($number);

        if (preg_match('/^\d+(\.\d+)*$/', $number) !== 1) {
            return null;
        }

        return implode('.', array_map(intval(...), explode('.', $number)));
    }

    /**
     * One collection's text in every shop language.
     *
     * @param  array<int, string>  $entries  Its code=text entries.
     * @return array<string, string> Language code => text; empty when invalid.
     */
    private function translated(string $key, array $entries, ?int $maxLength = null): array
    {
        try {
            return $this->texts->parse($key, $entries, required: true, maxLength: $maxLength);
        } catch (InvalidToolRequest $invalid) {
            array_push($this->problems, ...$invalid->problems);

            return [];
        }
    }

    /**
     * Every subcollection's parent number must be one of the new collections.
     *
     * @param  array<int, string>  $numbers
     */
    private function checkParents(array $numbers): void
    {
        foreach ($numbers as $number) {
            $parentNumber = $this->parentNumber($number);

            if ($parentNumber !== null && ! in_array($parentNumber, $numbers, true)) {
                $this->problems[] = "Collection {$number} has no parent {$parentNumber} in the request. Number each subcollection under a new collection of names (1.1 goes under 1); to add collections under an existing collection, name it in parent and number the new ones 1, 2, ...";
            }
        }
    }

    /**
     * Two new collections with the same parent may not have the same name in a language,
     * ignoring case and repeated spaces.
     *
     * @param  array<string, array<string, string>>  $names  Number => language code => name.
     */
    private function checkSiblingNames(array $names): void
    {
        $siblings = collect($names)->keys()->map(strval(...))->groupBy(fn (string $number): string => $this->parentNumber($number) ?? '');

        foreach ($siblings as $numbers) {
            $taken = [];

            foreach ($numbers->sort($this->compareNumbers(...)) as $number) {
                foreach ($names[$number] as $code => $name) {
                    $earlier = $taken[$code][$this->normalized($name)] ?? null;

                    if ($earlier !== null) {
                        $this->problems[] = "Collections {$earlier} and {$number} have the same name \"{$name}\" ({$code}) under the same parent: ask the user whether they are one collection, or what the other one is called.";

                        break;
                    }

                    $taken[$code][$this->normalized($name)] = $number;
                }
            }
        }
    }

    /**
     * The existing parent and its group, or the group of new root collections: the one named,
     * or the shop's only group by default.
     *
     * @param  array<string, mixed>  $params
     * @return array{0: CollectionContract|null, 1: CollectionGroupContract|null}
     */
    private function placement(array $params): array
    {
        $parentReference = $this->text($params, 'parent');
        $groupReference = $this->text($params, 'collection_group');

        /** @var CollectionContract|null $parent */
        $parent = $parentReference === null ? null : $this->resolve(ReferenceResolver::COLLECTION, $parentReference);
        /** @var CollectionGroupContract|null $group */
        $group = $groupReference === null ? null : $this->resolve(ReferenceResolver::COLLECTION_GROUP, $groupReference);

        if ($parentReference === null) {
            return [null, $groupReference === null ? $this->onlyGroup() : $group];
        }

        if ($parent !== null && $group !== null && (int) $group->getKey() !== (int) $parent->collection_group_id) {
            $this->problems[] = "The new collections go into the collection group of their parent {$this->references->label($parent)}, which is {$this->references->label($parent->group)}, not {$this->references->label($group)}: leave collection_group out, or ask the user which parent or group they mean.";
        }

        return [$parent, $parent?->group];
    }

    /**
     * The shop's only collection group, used by default; a problem when it has none or several.
     */
    private function onlyGroup(): ?CollectionGroupContract
    {
        $groups = CollectionGroup::modelClass()::query()->orderBy('id')->get();

        if ($groups->isEmpty()) {
            $this->problems[] = 'The shop has no collection group: tell the user to create a collection group in the admin first.';

            return null;
        }

        if ($groups->count() > 1) {
            $listed = $groups->map(fn (Model $group): string => $this->references->label($group))->implode(', ');
            $this->problems[] = "The shop has several collection groups: {$listed}. Ask the user which one the new collections go into, then pass it in collection_group.";

            return null;
        }

        $this->defaults[] = 'collection_group';

        return $groups->first();
    }

    /**
     * A storefront switch that is on unless the request turns it off.
     *
     * @param  array<string, mixed>  $params
     */
    private function switch(array $params, string $key): bool
    {
        $value = $this->boolean($params, $key);

        if ($value === null) {
            $this->defaults[] = $key;
        }

        return $value ?? true;
    }

    /**
     * When the new collections become available and stop being available; null means "when
     * created" and "no end". An end must be after the start and still to come. Hidden
     * collections are in no channel, so they take no dates.
     *
     * @param  array<string, mixed>  $params
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function period(array $params, bool $visible): array
    {
        $startsAt = $this->date($params, 'starts_at', endOfDay: false);
        $endsAt = $this->date($params, 'ends_at', endOfDay: true);
        $given = array_values(array_filter(['starts_at', 'ends_at'], fn (string $key): bool => $this->given($params, $key)));

        array_push($this->defaults, ...array_diff(['starts_at', 'ends_at'], $given));

        if (! $visible && $given !== []) {
            $this->problems[] = implode(' and ', $given).' cannot be given with visible false: hidden collections are in no channel, so they have no availability dates. Ask the user whether the collections should be hidden, or available from the date they gave.';
        }

        if ($endsAt === null) {
            return [$startsAt, $endsAt];
        }

        if ($endsAt->lessThanOrEqualTo($startsAt ?? CarbonImmutable::now())) {
            $start = $startsAt?->format('Y-m-d H:i') ?? 'now, when they are created';
            $this->problems[] = "The end ({$endsAt->format('Y-m-d H:i')}) must be after the start ({$start}).";
        } elseif ($endsAt->lessThanOrEqualTo(CarbonImmutable::now())) {
            $this->problems[] = "The end ({$endsAt->format('Y-m-d H:i')}) has already passed: ask the user for a later end.";
        }

        return [$startsAt, $endsAt];
    }

    /**
     * The default channels or customer groups, which Lunar enables for a new collection.
     *
     * @param  class-string<Model>  $modelClass
     * @return SupportCollection<int, Model>
     */
    private function defaultRecords(string $modelClass): SupportCollection
    {
        return $modelClass::query()->where('default', true)->orderBy('id')->get();
    }

    /**
     * A note for each existing collection under the same parent, or at the root of the same
     * group, that has the name of a new top-level collection in a language.
     *
     * @param  array<int, NewCollection>  $collections
     * @return array<int, string>
     */
    private function notes(array $collections, ?CollectionContract $parent, CollectionGroupContract $group): array
    {
        $existing = ($parent !== null ? $parent->children() : $group->collections()->whereIsRoot())
            ->with(['group', 'ancestors'])
            ->defaultOrder()
            ->get();

        $notes = [];

        foreach ($collections as $collection) {
            if ($collection->parentNumber !== null) {
                continue;
            }

            $names = array_map($this->normalized(...), array_values($collection->names));

            foreach ($existing as $sibling) {
                if (array_intersect($names, $this->existingNames($sibling)) !== []) {
                    $notes[] = __('lunarpanel::collection.ai_tool.notes.same_name', [
                        'collection' => $this->references->label($sibling),
                        'number' => $collection->number,
                    ]);
                }
            }
        }

        return $notes;
    }

    /**
     * An existing collection's names in every language, normalised for comparison.
     *
     * @return array<int, string>
     */
    private function existingNames(CollectionContract $collection): array
    {
        $value = $collection->attribute_data?->get('name')?->getValue();
        $values = is_iterable($value) ? collect($value)->map(fn (mixed $text): mixed => $text?->getValue()) : collect([$value]);

        return $values
            ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
            ->map(fn (string $name): string => $this->normalized($name))
            ->values()
            ->all();
    }

    /**
     * Resolves one reference, recording the problem when it matches no record or several.
     */
    private function resolve(string $kind, string $reference): ?Model
    {
        try {
            return $this->references->resolve($kind, $reference);
        } catch (InvalidToolRequest $unresolved) {
            array_push($this->problems, ...$unresolved->problems);

            return null;
        }
    }

    /**
     * The number of the collection a number is under, e.g. "1" for "1.2"; null for a top-level one.
     */
    private function parentNumber(string $number): ?string
    {
        $position = strrpos($number, '.');

        return $position === false ? null : substr($number, 0, $position);
    }

    /**
     * Orders numbers as an outline: a collection before its subcollections, siblings by number.
     */
    private function compareNumbers(string $left, string $right): int
    {
        $rightSegments = explode('.', $right);

        foreach (explode('.', $left) as $index => $segment) {
            if (! isset($rightSegments[$index])) {
                return 1;
            }

            if ((int) $segment !== (int) $rightSegments[$index]) {
                return (int) $segment <=> (int) $rightSegments[$index];
            }
        }

        return count(explode('.', $left)) <=> count($rightSegments);
    }

    /**
     * A name in lower case with single spaces, for comparison.
     */
    private function normalized(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    /**
     * The shop's default language code, for the examples in problems.
     */
    private function defaultCode(): string
    {
        return $this->texts->codes()[0] ?? 'en';
    }
}
