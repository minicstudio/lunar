# Design

## Context

See proposal.md (Why) for the motivation. This section covers the state of the code that shapes the approach.

- **Media definitions.** `Lunar\Base\Traits\HasMedia` asks the class mapped in `lunar.media.definitions` to register a model's collections and conversions.
  - `StandardMediaDefinitions::registerMediaCollections()` resets the model's collections and adds `images` (`lunar.media.collection`). Its zoom/large/medium conversions are registered on that collection.
  - `StandardMediaDefinitions::registerMediaConversions()` adds `small` for every collection.
  - Every host maps `Product::class` to lunar-frontend's `ProductMediaDefinitions`, which extends `StandardMediaDefinitions` and adds a `full` conversion.
  - Hosts publish `config/lunar/media.php`. `LunarServiceProvider` merges the package config under it (`mergeConfigFrom`, top-level keys), so a new top-level key such as `videos` reaches hosts whose published file lacks it.
- **Admin media page.** `ManageMediasRelatedRecords` (product, brand and collection Media pages) builds one `MediaRelationManager` per registered collection. That manager is built for images:
  - `SecureMediaUploadRule` decodes the upload with `imagecreatefromstring()`;
  - `MediaWebpConverter::convertUpload()` converts the upload to WebP;
  - the file contents are read into memory (`addMediaFromString`);
  - it has a Primary toggle;
  - it dispatches `ModelMediaUpdated`, which only Klaviyo listens to.
- **Variant media.** Variant media are product media linked through the `media_product_variant` pivot (`primary`, `position`, cascade on media delete), read by `ProductVariant::images()`. `ManageVariantMedia` lists that relation and offers `product->media` for attaching. `getThumbnail()` and `generalMedia()` read the unfiltered `product->media`.
- **Primary flag.** `Lunar\Observers\MediaObserver` keeps exactly one primary item, but only in the `images` collection. `HasMedia::thumbnail()` matches primary media of any collection.
- **Spatie Media Library (11.x).** Without `php-ffmpeg/php-ffmpeg`, which is not installed, no image generator handles MP4/WebM, so `FileManipulator::createDerivedFiles()` returns before creating any conversion of a video.
  - `DefaultFileRemover` deletes a media item's conversion files by its registered conversion names.
  - `Media::getUrl($conversion)` needs the conversion to be registered for the media's collection.
- **WebP command.** `lunar:media:convert-webp` selects every product, brand and collection media item that is not `image/webp`, videos included. Its job loads the original with Spatie Image.
- **Livewire uploads.** The default temporary upload rule is `max:12288` (12 MB). No host overrides it.

## Goals / Non-Goals

**Goals:**
- Store videos so that nothing which reads product images by collection (feeds, integrations, primary logic) needs to change.
- Make the remaining unfiltered reads of `product->media` in core and admin image-only.
- Keep the admin video table separate from the image table, so the image upload code stays as it is.

**Non-Goals:**
- Storefront rendering (lunar-frontend change `storefront-product-videos`).
- Making every `$product->media` read in lunar-frontend image-only. lunar-frontend's change covers its own reads.
- Changing the image upload, the image conversions or the primary rules.

## Decisions

### A separate `videos` collection, registered by a core `ProductMediaDefinitions`

New `Lunar\Base\ProductMediaDefinitions extends StandardMediaDefinitions`:
- The collection name comes from `lunar.media.videos.collection` (default `videos`), like the image collection's `lunar.media.collection`.
- `registerMediaCollections()` calls the parent, then adds `videos` with `acceptsMimeTypes()` set to the configured video MIME types.
- The `poster` conversion (`->format('webp')`) is registered on the `videos` collection, so Spatie scopes it to that collection.
- `registerMediaConversions()` skips the parent's `small` when the media item is a video, so a video's only conversion is `poster`.
- `getMediaCollectionTitles()` and `getMediaCollectionDescriptions()` add `videos`. The description names the accepted extensions and the size limit.
- The video upload settings (`lunar.media.videos.max_file_size`, `accepted_file_types`, `allowed_file_extensions`) are read with `config()` where they are used, like the image limits. The defaults `51200` (KB), `['video/mp4', 'video/webm']` and `['mp4', 'webm']` live only in the core config's `videos` block.
- The poster conversion name is the `POSTER_CONVERSION = 'poster'` constant. Like the image conversion names (`small`, `medium`), it is not configurable, because the admin code writes that conversion.

