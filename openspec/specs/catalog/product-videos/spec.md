# product-videos Specification

## Purpose

Lets administrators manage product videos and their poster images in the admin and assign them to variants. Keeps videos apart from product images, so thumbnails, image processing and integrations still see only images.

## Requirements

### Requirement: Product Media page has a Videos table
The admin product Media page SHALL show a Videos table below the Images table. The English title SHALL be Videos and the Hungarian title SHALL be Videók. Its description SHALL name the accepted formats and the maximum file size. Brand, collection and other media pages SHALL NOT show a Videos table.

#### Scenario: Product media page
- **WHEN** an administrator opens a product's Media page
- **THEN** an Images table and, below it, a Videos table are shown

#### Scenario: Brand media page
- **WHEN** an administrator opens a brand's or a collection's Media page
- **THEN** no Videos table is shown

### Requirement: Administrator can upload a product video
In the Videos table an administrator SHALL be able to upload one video file with an optional name and an optional poster image. The video file SHALL be stored unchanged on the media disk and listed in the Videos table. A blank name SHALL default to the product name.

#### Scenario: Upload with a name
- **WHEN** an administrator uploads a valid MP4 file with the name "Unboxing"
- **THEN** the product has one video named "Unboxing" whose stored file has the uploaded content
- **AND** the video is listed in the Videos table, not in the Images table

#### Scenario: Upload without a name
- **WHEN** an administrator uploads a valid video and leaves the name blank
- **THEN** the video's name is the product name

### Requirement: Video files are validated before storing
A video upload SHALL be accepted only when its detected content type and its file extension are both allowed (by default MP4 `video/mp4` and WebM `video/webm`, extensions `mp4` and `webm`) and its size is within the limit (by default 50 MB). File names with a dangerous double extension or a null byte SHALL be rejected. A rejected upload SHALL show a validation error and store nothing.

#### Scenario: Unsupported format
- **WHEN** an administrator uploads a `.mov` file or an image as a video
- **THEN** a validation error is shown and no video is stored

#### Scenario: Renamed file
- **WHEN** an administrator uploads a text file renamed to `clip.mp4`
- **THEN** a validation error is shown and no video is stored

#### Scenario: Too large
- **WHEN** an administrator uploads an MP4 file larger than the configured maximum size
- **THEN** a validation error is shown and no video is stored

#### Scenario: Double extension
- **WHEN** an administrator uploads a file named `clip.php.mp4`
- **THEN** a validation error is shown and no video is stored

### Requirement: Video upload limits are configurable per shop
A shop SHALL be able to set the maximum video size and the allowed video content types and extensions in its media configuration. When its configuration has no video settings, the defaults SHALL apply.

#### Scenario: Published config without video settings
- **WHEN** a shop's published media configuration has no video settings
- **THEN** MP4 and WebM files up to 50 MB are accepted

#### Scenario: Lower limit
- **WHEN** a shop sets the maximum video size to 20 MB
- **THEN** a 30 MB MP4 upload is rejected with a validation error

### Requirement: Video file names follow product media naming
A stored video's file name SHALL be built from its name, or from the product name when the name is blank, the same way as product image file names, keeping the video's extension and staying unique among the product's media files.

#### Scenario: Named video
- **WHEN** an administrator uploads `IMG_0042.MP4` named "Árvíztűrő bemutató" to a product
- **THEN** the stored file name is `arvizturo-bemutato.mp4`, or with a `-2`, `-3`… suffix when that name is taken on the product

### Requirement: A video can have an optional poster image
An administrator SHALL be able to give a video a poster image when uploading it and when editing it. The poster SHALL accept the same image types and size as product images and pass the same image content check. It SHALL be stored as WebP. A video SHALL NOT get a poster automatically.

#### Scenario: Upload with poster
- **WHEN** an administrator uploads a valid video with a valid JPEG poster
- **THEN** the video has a WebP poster image
- **AND** the Videos table shows the poster as the video's preview

#### Scenario: Upload without poster
- **WHEN** an administrator uploads a valid video without a poster
- **THEN** the video has no poster image
- **AND** the Videos table shows a video placeholder as its preview

#### Scenario: Invalid poster
- **WHEN** an administrator uploads a valid video with a poster that is not a valid JPEG, PNG or WebP image
- **THEN** a validation error is shown and neither the video nor the poster is stored

