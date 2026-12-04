# Tasks

Run tests with `php -d memory_limit=-1 vendor/bin/pest <path>`. The 128 MB default limit is too small for the admin media tests.

## 1. Core: video collection, model API and image-only reads

- [x] 1.1 Add `packages/core/src/Base/ProductMediaDefinitions.php` (extends `StandardMediaDefinitions`) with:
  - the video collection named by `lunar.media.videos.collection` (`acceptsMimeTypes`) and its `poster` conversion (`POSTER_CONVERSION`, `format('webp')`);
  - no `small` conversion for video media;
  - the `videos` title and description;
  - the video settings read with `config('lunar.media.videos.*')`, like the image settings.

  Point `packages/core/config/media.php` `definitions.product` at it and add the documented `videos` block with the defaults `videos`, 51200 KB, `video/mp4` + `video/webm`, `mp4` + `webm`. Verify with a new `tests/core/Unit/Base/ProductMediaDefinitionsTest.php`:
  - a product registers `images` and `videos`;
  - a video media item's conversion names are exactly `['poster']`;
  - an image media item's conversions are unchanged;
  - the description names the shipped limits, and the configured ones when `lunar.media.videos` is changed; a type removed from the config is rejected;
  - a configured collection name is registered, titled and read by `Product::videos()`.

  Update `tests/core/Unit/Traits/HasMediaTraitTest.php` ("conversions are loaded"), which pins `definitions.product` to `StandardMediaDefinitions`, to expect `ProductMediaDefinitions`. Verify it passes with the image conversions unchanged.
- [x] 1.2 Add the `videos` collection title and the description (with `:formats` and `:size` placeholders) to `packages/core/resources/lang/*/base.php` in all 16 locales. Verify `php .claude/skills/lunar-pr-review/scripts/missing-translations.php` reports nothing missing for `base.php`.
- [x] 1.3 Make the variant media reads image-only and add the video relations:
  - add `Product::videos()`;
  - scope `ProductVariant::images()` to `config('lunar.media.collection')`;
  - add `ProductVariant::videos()` (same pivot, video collection, `position` order);
  - filter `getThumbnail()` and `generalMedia()` to images;
  - add `generalVideos()`, which uses loaded `variants.videos` when available and otherwise one pivot query.

  Verify by extending `tests/core/Unit/Models/ProductVariantTest.php`:
  - the thumbnail precedence never returns a video, including for a product whose only media is a video;
  - `generalMedia()` leaves videos out;
  - `images()` leaves out an attached video;
  - `videos()` follows the pivot position;
  - `generalVideos()` leaves out videos attached to any variant, with variants eager-loaded and not.
- [x] 1.4 Exclude the video collection from `lunar:media:convert-webp` (`packages/core/src/Console/Commands/ConvertMediaToWebp.php`). Verify with a case in `tests/core/Unit/Console/ConvertMediaToWebpTest.php`: a product with a JPEG image and an MP4 video dispatches a job only for the image.
- [x] 1.5 Document the core part in `docs/system/CODE_MAP.md` and `docs/system/PROJECT_SPECIFICATION.md`:
  - the definitions class and the collection;
  - the poster stored as a conversion, and that installing `php-ffmpeg` would make Spatie create posters itself;
  - the image-only variant reads.

  Add the `lunar.media.videos` config block to the "Upcoming" section of `UPGRADE.md`. Verify the docs name only classes and keys that exist after 1.1–1.4.

## 2. Admin: product Videos table

- [x] 2.1 Add small valid MP4 and WebM fixtures (a few KB, detected as `video/mp4` and `video/webm` by finfo) under `tests/admin/Stubs/media/`. Add `packages/admin/src/Rules/SecureVideoUploadRule.php`, which checks:
  - `UploadedFile`;
  - the finfo MIME type against the allowed types;
  - the extension;
  - dangerous double extensions;
  - null bytes.

  Verify with a new `tests/admin/Unit/Rules/SecureVideoUploadRuleTest.php`. Valid MP4 and WebM pass. These fail:
  - a text file named `.mp4`;
  - a JPEG;
  - a `.mov` extension;
  - `clip.php.mp4`;
  - a name containing a null byte;
  - a type removed from the shop's config.