Core `config/media.php` maps `product` to it and documents the `videos` block. lunar-frontend's `ProductMediaDefinitions` will extend it, so every host gets the collection without a config change.

- *Alternative: store videos in `images`, told apart by MIME type.* Rejected. Every consumer that filters by `images` (Google Merchant, Meta, Mailchimp, Klaviyo, product feed, search thumbnail, primary observer) would need a MIME filter, and the image conversions would run on videos.
- *Alternative: add the collection in `Product::registerMediaCollections()`.* Rejected. It bypasses the definitions extension point and the collection titles.
- *Alternative: make the collection name a `VIDEO_COLLECTION` constant.* Rejected. A constant cannot be changed per shop, and the image collection name is already a config key. Changing the name hides already uploaded videos until their `collection_name` is updated, as with `lunar.media.collection`; the config comment says so.
- *Alternative: static accessors for the video settings on `ProductMediaDefinitions`.* Rejected. They only wrapped `config()`, and the image settings are read with `config()` directly.
- **Assumption:** MP4 and WebM are the formats every current browser plays natively. MOV is left out because Firefox and some Chrome builds cannot play it. The 50 MB default fits a 30–60 second 1080p H.264 clip. Shops can change both.

### The poster is stored as the video's `poster` conversion

The uploaded poster goes through the same path as images:
1. `SecureMediaUploadRule` and the image size limit;
2. `MediaWebpConverter::convertUpload()`;
3. a write to `$conversion->getConversionFile($media)` in the conversions directory, with `Filesystem::copyToMediaLibrary($path, $media, 'conversions', $fileName)`;
4. `markAsConversionGenerated('poster')`.

Removing it deletes that file and calls `markAsConversionNotGenerated('poster')`.

This gives:
- the URL from `getUrl('poster')`, which respects the disk, the path generator and the URL generator;
- an existence check with `hasGeneratedConversion('poster')`;
- deletion together with the video by `DefaultFileRemover`;
- renaming by lunar-frontend's slugify command, which handles conversions.

Spatie never creates the conversion itself, because no generator handles videos.

- *Alternative: a separate media item in a hidden `video-posters` collection, linked through a custom property.* Rejected. Every media page and every `media` read would have to hide it, and deleting a video would need extra code to delete its poster.
- *Alternative: a free file path in `custom_properties`.* Rejected. It needs its own URL building and deletion, and other file removers would not see it.
- *Alternative: ffmpeg frame extraction.* Rejected (user decision): it is a new dependency and the servers need the binary.

### A dedicated `VideoMediaRelationManager`

`ManageMediasRelatedRecords::getRelationManagers()` uses `VideoMediaRelationManager` for the collection named `lunar.media.videos.collection` and `MediaRelationManager` for the others. The new manager extends `BaseRelationManager`. It does not extend `MediaRelationManager`, so image-only parts and image extensions (`LunarPanel::extensions([MediaRelationManager::class => …])`) do not apply to it.

