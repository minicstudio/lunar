# Proposal

## Why

LFP-958: shop staff want to upload videos next to a product's images, so the storefront gallery can play them. The business expects videos to help shoppers decide and to raise conversion.

Today product media only accepts images. The upload allows JPEG, PNG and WebP up to 10 MB, and it fails any file that does not decode as an image. Many code paths also treat every media item of a product as an image:
- the variant display image (`ProductVariant::getThumbnail()`), which feeds product cards, the cart, order snapshots and the search index;
- the variant's general media (`ProductVariant::generalMedia()`);
- the variant image attach list in the admin;
- the `lunar:media:convert-webp` command.

A video stored as an ordinary product image would therefore leak into thumbnails, feeds and WebP conversion.

lunar-frontend (change `storefront-product-videos`) shows the videos in the product gallery. This change holds the storage, the admin management and the model API it reads.

## What Changes

- **Video collection.** Products get a second media collection, `videos`, registered by a new core `Lunar\Base\ProductMediaDefinitions`. It extends `StandardMediaDefinitions`, so the `images` collection and its conversions do not change. The core config maps `product` to it.
  - Accepted files: MP4 and WebM, up to 50 MB by default.
  - The new `lunar.media.videos` config block (`max_file_size`, `accepted_file_types`, `allowed_file_extensions`) controls this. A host whose published `config/lunar/media.php` has no `videos` block gets the core config's block through the package config merge.
  - Files are stored on the media disk as uploaded. Nothing is transcoded or compressed.
- **Poster image (user decision).** An administrator can give each video an optional poster image. It is validated like a product image, converted to WebP and stored as the video's `poster` conversion. A video without a poster has none. Posters are not extracted from the video automatically, because that needs ffmpeg, a new dependency (user decision).
- **Admin product Media page.** A **Videos** table appears below **Images**. In it an administrator can:
  - upload a video with a name and an optional poster;
  - edit the name, and replace or remove the poster;
  - reorder, delete and open videos.

  Videos have no Primary toggle and are never primary.
- **Videos per variant (user decision).** The variant Media page gets a **Videos** table. In it an administrator can attach product videos to the variant, detach them and reorder them. Attached videos use the existing `media_product_variant` pivot with `primary` false. The variant's image table and its attach list keep showing images only.
- **Images stay images.** Every core path that reads product media as images reads only the `images` collection:
  - `ProductVariant::images()`, `getThumbnail()` and `generalMedia()`;
  - the admin variant image attach list;
  - `lunar:media:convert-webp`, which skips videos.

  A video is never a product's or a variant's thumbnail.
- **Model API for the storefront:**
  - `Product::videos()`;
  - `ProductVariant::videos()`, the videos attached to the variant in pivot order;
  - `ProductVariant::generalVideos()`, the product videos attached to no variant, in admin order.
- **No integration syncs.** Nothing the integrations send depends on videos, so changing a video in the admin does not dispatch `ModelMediaUpdated`, and Klaviyo does not re-sync the product.
- **Upload limits.** Videos above 12 MB need larger host limits:
  - Livewire's temporary upload rule (default `max:12288`);
  - PHP `upload_max_filesize` and `post_max_size`;
  - the web server's request body limit.

  The upgrade guide lists the steps.

## Capabilities

### New Capabilities

- `catalog/product-videos`: How administrators upload, describe, order and remove product videos and their posters, how they assign videos to variants, which files are accepted, and how videos stay apart from product images, thumbnails and image processing.

### Modified Capabilities

- None. No existing spec covers product media. `catalog/product-import*` imports images only and is unchanged.

## Impact

- Core (`packages/core`):
  - new `src/Base/ProductMediaDefinitions.php`;
  - `config/media.php`: the `product` definition and the `videos` block;
  - `Models/Product` (`videos()`);
  - `Models/ProductVariant` (`images()`, `getThumbnail()`, `generalMedia()`, `videos()`, `generalVideos()`);
  - `Console/Commands/ConvertMediaToWebp`;
  - `resources/lang/*/base.php`: the collection title and description.
- Admin (`packages/admin`):
  - `ManageMediasRelatedRecords` picks the video table for the video collection;
  - new `Support/RelationManagers/VideoMediaRelationManager`;
  - new `Rules/SecureVideoUploadRule`;
  - `ManageVariantMedia` lists images only and adds a variant videos table;
  - `resources/lang/*/relationmanagers.php` in all 16 locales.
- No migration. No new Composer dependency.
- lunar-frontend needs this release. Its `ProductMediaDefinitions`, which every host maps `Product` to, will extend the new core class. Its gallery reads `videos()` and `generalVideos()`.
- Tests:
  - `tests/core` (definitions, variant relations and thumbnail precedence, the WebP command);
  - `tests/admin` (product and variant video tables, the upload rule). `ManageProductMediaTest` expects two tables for products.
- Out of scope:
  - YouTube or Vimeo links;
  - transcoding, compression and automatic posters (ffmpeg);
  - replacing a video's file in place (delete and upload again);
  - videos on brands, collections or other models;
  - videos in product cards, search, product feeds, Google Merchant, Meta Catalog, Mailchimp or Klaviyo;
  - importing videos with the product import.
- Docs:
  - `docs/system/PROJECT_SPECIFICATION.md`;
  - `docs/system/CODE_MAP.md`;
  - `docs/changelog/`;
  - `UPGRADE.md`.
