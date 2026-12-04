<?php

namespace Lunar\Admin\Support\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lunar\Admin\Rules\SecureMediaUploadRule;
use Lunar\Admin\Rules\SecureVideoUploadRule;
use Lunar\Base\MediaFileName;
use Lunar\Base\MediaWebpConverter;
use Lunar\Base\ProductMediaDefinitions;
use Spatie\MediaLibrary\Conversions\ConversionCollection;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The product Videos table: upload, rename, reorder and delete videos, and give each an optional poster image.
 */
class VideoMediaRelationManager extends BaseRelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'media';

    public string $mediaCollection = 'default';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function getDefaultForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('custom_properties.name')
                    ->label(__('lunarpanel::relationmanagers.videos.form.name.label'))
                    ->helperText(__('lunarpanel::relationmanagers.videos.form.name.helper_text'))
                    ->maxLength(255),
                FileUpload::make('video')
                    ->label(__('lunarpanel::relationmanagers.videos.form.video.label'))
                    ->columnSpan(2)
                    ->hiddenOn('edit')
                    ->storeFiles(false)
                    ->required()
                    ->acceptedFileTypes(config('lunar.media.videos.accepted_file_types', []))
                    ->maxSize(config('lunar.media.videos.max_file_size'))
                    ->rules(['file', new SecureVideoUploadRule]),
                FileUpload::make('poster')
                    ->label(__('lunarpanel::relationmanagers.videos.form.poster.label'))
                    ->helperText(__('lunarpanel::relationmanagers.videos.form.poster.helper_text'))
                    ->columnSpan(2)
                    ->storeFiles(false)
                    ->acceptedFileTypes(config('lunar.media.accepted_file_types', []))
                    ->rules([
                        'file',
                        'max:'.(config('lunar.media.max_file_size', 10240) ?: 10240),
                        new SecureMediaUploadRule,
                    ])
                    ->afterStateHydrated(fn (FileUpload $component, ?Media $record) => $component->state(
                        $record?->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION) ? $record->uuid : null
                    ))
                    ->afterStateUpdated(fn (FileUpload $component) => $this->dropKeptPosterOnUpload($component))
                    ->getUploadedFileUsing(fn (?Media $record): ?array => $this->getPosterFile($record)),
            ]);
    }

    public function getDefaultTable(Table $table): Table
    {
        return $table
            ->heading(fn (): string => $this->getOwnerRecord()->getMediaCollectionTitle($this->mediaCollection))
            ->description(fn (): string => $this->getOwnerRecord()->getMediaCollectionDescription($this->mediaCollection))
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->where('collection_name', $this->mediaCollection)->orderBy('order_column'))
            ->columns([
                static::posterColumn(),
                TextColumn::make('file_name')
                    ->limit(30)
                    ->label(__('lunarpanel::relationmanagers.videos.table.file.label')),
                TextColumn::make('custom_properties.name')
                    ->label(__('lunarpanel::relationmanagers.videos.table.name.label')),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('lunarpanel::relationmanagers.videos.actions.create.label'))
                    ->using(fn (array $data): Media => $this->createVideo($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(fn (Media $record, array $data): Media => $this->updateVideo($record, $data)),
                DeleteAction::make(),
                Action::make('view_open')
                    ->label(__('lunarpanel::relationmanagers.videos.actions.view.label'))
                    ->icon('lucide-eye')
                    ->url(fn (Media $record): string => $record->getUrl())
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->reorderable('order_column');
    }

    /**
     * The video preview column: the poster image, or a video icon when the video has no poster.
     */
    public static function posterColumn(): ImageColumn
    {
        return ImageColumn::make('poster')
            ->label(__('lunarpanel::relationmanagers.videos.table.poster.label'))
            ->state(fn (Media $record): ?string => $record->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION)
                ? $record->getUrl(ProductMediaDefinitions::POSTER_CONVERSION)
                : null)
            ->defaultImageUrl(fn (): string => 'data:image/svg+xml;base64,'.base64_encode(
                Blade::render('<x-filament::icon icon="lucide-video" style="color:'.Color::Gray[400].';"/>')
            ));
    }

    /**
     * Store the uploaded video under the product media naming, then its poster.
     *
     * The poster is converted before the video is stored, so a failing conversion stores nothing.
     *
     * @param  array{custom_properties?: array{name?: ?string}, video: UploadedFile, poster?: ?UploadedFile}  $data
     */
    protected function createVideo(array $data): Media
    {
        $owner = $this->getOwnerRecord();
        $upload = $data['video'];
        $poster = ($data['poster'] ?? null) instanceof UploadedFile ? $this->convertPoster($data['poster']) : null;

        $name = MediaFileName::altText($owner, $data['custom_properties']['name'] ?? null);

        $fileName = MediaFileName::unique(
            MediaFileName::forOwner($upload->getClientOriginalName(), $owner, $name),
            MediaFileName::usedBy($owner->getMorphClass(), $owner->getKey())
        );

        $stream = $upload->readStream();

        try {
            $video = $owner->addMediaFromStream($stream)
                ->usingFileName($fileName)
                ->usingName(Str::substr(filled($name) ? $name : pathinfo($fileName, PATHINFO_FILENAME), 0, 255))
                ->withCustomProperties([
                    'name' => $name,
                    'primary' => false,
                ])
                ->toMediaCollection($this->mediaCollection);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($poster !== null) {
            $this->storePoster($video, $poster);
        }

        return $video;
    }

    /**
     * Rename the video, and keep, replace or remove its poster.
     *
     * The poster field holds the video's UUID while the current poster is kept, a new upload to replace it,
     * and nothing once the current poster was removed.
     *
     * @param  array{custom_properties?: array{name?: ?string}, poster?: UploadedFile|string|null}  $data
     */
    protected function updateVideo(Media $video, array $data): Media
    {
        $posterState = $data['poster'] ?? null;
        $poster = $posterState instanceof UploadedFile ? $this->convertPoster($posterState) : null;

        $video->setCustomProperty('name', $data['custom_properties']['name'] ?? null)->save();

        if (! is_string($posterState)) {
            $this->deletePoster($video);
        }

        if ($poster !== null) {
            $this->storePoster($video, $poster);
        }

        return $video;
    }

    /**
     * Once a new poster is uploaded, leave only the upload in the poster field, so it replaces the current poster.
     */
    protected function dropKeptPosterOnUpload(FileUpload $component): void
    {
        $files = Arr::wrap($component->getRawState());
        $uploads = array_filter($files, fn (mixed $file): bool => $file instanceof UploadedFile);

        if ($uploads !== [] && count($uploads) !== count($files)) {
            $component->rawState($uploads);
        }
    }

    /**
     * The video's current poster as the poster field lists it, or null when the video has none.
     *
     * @return array{name: string, size: int, type: string, url: string}|null
     */
    protected function getPosterFile(?Media $video): ?array
    {
        if (! $video?->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION)) {
            return null;
        }

        $path = $video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION);

        return [
            'name' => basename($path),
            'size' => rescue(fn (): int => Storage::disk($video->conversions_disk ?: $video->disk)->size($path), 0, report: false),
            'type' => 'image/webp',
            'url' => $video->getUrl(ProductMediaDefinitions::POSTER_CONVERSION),
        ];
    }

    /**
     * Convert an uploaded poster image to WebP contents.
     */
    protected function convertPoster(UploadedFile $poster): string
    {
        return MediaWebpConverter::convertUpload($poster->get(), $poster->getClientOriginalName())['contents'];
    }

    /**
     * Write WebP poster contents as the video's poster conversion and mark it generated.
     */
    protected function storePoster(Media $video, string $contents): void
    {
        $conversion = ConversionCollection::createForMedia($video)->getByName(ProductMediaDefinitions::POSTER_CONVERSION);
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.webp';

        try {
            File::put($path, $contents);

            resolve(Filesystem::class)->copyToMediaLibrary($path, $video, 'conversions', $conversion->getConversionFile($video));
        } finally {
            File::delete($path);
        }

        $video->markAsConversionGenerated(ProductMediaDefinitions::POSTER_CONVERSION);
    }

    /**
     * Delete the video's poster file, if any, and mark the poster as not generated.
     */
    protected function deletePoster(Media $video): void
    {
        if (! $video->hasGeneratedConversion(ProductMediaDefinitions::POSTER_CONVERSION)) {
            return;
        }

        Storage::disk($video->conversions_disk ?: $video->disk)
            ->delete($video->getPathRelativeToRoot(ProductMediaDefinitions::POSTER_CONVERSION));

        $video->markAsConversionNotGenerated(ProductMediaDefinitions::POSTER_CONVERSION);
    }
}
