<?php

namespace Lunar\Admin\Filament\Resources\CollectionResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Lunar\Admin\Filament\Resources\CollectionGroupResource;
use Lunar\Admin\Filament\Resources\CollectionResource;
use Lunar\Admin\Support\Pages\BaseEditRecord;
use Lunar\Facades\DB;
use Lunar\Models\Collection;
use Lunar\Models\Contracts\Collection as CollectionContract;

class EditCollection extends BaseEditRecord
{
    protected static string $resource = CollectionResource::class;

    public static bool $formActionsAreSticky = true;

    public function getTitle(): string|Htmlable
    {
        return __('lunarpanel::collection.pages.edit.label');
    }

    /**
     * The AI badge for a collection the AI assistant created, before any subheading of the page.
     */
    public function getSubheading(): string|Htmlable|null
    {
        $subheading = parent::getSubheading();

        if (! $this->getRecord()->created_by_ai) {
            return $subheading;
        }

        $badge = Blade::render('<x-filament::badge :tooltip="$tooltip">{{ $label }}</x-filament::badge>', [
            'label' => __('lunarpanel::collection.ai_badge'),
            'tooltip' => __('lunarpanel::collection.ai_badge_tooltip'),
        ]);

        return new HtmlString($badge.e($subheading));
    }

    public static function getNavigationLabel(): string
    {
        return __('lunarpanel::collection.pages.edit.label');
    }

    public function getBreadcrumbs(): array
    {
        return static::getResource()::getCollectionBreadcrumbs(
            $this->getRecord()
        );
    }

    protected function getDefaultHeaderActions(): array
    {
        $record = $this->getRecord();

        $successUrl = CollectionGroupResource::getUrl('edit', [
            'record' => $record->group,
        ]);

        if ($record->parent) {
            $successUrl = CollectionResource::getUrl('edit', [
                'record' => $record->parent,
            ]);
        }

        return [
            DeleteAction::make('delete')->schema([
                Select::make('target_collection')
                    ->label(__('lunarpanel::collection.pages.edit.actions.delete.select'))
                    ->model(Collection::modelClass())
                    ->searchable()
                    ->getSearchResultsUsing(static function (Select $component, string $search) use ($record): array {
                        return get_search_builder(Collection::modelClass(), $search)
                            ->get()
                            ->reject(
                                fn ($result) => $result->isDescendantOf($record)
                            )
                            ->mapWithKeys(fn (CollectionContract $record): array => [$record->getKey() => $record->translateAttribute('name')])
                            ->all();
                    })->helperText(
                        __('lunarpanel::collection.pages.edit.actions.delete.helper_text')
                    )->hidden(
                        fn () => ! $record->children()->count()
                    ),
            ])->before(function (CollectionContract $collection, array $data) {

                $targetId = $data['target_collection'] ?? null;

                if ($targetId) {
                    $parent = Collection::find($targetId);

                    DB::beginTransaction();
                    foreach ($collection->children as $child) {
                        $child->prependToNode($parent)->save();
                    }
                    DB::commit();

                } else {
                    $collection->descendants()->delete();
                }
            })->successRedirectUrl($successUrl),
        ];
    }
}
