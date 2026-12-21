<?php

namespace Lunar\Admin\Support\AiAssistant\Tools\CreateCollections;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Lunar\Admin\Support\AiAssistant\ReferenceResolver;
use Lunar\Models\Attribute;

/**
 * The plain-text summary of a collection draft that the staff member approves in the chat,
 * in the app locale.
 */
final class CollectionSummary
{
    public function __construct(
        private readonly ReferenceResolver $references,
    ) {}

    /**
     * The placement and storefront settings (defaults marked), then every new collection in
     * tree order with its texts in every language, then the notes.
     */
    public function render(CollectionDraft $draft): string
    {
        $sections = [
            $this->settingLines($draft),
            collect($draft->collections)->flatMap(fn (NewCollection $collection): array => $this->collectionLines($draft, $collection))->all(),
            collect($draft->notes)->map(fn (string $note): string => $this->text('note').': '.$note)->all(),
        ];

        return collect($sections)
            ->reject(fn (array $lines): bool => $lines === [])
            ->map(fn (array $lines): string => implode("\n", $lines))
            ->implode("\n\n");
    }

    /**
     * The parent or collection group, and the storefront settings: the availability period
     * only for visible collections, because hidden ones are in no channel.
     *
     * @return array<int, string>
     */
    private function settingLines(CollectionDraft $draft): array
    {
        $visibilityIsDefault = $draft->isDefault('visible');

        return [
            $draft->parent !== null
                ? $this->line($this->text('parent'), $this->references->label($draft->parent))
                : $this->line(__('lunarpanel::collectiongroup.label'), $this->references->label($draft->group), $draft->isDefault('collection_group')),
            $this->line($this->text('visibility'), $this->text($draft->visible ? 'visible' : 'hidden'), $visibilityIsDefault),
            $this->line(__('lunarpanel::channel.plural_label'), $this->records($draft->channels), $visibilityIsDefault),
            $this->line(__('lunarpanel::customergroup.plural_label'), $this->records($draft->customerGroups), $visibilityIsDefault),
            ...($draft->visible ? [
                $this->line(__('lunarpanel::relationmanagers.customer_groups.form.starts_at.label'), $this->date($draft->startsAt) ?? $this->text('when_created'), $draft->isDefault('starts_at')),
                $this->line(__('lunarpanel::relationmanagers.customer_groups.form.ends_at.label'), $this->date($draft->endsAt) ?? $this->text('no_end'), $draft->isDefault('ends_at')),
            ] : []),
            $this->line(
                __('lunarpanel::relationmanagers.customer_groups.form.display_in_header.label'),
                __($draft->displayInHeader ? 'lunarpanel::global.yes' : 'lunarpanel::global.no'),
                $draft->isDefault('display_in_header'),
            ),
        ];
    }

    /**
     * A heading with the number and the default language's name, then one indented line per
     * language for the name and for each given attribute, in the edit page's order.
     *
     * @return array<int, string>
     */
    private function collectionLines(CollectionDraft $draft, NewCollection $collection): array
    {
        $lines = [$collection->number.' '.collect($collection->names)->first()];

        foreach ($collection->names as $code => $name) {
            $lines[] = '  '.$this->line($this->text('name')." ({$code})", $name);
        }

        foreach ($draft->textAttributes as $handle => $attribute) {
            foreach ($collection->attributes[$handle] ?? [] as $code => $text) {
                $lines[] = $this->indented('  '.$this->attributeLabel($draft, $attribute)." ({$code})", $text);
            }
        }

        return $lines;
    }

    /**
     * The attribute's admin name in the app locale, after its group's name when the group is
     * not the name attribute's, as the edit page shows it in its own section.
     */
    private function attributeLabel(CollectionDraft $draft, Attribute $attribute): string
    {
        $nameGroupId = $draft->textAttributes->get('name')?->attribute_group_id;

        if ($attribute->attributeGroup === null || (int) $attribute->attribute_group_id === (int) $nameGroupId) {
            return $attribute->translate('name');
        }

        return $attribute->attributeGroup->translate('name').' › '.$attribute->translate('name');
    }

    /**
     * One "Label: value" line, marked when the value is a default.
     */
    private function line(string $label, string $value, bool $isDefault = false): string
    {
        return "{$label}: {$value}".($isDefault ? ' ('.$this->text('default').')' : '');
    }

    /**
     * "Label: value", or the label followed by the indented lines of a multi-line value.
     */
    private function indented(string $label, string $value): string
    {
        if (! str_contains($value, "\n")) {
            return "{$label}: {$value}";
        }

        $lines = collect(explode("\n", $value))->map(fn (string $line): string => rtrim('    '.$line))->implode("\n");

        return "{$label}:\n{$lines}";
    }

    /**
     * A date with its timezone, e.g. "2026-12-19 00:00:00 CET".
     */
    private function date(?CarbonImmutable $date): ?string
    {
        return $date?->format('Y-m-d H:i:s T');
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
     * A summary text of the create_collections tool.
     */
    private function text(string $key): string
    {
        return __("lunarpanel::collection.ai_tool.summary.{$key}");
    }
}