- [x] 2.2 Add `packages/admin/src/Support/RelationManagers/VideoMediaRelationManager.php`, which extends `BaseRelationManager`.
  - Form: name; video upload with the size, type and rule; optional poster upload with the image types, size and `SecureMediaUploadRule`; on edit, the poster field shows the current poster, which is removed with the field's ×.
  - Create: `MediaFileName` naming; streamed `addMediaFromStream`; `primary => false`; the poster converted to WebP and written as the `poster` conversion.
  - Edit: rename; replace or remove the poster, deleting the old file.
  - Table: poster or video placeholder, file name, name, open, delete, bulk delete, reorder by `order_column`.
  - It does not dispatch `ModelMediaUpdated`.

  In `ManageMediasRelatedRecords::getRelationManagers()`, use it for the collection named `lunar.media.videos.collection`. Verify with a new `tests/admin/Feature/Support/RelationManagers/VideoMediaRelationManagerTest.php`:
  - an upload with name and poster stores the file under a slugified name, a WebP poster and `primary` false;
  - an upload without a name uses the product name;
  - invalid video or poster uploads store nothing;
  - editing shows the current poster, keeps it when unchanged, and replaces or removes it, deleting the old file;
  - reordering changes `order_column`;
  - deleting removes the video, poster file and pivot rows;
  - the primary image is unchanged throughout;
  - `ModelMediaUpdated` is not dispatched (`Event::fake`).
- [x] 2.3 Update `tests/admin/Unit/Filament/Resources/ProductResource/Pages/ManageProductMediaTest.php`: a product page returns two managers, an image one and a video one, and the brand page (`ManageBrandMediaTest`) still returns one. Verify both tests pass.
- [x] 2.4 Add the `videos` group to `packages/admin/resources/lang/*/relationmanagers.php` in all 16 locales: actions, form labels and helpers, table labels, `all_videos_attached`, `variant_description`. Verify the missing-translations script reports nothing missing for `relationmanagers.php`.
- [x] 2.5 Document the admin part in `docs/system/CODE_MAP.md`. In `UPGRADE.md` ("Upcoming"), list the host upload limits to raise for videos above 12 MB: Livewire `temporary_file_upload.rules`, PHP `upload_max_filesize` / `post_max_size`, and the web server body size. Verify the listed keys match Livewire's config and the default limit.

## 3. Admin: variant Videos table

- [x] 3.1 In `ManageVariantMedia`, offer, count and check `product->images` instead of `product->media` in the attach form. Verify with a new `tests/admin/Unit/Filament/Resources/ProductVariantResource/Pages/ManageVariantMediaTest.php`: for a product with images and a video, the attach options contain only the unattached images.
- [x] 3.2 Add `packages/admin/src/Filament/Resources/ProductVariantResource/RelationManagers/VariantVideosRelationManager.php` (relationship `videos`) with:
  - attach (product videos not yet attached; position after the last; `primary` false; the "no videos left" message);
  - detach;
  - reorder by `position`;
  - poster or placeholder, file name and name columns.

  Return it from `ManageVariantMedia::getRelationManagers()`. Verify in the same test file:
  - attach, detach and reorder;
  - the same video attached to two variants;
  - the "no videos left" state;
  - a variant with an attached video and image still has that image as its display image.
- [x] 3.3 Document the variant table in `docs/system/CODE_MAP.md`. Add one entry for the whole feature to `docs/changelog/<implementation day>.md`, following `docs/changelog/CHANGELOG.md`. Verify the entry names the product and variant video tables, the poster, the limits and the image-only variant reads.

## 4. Integration checks

- [x] 4.1 Run `php -d memory_limit=-1 vendor/bin/pest --testsuite core --parallel --passthru-php="-d memory_limit=-1"`, then the same for `admin`. Compare failures with the known pre-existing ones on `main` before calling any failure new.
- [x] 4.2 Run `vendor/bin/pint --dirty --format agent`, then `vendor/bin/phpstan analyse --memory-limit=-1 --no-progress`. Verify no new PHPStan errors beyond the pre-existing baseline, and that the missing-translations script reports no key added by this change.
- [ ] 4.3 After lunar-frontend's `storefront-product-videos` is implemented, ask the user to log in to the webshop-demo admin. There, upload a video with a poster and one without, attach one to a variant, and check that the product's thumbnail, product card and variant images are unchanged. Record the result in this task.

## Workflow follow-up

- Implement lunar-frontend's `storefront-product-videos` after groups 1–3 here. It depends on the core class and model API.
- Archive this change after review, then sync `catalog/product-videos` into `openspec/specs/`.