### Requirement: Administrator can edit a video
Editing a video SHALL allow changing its name and replacing or removing its poster. The video file itself SHALL NOT be replaceable in place.

#### Scenario: Replace poster
- **WHEN** an administrator edits a video that has a poster and uploads a new valid poster
- **THEN** the video's poster is the new image and the old poster file is deleted

#### Scenario: Remove poster
- **WHEN** an administrator edits a video and removes its poster
- **THEN** the video has no poster and the poster file is deleted

#### Scenario: Rename
- **WHEN** an administrator changes a video's name and saves
- **THEN** the video's name is the new name

### Requirement: Administrator can reorder product videos
The Videos table SHALL be reorderable, and the saved order SHALL be the product's video order.

#### Scenario: Reorder
- **WHEN** an administrator drags the second video above the first and finishes reordering
- **THEN** the product's video order lists the former second video first

### Requirement: Deleting a video removes its files and variant links
Deleting a video SHALL delete its file and its poster file and detach it from every variant.

#### Scenario: Delete an attached video
- **WHEN** an administrator deletes a video that has a poster and is attached to a variant
- **THEN** the video, its file and its poster file no longer exist
- **AND** the variant has no videos

### Requirement: Videos are never primary or thumbnails
A video SHALL NOT be primary. The Videos table SHALL NOT offer a Primary toggle. Adding, changing or deleting videos SHALL NOT change which image is primary. A video SHALL NOT be the display image of a product or variant, even when the product has no images.

#### Scenario: First media of a product is a video
- **WHEN** an administrator uploads a video to a product with no images
- **THEN** the video is not primary and the product and its variants have no display image

#### Scenario: Primary image unchanged
- **WHEN** a product has a primary image and an administrator uploads, edits or deletes a video
- **THEN** the same image is still primary

### Requirement: Administrator can attach videos to a variant
The variant Media page SHALL show a Videos table below the variant's images. An administrator SHALL be able to attach a product video not yet attached to the variant, detach a video and reorder the variant's videos. The same video SHALL be attachable to several variants.

#### Scenario: Attach
- **WHEN** an administrator attaches a product video to a variant
- **THEN** the variant's Videos table lists that video, after its previously attached videos

#### Scenario: Nothing left to attach
- **WHEN** every product video is already attached to the variant
- **THEN** the attach form says there are no product videos left to attach and cannot be submitted

#### Scenario: Detach
- **WHEN** an administrator detaches a video from a variant
- **THEN** the variant no longer lists it, and the video still belongs to the product

#### Scenario: Reorder variant videos
- **WHEN** an administrator reorders a variant's videos
- **THEN** the variant's video order follows the new order

### Requirement: Variant images exclude videos
The variant image table and its attach list SHALL show only product images. A variant's images, its display image and the product images attached to no variant SHALL never include videos.

#### Scenario: Attach list
- **WHEN** a product has images and videos and an administrator opens a variant's image attach form
- **THEN** only the product images not yet attached to the variant are offered

#### Scenario: Variant with a video and an image
- **WHEN** a variant has one attached video and one attached image
- **THEN** its images and its display image are that image

### Requirement: Catalog exposes variant and general videos in order
For a variant the catalog SHALL provide its attached videos in the variant's order, and the product videos attached to no variant in the product's video order.

#### Scenario: Variant and general videos
- **WHEN** a product has videos A, B and C in that order, and its variant V has C and A attached in that order
- **THEN** V's videos are C, A and the product's general videos are B

#### Scenario: Video attached to another variant
- **WHEN** video B is attached only to variant W
- **THEN** B is neither one of V's videos nor a general video

### Requirement: Image processing skips videos
The command that converts media to WebP SHALL NOT select or change videos.

#### Scenario: WebP conversion run
- **WHEN** the WebP conversion command runs for a product that has a JPEG image and an MP4 video
- **THEN** the image is converted and the video file, its name and its type are unchanged

### Requirement: Video changes do not re-sync product integrations
Uploading, editing, reordering, deleting, attaching or detaching a video in the admin SHALL NOT signal the product media change that image changes signal to integrations.

#### Scenario: Upload a video
- **WHEN** an administrator uploads a video
- **THEN** no product media changed event is dispatched for the product
