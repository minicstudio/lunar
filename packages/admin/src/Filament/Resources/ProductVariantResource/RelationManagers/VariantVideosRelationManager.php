<?php

namespace Lunar\Admin\Filament\Resources\ProductVariantResource\RelationManagers;

use Awcodes\Shout\Components\Shout;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Lunar\Admin\Support\RelationManagers\BaseRelationManager;
use Lunar\Admin\Support\RelationManagers\VideoMediaRelationManager;
use Lunar\Base\ProductMediaDefinitions;
use Lunar\Models\ProductVariant;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The variant Videos table: attach product videos to the variant, detach and reorder them.
 */
class VariantVideosRelationManager extends BaseRelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'videos';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('lunarpanel::relationmanagers.videos.title');
    }

    public function getDefaultTable(Table $table): Table
    {
        return $table
            ->heading(__('lunarpanel::relationmanagers.videos.title'))
            ->description(__('lunarpanel::relationmanagers.videos.variant_description'))
            ->recordTitleAttribute('name')
            ->columns([
                VideoMediaRelationManager::posterColumn(),
                TextColumn::make('file_name')
                    ->limit(30)
                    ->label(__('lunarpanel::relationmanagers.videos.table.file.label')),
                TextColumn::make('custom_properties.name')
                    ->label(__('lunarpanel::relationmanagers.videos.table.name.label')),
            ])
            ->headerActions([
                CreateAction::make('attach')
                    ->label(__('lunarpanel::relationmanagers.videos.actions.attach.label'))
                    ->modalHeading(__('lunarpanel::relationmanagers.videos.actions.attach.label'))
                    ->modalWidth(Width::Medium)
                    ->schema([
                        Shout::make('no_videos_available')
                            ->content(__('lunarpanel::relationmanagers.videos.all_videos_attached'))
                            ->visible(fn (): bool => $this->getAttachableVideos()->isEmpty()),
                        Select::make('media_id')
                            ->label(__('lunarpanel::relationmanagers.videos.table.file.label'))
                            ->options(fn (): array => $this->getAttachableVideos()
                                ->mapWithKeys(fn (Media $video): array => [$video->getKey() => $this->getVideoOptionLabel($video)])
                                ->all())
                            ->disabled(fn (): bool => $this->getAttachableVideos()->isEmpty())
                            ->native(false)
                            ->allowHtml()
                            ->required(),
                    ])
                    ->using(function (array $data): Model {
                        /** @var ProductVariant $variant */
                        $variant = $this->getOwnerRecord();
                        $lastPosition = $variant->videos()->get()->max('pivot.position');

                        $variant->videos()->attach([
                            $data['media_id'] => [
                                'position' => $lastPosition === null ? 0 : $lastPosition + 1,
                                'primary' => false,
                            ],
                        ]);

                        return $variant;
                    }),
            ])
            ->recordActions([
                Action::make('detach')
                    ->label(__('lunarpanel::relationmanagers.videos.actions.detach.label'))
                    ->action(fn (Media $record) => $this->getOwnerRecord()->videos()->detach($record)),
            ])
            ->reorderRecordsTriggerAction(
                fn (Action $action) => $action->button(),
            )
            ->reorderable('position', true);
    }

    /**
     * The product's videos not yet attached to the variant, in product video order.
     *
     * @return Collection<int, Media>
     */
    protected function getAttachableVideos(): Collection
    {
        /** @var ProductVariant $variant */
        $variant = $this->getOwnerRecord();

        return $variant->product->videos()
            ->whereNotIn('id', $variant->videos()->allRelatedIds())
            ->orderBy('order_column')
            ->get();
    }

    /**
     * The attach option label: the poster thumbnail, when there is one, and the video's name.
     */
    protected function getVideoOptionLabel(Media $video): string
    {
        $name = e($video->getCustomProperty('name') ?: $video->name);

        if (! $video->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION)) {
            return $name;
        }

        $posterUrl = e($video->getUrl(ProductMediaDefinitions::POSTER_CONVERSION));

        return '<img src="'.$posterUrl.'" alt="" style="width: 75px; display: inline; margin-right: 10px">'.$name;
    }
}