**Form:**
- name (`custom_properties.name`);
- video file (create only; `storeFiles(false)`, the video types, `maxSize`, `SecureVideoUploadRule`);
- poster (optional image upload). On edit, the field shows the current poster (its state is the video's UUID, its preview the `poster` conversion URL). Removing it with the field's × and saving deletes the poster; a new upload replaces it.

**Create:**
- the name defaults to `MediaFileName::altText()`;
- the file name is `MediaFileName::unique(MediaFileName::forOwner(…))`, as for images;
- the upload is streamed with `addMediaFromStream($file->readStream())`, so a 50 MB file is not read into memory;
- custom properties are `name` and `primary => false`;
- the poster is stored as above.

**Table:**
- the poster thumbnail, or a video icon placeholder;
- file name and name;
- edit, delete, open in a new tab and bulk delete;
- reordering by `order_column`.

It never dispatches `ModelMediaUpdated`.

### `SecureVideoUploadRule`

This is a new rule next to `SecureMediaUploadRule`. It checks:
- that the value is an `UploadedFile`;
- the detected MIME type (finfo) against the allowed types;
- the client extension against the allowed extensions;
- the configured dangerous double extensions;
- null bytes.

It does no decode check. Parsing the container would need ffmpeg. The MIME type comes from the file's content, so a renamed file fails.

- *Alternative: give `SecureMediaUploadRule` constructor options.* Rejected. The class comes from upstream, so changing it makes merges harder, and its image decode check would have to become optional.

### Variant videos share the existing pivot, split by collection

- `ProductVariant::images()` gets `->where('collection_name', config('lunar.media.collection'))`.
- New `ProductVariant::videos()` is the same `belongsToMany` with the video collection, `withPivot(['primary', 'position'])` and `orderBy('position')`. Attaching sets `primary` false.
- `getThumbnail()` and `generalMedia()` filter `product->media` to `images`.
- New `generalVideos()` returns the product's videos attached to no variant, by `order_column`. Like `generalMedia()`, it uses the loaded `variants.videos` when every variant has it loaded, and otherwise one pivot query.
- New `Product::videos()` is `media()` filtered to the video collection.

`ManageVariantMedia`:
- offers and counts `product->images` instead of `product->media` in its attach form;
- returns a new `ProductVariantResource/RelationManagers/VariantVideosRelationManager` (relationship `videos`) from `getRelationManagers()`. Filament renders it below the page's image table.

The new manager copies the image table's attach, detach and reorder behavior, without the Primary toggle.

- *Alternative: one variant table listing images and videos.* Rejected. The Primary toggle and the display-image precedence only make sense for images.
- *Alternative: a separate variant "Videos" page.* Rejected. It adds a sub-navigation item, and the product page already shows both tables on one Media page.

### The WebP command skips the video collection

`ConvertMediaToWebp` (the command) adds `->where('collection_name', '!=', config('lunar.media.videos.collection'))`. The job and the converter are unchanged, because the command is their only dispatcher.

### Translations

- Admin `relationmanagers.php` gets a `videos` group in all 16 locales: actions, form labels and helpers, table labels, `all_videos_attached`, `variant_description`.
- Core `base.php` gets the collection title and description in all 16 locales.
- English, Hungarian and Romanian are written by hand. The other locales are translated too, so the PR review's translation check passes.

## Risks / Trade-offs

- [A host keeps the default 12 MB Livewire temporary upload rule, or low PHP or web server limits] → Larger videos fail with a generic upload error. Mitigation:
  - `UPGRADE.md` lists the four limits to raise: Livewire `temporary_file_upload.rules`, PHP `upload_max_filesize` and `post_max_size`, and the web server body size;
  - the collection description shows the shop's limit.
- [Large files on the media disk] → Storage and bandwidth grow. No transcoding exists. The admin sees the limit, and shops can lower it.
- [`php-ffmpeg` installed later] → Spatie would create `poster` from a video frame on upload and on `media-library:regenerate`, which overwrites uploaded posters. Mitigation: documented in the design and `CODE_MAP.md`. A later change can turn this into automatic posters.
- [A replaced poster keeps the same file name] → Browsers and CDNs can show the old poster until their cache expires, unless the host enables `media-library.version_urls`. Accepted.
- [Host code reads `ProductVariant::images()` expecting every pivot row] → All pivot rows are images today, so only new video rows are filtered out.
- [Rollback after videos were uploaded] → The old code reads all `product->media` as images. Mitigation: before rolling back, delete the `videos` media through the model, so files and pivot rows go too. The migration plan includes this step.

## Migration Plan

1. Release lunar-minic with this change. No migration or command is needed.
2. Release lunar-frontend's `storefront-product-videos`, which requires this release. Its `ProductMediaDefinitions` extends the new core class.
3. On each host:
   - raise the upload limits listed above;
   - add the media disk origin to `csp.media-src` when media are served from another origin (lunar-frontend `UPGRADE.md`).
4. Rollback: delete product videos first, with `Media::where('collection_name', 'videos')->each->delete()`, which also removes files and pivot rows. Then revert both releases.
