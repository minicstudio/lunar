# Upgrade Guide

This document outlines the key changes and new features in the Admin, Core, Blog, Review, Shipping and ERP packages.

## ⬆️ Upcoming

### Analytics Package

#### ✨ New main features

- New `lunarphp/analytics` package (`Lunar\Analytics\`) for measuring and reporting features. It has one provider (`AnalyticsServiceProvider`), one Filament plugin (`AnalyticsPlugin`, "Analytics" navigation group), one config file with a section per feature, and one permission state. Each feature lives in its own folder, starting with `src/Traffic/`.
- **Traffic recording.** One `lunar_traffic_visits` row per visit (source, medium, campaign, referrer host, landing path, time, confirmation time; no IP, user agent, user, session id, full referrer or query string). A visit starts on the first storefront page view of a session, or when a later page view's campaign parameters (`utm_source` or a configured click id) give a different source, medium or campaign. Crawlers (recognised by `jaybizzle/crawler-detect`, a new dependency of the package, from the user agent and the headers crawlers fill in, such as `From` and `Sec-CH-UA`), empty user agents, non-HTML and non-200 responses, the admin panel and sessions with a logged-in staff member are not recorded. A browser prefetch or prerender (`Sec-Purpose` / `Purpose`) records nothing, but the visit it would start stays pending in the session and is recorded once the visitor opens the page, at the session's next page view or cart creation. A visitor whose active cart already has a traffic source starts no visit; the session continues that cart's visit. Recording does not depend on consent and sets no new cookie.
- **Visits confirmed by the browser.** The first page view of a session stores its visit unconfirmed (`confirmed_at` null), and only confirmed visits count in the Traffic sources report. A visit is confirmed when the session shows a browser holds it: at its next storefront page view, when a product is added to a cart, or when the presence script on the landing page calls the package's presence route (`POST /lunar/presence`, `lunar.analytics.traffic.presence`) with `navigator.sendBeacon()`. Crawlers that send a browser user agent but keep no cookies and run no scripts, which inflated Direct traffic, therefore no longer count. Visits started later in a session that came back are stored confirmed. The presence route only decrypts cookies: it reads the session without saving it and sets no cookie. Unconfirmed visits are deleted after 30 days by `model:prune`; until then they show in the table how much traffic was left out. Visits stored before the upgrade count as confirmed, so earlier figures do not change, but visit counts drop and order rates rise from the upgrade on. Crawlers that run scripts and keep cookies (headless browsers) still count.
- **Classification**, in precedence order: `utm_source` (with `utm_medium`, `utm_campaign`); click ids that win over the referrer (default `gclid`, `gbraid`, `wbraid` → google / cpc); known referrer hosts (Google, Bing, Yahoo, DuckDuckGo → organic; Facebook, Instagram, TikTok, YouTube → social); the other click ids (default `fbclid` → facebook / social); any other external host (host / referral); direct / none.
- **Attribution.** A cart gets `meta.traffic_source` (`visit_id`, `source`, `medium`, `campaign`) from the current visit when a product is first added to it, once (first touch). An empty cart, such as the one `CartSessionManager` creates after a completed order, gets no source, so the report does not count it. Orders keep it through `FillOrderFromCart` (whole cart meta copy) and split orders through `SplitOrder`.
- **Traffic sources report** (`Lunar\Analytics\Traffic\Filament\Pages\TrafficSourcesPage`, Analytics group) for admins and staff with `analytics:traffic-sources`: for a period (default: the last 30 days) visit, cart and order totals, order value, order rate (orders with a source per visit, with a note that unrecognised crawlers count as visits and lower it) and cart order rate (orders with a source per cart with a source); visits by source; visits over time (per day, week or month); per source and medium visits, carts, placed reportable orders, share of the period's orders, order value and order rate, with orders without a source as "Unknown" (its share of orders included, so the shares add up to 100%, allowing for rounding); the most visited landing pages. Visits and carts whose orders all have a status excluded from reports (for example `test-order`) are left out of every figure, by the orders' current status; visits and carts without orders still count. Unlike the dashboard, a split order counts once, as its original on its placement date and with its value, while one of its new orders counts.
- **Order pages.** Admins and staff with `analytics:traffic-sources` see each order's traffic source as a badge, named in words ("Google · Organic search", "Google · Paid ad", "Facebook · Social", "Direct", "Unknown" without a source): a toggleable "Traffic source" column in the order list, after the customer type, with the campaign as tooltip, and a "Traffic source" section on the order page, directly above "Additional info" (below Tags and Personalization), in place of an order summary entry. The section shows the badge and each stored detail that has a value: the campaign, and from the order's visit the referrer host, the landing page as a link to the storefront page (new tab) and when the visit started. It reads the visit with one query; without a visit row it shows only the badge and the campaign. The raw `traffic_source` no longer appears under "Additional info" for anyone. The report's visits by source and funnel table name sources and mediums the same way. `AnalyticsPlugin` adds both extensions, so panels without it are unchanged.
- **Conversion recording** (`src/Conversions/`). `Lunar\Analytics\Conversions\Services\ConversionEventRecorder` records the purchase funnel steps the storefront reports, one `lunar_conversion_events` row each (type, cart id, time; no user, customer, email, IP, user agent, session id, products, quantities or prices): `addToCart(Cart $cart)` records an add to cart, and the cart's start (`cart_started`) at its first add, so a cart only starts once a product is added to it; `beginCheckout(Cart $cart)` records the cart's checkout start (`begin_checkout`) once per cart. Cart line changes the storefront does not report (quantity changes on the cart page, guest cart merges on login, admin order splits) record nothing. Nothing is recorded in the admin panel, while a staff member is logged in, or for an unsaved cart. Recording does not depend on consent, sets no cookie and never interrupts the shopper: a failed insert is reported and ignored. The figures therefore differ from GA4: shoppers without consent or with ad blockers are counted, checkouts count once per cart instead of on every page load, and reorders count as adds to cart.
- **Conversions report** (`Lunar\Analytics\Conversions\Filament\Pages\ConversionsPage`, route `analytics/conversions`, Analytics group) for admins and staff with the new `analytics:conversions` permission (`analytics:traffic-sources` does not open it): for a period (default: the last 30 days) adds to cart, carts (cart starts), checkouts (checkout starts) and purchases; the checkout rate (checkouts per cart), the purchase rate (purchases from tracked carts per checkout) and the cart purchase rate (purchases from tracked carts per cart), shown as "—" when the divisor is 0; the four steps as a funnel chart; and the four steps over time (per day, week or month, as the traffic report's visits). Both charts show only the purchases from tracked carts. Purchases are the placed orders that count, whatever their traffic source, so the page shows the same number as the Traffic sources report's orders. The stat also shows how many of them come from tracked carts (carts with a recorded conversion event), and only those divide the purchase rates, as the traffic report's rates use only orders with a source. Events of carts whose orders all have a status excluded from reports (for example `test-order`) are left out. The rates compare period totals, so they can exceed 100% when carts were started before the period. Orders whose carts were filled before recording was switched on still count as purchases but do not raise the purchase rates.
- **Shared report code.** The period filter (`Filament\Concerns\HasPeriodFilters`), the day/week/month grouping (`Reports\ReportPeriod`) and the order-counting rules (`Reports\CountedOrders`) moved out of the traffic classes; the Traffic sources report's figures do not change. The filter labels moved from `lunarpanel.analytics::traffic.filters.*` to `lunarpanel.analytics::plugin.filters.*`.

#### 🌍 Environment variables

- `ANALYTICS_TRAFFIC_ENABLED` (default `false`): switches visit recording and cart stamping on. Set it to `true` to start recording.
- `ANALYTICS_CONVERSIONS_ENABLED` (default `false`): switches conversion event recording on, independently of `ANALYTICS_TRAFFIC_ENABLED`. Set it to `true` to start recording; set it back to `false` to stop at once (stored events stay in the report).

#### ⚙️ New/modified configs

- `config/lunar/analytics.php`, section `traffic`:
  - `enabled` (`ANALYTICS_TRAFFIC_ENABLED`);
  - `classifier`: class implementing `ClassifiesTrafficSource`, to replace the rules;
  - `referrer_hosts`: host → source / medium (an entry matches the host and its subdomains; a trailing `.*` matches any one- or two-label suffix);
  - `click_ids`: query parameter → source / medium, with `before_referrer`.
- `config/lunar/analytics.php`, section `conversions`:
  - `enabled` (`ANALYTICS_CONVERSIONS_ENABLED`).

#### 💻 Host responsibilities

- Run `php artisan migrate` to create `lunar_traffic_visits` and the `analytics:traffic-sources` permission. No role is created; grant the permission to the development and marketing staff. The permission opens the report and also shows the traffic source badges on the order list and order page.
- Register `Lunar\Analytics\AnalyticsPlugin` on the Lunar panel (`minic/lunar-frontend` does this).
- Set `ANALYTICS_TRAFFIC_ENABLED=true` to start recording. Recording is off by default: until the variable is set, no visits are recorded, new carts get no source, the report stays empty and the order badges show "Unknown".
- Attach `Lunar\Analytics\Traffic\Http\Middleware\RecordTrafficVisit` to the storefront page routes as route middleware, so it runs inside `StartSession` (the session must be readable and writable before it is saved). `minic/lunar-frontend` does this. It records after the response, only for 200 HTML GET page views. HTML served from an edge or full-page cache never reaches Laravel and is not recorded.
- Run `php artisan migrate` to create `lunar_conversion_events` and the `analytics:conversions` permission. No role is created; grant the permission to the marketing staff.
- Run `php artisan migrate` to add `confirmed_at` to `lunar_traffic_visits`; the migration marks the stored visits confirmed at their creation time.
- Include the presence script in the storefront layout, before `</body>`: `@include('lunar.analytics::traffic.presence-script', ['nonce' => $cspNonce])`, passing the CSP nonce when the shop uses one (`connect-src 'self'` must allow the call). It renders only while the session has no visit. Without it, visitors who leave after one page are not counted. `minic/lunar-frontend` does this.
- Schedule `php artisan model:prune --model="Lunar\Analytics\Traffic\Models\TrafficVisit"` daily to delete unconfirmed visits older than 30 days. `minic/lunar-frontend` does this.
- Call `app(ConversionEventRecorder::class)->addToCart($cart)` after each successful add to cart the shopper makes (product page, product card, gift selection, wishlist, reorder), and not when the add is refused. Call `app(ConversionEventRecorder::class)->beginCheckout($cart)` when the checkout page opens for a valid cart (it exists, has items and a guest or user). `minic/lunar-frontend` does this. A host that does not call the recorder shows 0 adds to cart, carts and checkouts, while purchases are still counted.

#### 📦 Published assets

- `php artisan vendor:publish --tag="lunar.analytics.config"`
- `php artisan vendor:publish --tag="lunar.analytics.migrations"`

### Feedback Package

#### ✨ New main features

- New `lunarphp/feedback` package (`Lunar\Feedback\`): stores one score (with an optional comment) per order and feedback type in `lunar_feedback`. The storefront (`minic/lunar-frontend`) collects it; the package owns the table, config, and admin.
- Read-only **Feedback** admin list under Sales (filter by type and score). Admins cannot create, edit, or delete feedback.
- Orders list column and order detail entries for the checkout shopping-experience **Feedback score** (and comment).
- `Order` relations `feedback` (all rows) and `shoppingExperienceFeedback` (checkout type).

#### 🌍 Environment variables

- `FEEDBACK_ENABLED` (default `false`)
- `FEEDBACK_SCALE_MIN`, `FEEDBACK_SCALE_MAX`, `FEEDBACK_THRESHOLD`

#### ⚙️ New/modified configs

- `config/lunar/feedback.php`

#### 💻 Host responsibilities

- Run `php artisan migrate` to create `lunar_feedback`.
- Register `Lunar\Feedback\FeedbackPlugin` on the Lunar panel only when `config('lunar.feedback.enabled')` is true (`minic/lunar-frontend` does this). The order list / order detail extensions are skipped while the flag is off.

#### 📦 Published assets

- `php artisan vendor:publish --tag="lunar.feedback.config"`
- `php artisan vendor:publish --tag="lunar.feedback.migrations"`

### Admin Package

#### ✨ AI assistant creates discounts

- The admin AI assistant gets a `create_discount` write tool (`Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool`). It needs the write tools release of `minic/laravel-ai-assistant` and stays off until an administrator turns on **Allow the assistant to make changes** on the AI Assistant settings page. It is offered to staff with `sales:manage-discounts` (administrators always) and creates a discount only after the staff member approves its summary in the chat. Every call writes an `ai-assistant` activity log entry. See `docs/ai-assistant.md`.
- Discounts it creates get the new `lunar_discounts.created_by_ai` column (boolean, default false, cast on `Discount`), and the admin discount list shows a sortable **AI** badge column for them.
- The discount tool's audit logger and argument readers moved to `Lunar\Admin\Support\AiAssistant` (`AiToolAuditLogger`, which replaces `AiDiscountAuditLogger`, and `Concerns\ReadsToolArguments`). The discount tool's behaviour and audit entries do not change.

#### ✨ AI assistant creates collections

- The admin AI assistant gets a `create_collections` write tool (`Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CreateCollectionsTool`), registered next to `create_discount`. Like the other write tools, it stays off until an administrator turns on **Allow the assistant to make changes** on the AI Assistant settings page, is offered to staff with `catalog:manage-collections` (administrators always), and creates collections only after the staff member approves their summary in the chat. One request creates a numbered tree of new collections and subcollections, under an existing collection or at the root of a collection group, with every name in every shop language. It also fills the shop's translatable text collection attributes by handle (Lunar's `description`; lunar-frontend's `heading` and SEO texts), giving every required one for each new collection and keeping each attribute's `validation_rules` per language, in characters; a request that fills attributes creates at most 10 collections. Toggles and other attribute types are left unset, as in the admin. New collections are visible and shown in the header menu as when created in the admin, unless the staff member asks otherwise. The request can also give when they become and stop being available (`starts_at`, `ends_at`, in `app.timezone`), which the tool sets on the default channel and customer group pivots, as the Availability page does. Every call writes an `ai-assistant` activity log entry. See `docs/ai-assistant.md`.
- Collections it creates get `lunar_collections.created_by_ai` (see the Core package), and the collection group's tree and the collection edit page header show an **AI** badge for them.
- `ReferenceResolver` moved from `Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount` to `Lunar\Admin\Support\AiAssistant` and also resolves collection groups. `TranslatedTexts` moved from `Lunar\Content\Support\AiAssistant` to `Lunar\Admin\Support\AiAssistant`. Both now throw the new `Lunar\Admin\Support\AiAssistant\InvalidToolRequest`. The discount and content tools' behaviour does not change; update any code that imports these classes from their old namespaces.

#### 💻 Host responsibilities

- Run `php artisan migrate` to add `lunar_discounts.created_by_ai`.
- Republish the AI assistant package migrations and run them (`php artisan vendor:publish --tag=laravel-ai-assistant-migrations`, then `php artisan migrate`) to add `ai_assistant_settings.write_tools_enabled`. Without the column, saving the AI Assistant settings page fails.

### Content Package

#### ✨ AI assistant creates announcements and popups

- The admin AI assistant gets two write tools, `create_announcement` and `create_popup` (`Lunar\Content\Support\AiAssistant\CreateAnnouncementTool`, `CreatePopupTool`). `ContentPlugin` registers each one while its resource is enabled (`lunar.content.resources.announcement`, `lunar.content.resources.popup`). Like `create_discount`, they stay off until an administrator turns on **Allow the assistant to make changes** on the AI Assistant settings page, are offered to staff with `content:manage` (administrators always), and create a record only after the staff member approves its summary in the chat. Every text is given in every shop language: the assistant translates the default language itself, and the summary shows each translation. A popup summary notes the active popups that share pages and dates with the new one and which of them the storefront shows (it shows one popup per page), and whether a discount uses the popup's discount code. Every call writes an `ai-assistant` activity log entry. See `docs/ai-assistant.md`.
- New column `content_blocks.created_by_ai` (boolean, default false, cast on `ContentBlock`, not fillable). It marks the content blocks the assistant created; admin forms never set or change it. The admin Announcements and Popups lists show a sortable **AI** badge column for them.

#### ⚠️ Behavior changes

- `ContentBlockObserver` handles its events after commit (`ShouldHandleEventsAfterCommit`): a save or delete inside a database transaction (such as the AI assistant's) clears the storefront content cache (`content.announcements`, `content.popups`, ...) once the transaction commits, not before. A storefront request made while the transaction is still open can therefore no longer cache the old list for `announcement_cache_ttl` seconds. Outside a transaction, as on the Content admin pages, the cache is still cleared at once.

#### 💻 Host responsibilities

- Run `php artisan migrate` to add `content_blocks.created_by_ai` (hosts that disable Lunar migrations publish them first with `php artisan vendor:publish --tag="lunar.content.migrations"`).

### Core Package

#### ✨ Free shipping discounts

- Advanced amount off discounts have a **Free shipping** toggle (`data.free_shipping`). It works with a coupon code (free shipping when the coupon qualifies) or without one (free shipping when any cart line is eligible). The percentage or fixed value may be left empty for a shipping-only discount. Buy X Get Y has no toggle.
- A cart with free shipping charges every shipping option at 0. New runtime cart properties: `freeShippingDiscount` (the recorded discount, coupon first) and `shippingDiscountTotal` (the waived amount). The order shipping line keeps the option price in `unit_price` and stores the waived amount in `discount_total`; `Order::shipping_discount_total` sums it.
- A shipping-only discount gets a 0 entry in the cart and order discount breakdown, so `markAsUsed()` counts the order as one use and a shipping-only coupon is the order's `appliedCoupon`.

#### ✨ Product videos

- Products get a second media collection, `videos` (`lunar.media.videos.collection`), registered by the new `Lunar\Base\ProductMediaDefinitions` (extends `StandardMediaDefinitions`). The `images` collection and its conversions are unchanged. Videos are MP4 or WebM up to 50 MB by default, stored on the media disk as uploaded, without transcoding.
- A video can have an optional poster image, stored as its WebP `poster` conversion (`getUrl('poster')`, `hasGeneratedConversion('poster')`). It is never extracted from the video: Spatie only creates it itself if `php-ffmpeg` is installed, which would also overwrite uploaded posters on `media-library:regenerate`.
- Model API: `Product::videos()`, `ProductVariant::videos()` (the variant's videos in pivot order, through the `media_product_variant` pivot) and `ProductVariant::generalVideos()` (the product videos assigned to no variant, in product order).
- Admin: the product **Media** page shows a **Videos** table below **Images** (`Lunar\Admin\Support\RelationManagers\VideoMediaRelationManager`). Staff upload a video with a name (default: the product name, also used for the file name as for images) and an optional poster (validated like product images, converted to WebP), edit the name, replace or remove the poster, reorder, open and delete videos. Videos have no Primary toggle. The upload is checked by `Lunar\Admin\Rules\SecureVideoUploadRule` (content type detected from the file, extension, dangerous double extensions, null bytes). Video changes do not dispatch `ModelMediaUpdated`, so Klaviyo does not re-sync the product. Extensions registered for `MediaRelationManager` do not apply to the Videos table.
- Admin: the variant **Media** page shows a **Videos** table below the variant images (`Lunar\Admin\Filament\Resources\ProductVariantResource\RelationManagers\VariantVideosRelationManager`), to attach product videos (with pivot `primary` false), detach and reorder them. The same video can be attached to several variants. The variant image attach list offers only product images.

#### ✨ AI-created collections

- New column `lunar_collections.created_by_ai` (boolean, default `false`, cast on `Collection`). It marks the collections the admin AI assistant's `create_collections` tool created (see the Admin package). Admin forms and tree moves never set or change it, and older code ignores it.

#### ⚠️ Behavior changes

- Order split: new orders keep the original order's `traffic_source` meta (`SplitOrder::COPIED_META_KEYS`), written on carts by the analytics package. An original without it gives new orders without it.
- A 0-value automatic discount (empty or 0 percentage, or a fixed value with no positive amount) no longer hides lower-tier discounts. Products it is limited to now get the next tier's discount in the cart and the catalog.
- Order split targets and other carts with a `shippingOptionOverride` keep the entered shipping price. Staff can enter 0 on a split target to keep free shipping.
- `ProductVariant::images()`, `getThumbnail()` and `generalMedia()` read only the `images` collection, so a video is never a variant's image or display image. `lunar:media:convert-webp` skips the `videos` collection.

#### ⚙️ New/modified configs

- `pipelines.cart` in `config/lunar/cart.php` lists the new stage `Lunar\Pipelines\Cart\ApplyDiscountFreeShipping` directly before `CalculateTax`.
- New `line_match_ignored_meta_keys` in `config/lunar/cart.php` (default `[]`): cart line meta keys that `GetExistingCartLine` leaves out when it compares an add-to-cart's meta with the lines already in the cart (LFP-949). List keys written onto a line after it was added, such as tracking data, so the next add of the same purchasable increases that line instead of creating a duplicate. With the default, matching is unchanged. A missing key in a published config behaves as `[]`.
- `config/lunar/media.php`: `definitions.product` is `Lunar\Base\ProductMediaDefinitions`. Hosts that map `product` to their own class should extend it (lunar-frontend's `ProductMediaDefinitions` does) to get the `videos` collection.
- New `videos` block in `config/lunar/media.php`: `collection` (the video media collection name, default `videos`), `max_file_size` (KB, default `51200`), `accepted_file_types` (default `['video/mp4', 'video/webm']`, checked against the detected content type) and `allowed_file_extensions` (default `['mp4', 'webm']`). A published config without the block uses these defaults. A published `videos` block replaces the whole default block, so it must list every key. Changing `collection` after videos were uploaded hides them until their `media.collection_name` is updated.

#### 💻 Host responsibilities

- Run `php artisan migrate` to add `lunar_collections.created_by_ai` (boolean, default `false`); existing collections stay unmarked.
- Add `Lunar\Pipelines\Cart\ApplyDiscountFreeShipping::class` to the published `pipelines.cart` in `config/lunar/cart.php`, directly before `CalculateTax::class` (or before the host's own tax stage), in whatever order `ApplyDiscounts` and `ApplyShipping` run. Without it, free-shipping discounts are recorded and the storefront labels options "FREE", but shipping is charged.
- The storefront (`lunar-frontend`) labels shipping options and rows from `freeShippingDiscount` and `shippingDiscountTotal`; option prices from `ShippingManifest::getOptions()` are unchanged.
- Product videos above 12 MB need larger upload limits on the host, otherwise the upload fails with a generic error before the shop's video limit is checked. Raise all of them to at least `lunar.media.videos.max_file_size` (50 MB by default):
  - Livewire's temporary upload rule, `temporary_file_upload.rules` in `config/livewire.php` (default `['required', 'file', 'max:12288']`, 12 MB; it applies to every admin upload), for example `['required', 'file', 'max:51200']`;
  - PHP `upload_max_filesize` and `post_max_size` (a little larger than the file);
  - the web server's request body limit (nginx `client_max_body_size`, Apache `LimitRequestBody`).

## ⬆️ From 1.15.1 → 2.0.0

### 📋 Summing up what to do at upgrade

1. Update published config files for Core/Admin and plugin packages.
2. Add new environment variables where needed (Review reminders, Shipping, ERP providers).
3. Run migrations.
4. Seed plugin attributes/data where applicable.
5. Review scheduler entries for Review and ERP sync commands.
6. Re-check published views/config overrides for compatibility.

### Highlights

- New discount type `AdvancedAmountOff`, plus priority-based automatic discounts (variant > product > collection > global) and coupon discounts applied separately.
- New discounted pricing helpers on products/variants, including labels and inc-tax price calculations.
- Cart and order totals now track coupon vs non-coupon discount totals and inc-tax totals separately.
- Optional stock validation with explicit exceptions for out-of-stock and insufficient stock.
- Customer group availability interface and new availability/purchasability scopes for products and collections.
- Review mixins now expose product rating averages and total review counts across variants.
- Shipping service adds AWB helpers and tracking URL generation.

### Admin Package

- Discounts: new `AdvancedAmountOff` UI section, priority helper text, and per-user max uses fields; translations updated (EN/HU/RO).
- Products: table columns for price inc/ex tax and stock labels; availability warnings clarified; translations updated (EN/HU/RO).

### Core Package

#### Discounts

- New discount type `AdvancedAmountOff` with coupon and line-percentage application.
- Discount manager now prioritizes discounts per purchasable and exposes `getDiscountForPurchasable()`.
- Coupon validation supports the new discount type and skips empty discount data.

#### Pricing and totals

- Cart lines now track prices and discounts with and without coupons.
- Cart totals include `subTotalDiscounted`, coupon totals, and inc-tax totals split by coupon vs non-coupon discounts.
- Orders expose coupon totals, discount totals without coupons, and subtotal discounted inc tax.

#### Stock handling

- Optional stock checking via `lunar.cart.stock_check.enabled`.
- New `HasStock` trait and stock validation now accounts for updates and existing cart lines.
- New exceptions: `OutOfStockException` and `InsufficientStockException`.

#### Availability and events

- New `HasCustomerGroupAvailability` interface.
- Products and collections add customer-group availability scopes; products add purchasable scope checks.
- New events: `ProductCreatedEvent`, `ProductUpdatedEvent`, `ProductDeletedEvent`, `DiscountUpdatedEvent`.

#### Shipping and orders

- Orders now calculate package weight in kg (supports g/lbs; throws `UnsupportedWeightUnitException` otherwise).
- Offline payments now return a redirect payload from `initiatePayment()`.
- Shipping service adds AWB storage, download, and tracking URL helpers.

### Review Package

- New product mixin for average rating and total review count across variants.
- Product variant mixin adds name helper and reviewable-variants lookup for orders.

### Blog Package

#### ✨ New main features

- Blog post management with multi-language support.
- Blog categories with hierarchical structure and channel assignments.
- Staff author association for blog posts.
- Attribute-driven blog content (thumbnail, title, content, SEO fields).
- Filament admin integration for blog management.

#### ⚙️ New/modified configs

- `config/lunar/blog.php`

#### 💻 Commands

- `php artisan lunar:seed-blog`

#### 📦 Published assets

- `php artisan vendor:publish --tag="lunar.blog.config"`
- `php artisan vendor:publish --tag="lunar.blog.migrations"`

### Review Plugin Package

#### ✨ New main features

- Customer reviews with ratings, images, moderation workflow and multi-language support.
- Review support for product variants and channels.
- Review request email system with first/second reminder delays.
- Model mixins on product variants/channels for review stats.
- Review lifecycle events (`created`, `updated`, `deleted`) and policy integration.

#### 🌍 Environment variables

- `REVIEW_UPLOAD_DISK`
- `REVIEW_MAX_FILES`
- `ORDER_STATUS_FOR_REVIEW_REMINDER`
- `FIRST_REMINDER_DELAY_MINUTES`
- `SECOND_REMINDER_DELAY_MINUTES`

#### ⚙️ New/modified configs

- `config/lunar/review.php`

#### 💻 Commands

- `php artisan lunar:seed-review`
- `php artisan review:request-email`

#### 📦 Published assets

- `php artisan vendor:publish --tag="lunar.review.config"`
- `php artisan vendor:publish --tag="lunar.review.migrations"`

### Shipping Package

#### ✨ New main features

- Multi-provider shipping integration (Sameday, DPD, Pickup, In-house).
- AWB generation and AWB document handling.
- Locker support with county/city/locker synchronization.
- Admin order integration for AWB visibility/download.

#### 🌍 Environment variables

- `SHIPPING_ENABLED`
- `SHIPPING_LOCKER_ENABLED`
- `SHIPPING_CONTACT_EMAIL`
- `SHIPPING_AWB_GENERATION_STATUS`
- Provider-specific variables for Sameday/DPD/Pickup/In-house.

#### ⚙️ New/modified configs

- `config/lunar/shipping.php`
- `config/lunar/shipping/sameday.php`
- `config/lunar/shipping/dpd.php`
- `config/lunar/shipping/pickup.php`
- `config/lunar/shipping/inhouse.php`

#### 💻 Commands

- `php artisan migrate`
- `php artisan lunar:sync-shipping-counties`
- `php artisan lunar:sync-shipping-cities`
- `php artisan lunar:sync-shipping-lockers`

#### 📦 Published assets

- `php artisan vendor:publish --tag="lunar.shipping.config"`
- `php artisan vendor:publish --tag="lunar.shipping.migrations"`

### ERP Package

#### ✨ New main features

- Multi-provider ERP integration (Magister, Smartbill).
- Product/order status/stock/locality/attribute synchronization.
- ERP order sending and invoice/billing support.
- Scheduled sync commands via configurable cron expressions.

#### 🌍 Environment variables

- `ERP_ENABLED`
- `ERP_SYNC_PRODUCTS_SCHEDULE`
- `ERP_SYNC_ORDERS_SCHEDULE`
- `ERP_SYNC_STOCK_SCHEDULE`
- `ERP_SYNC_LOCALITIES_SCHEDULE`
- `ERP_SYNC_ATTRIBUTES_SCHEDULE`
- Provider-specific variables for Magister/Smartbill.

#### ⚙️ New/modified configs

- `config/lunar/erp.php`
- `config/lunar/erp/magister.php`
- `config/lunar/erp/smartbill.php`

#### 💻 Commands

- `php artisan erp:sync-products`
- `php artisan erp:sync-order-statuses`
- `php artisan erp:sync-stock`
- `php artisan erp:sync-localities`
- `php artisan erp:sync-attributes`

#### 📦 Published assets

- `php artisan vendor:publish --tag="lunar.erp.config"`
- `php artisan vendor:publish --tag="lunar.erp.migrations"`

### File Changes

#### Added

- packages/core/src/Base/HasCustomerGroupAvailability.php
- packages/core/src/Base/Traits/HasDiscount.php
- packages/core/src/Base/Traits/HasStock.php
- packages/core/src/DiscountTypes/AdvancedAmountOff.php
- packages/core/src/Events/DiscountUpdatedEvent.php
- packages/core/src/Events/ProductCreatedEvent.php
- packages/core/src/Events/ProductDeletedEvent.php
- packages/core/src/Events/ProductUpdatedEvent.php
- packages/core/src/Exceptions/InsufficientStockException.php
- packages/core/src/Exceptions/OutOfStockException.php
- packages/core/src/Exceptions/UnsupportedWeightUnitException.php
- packages/review/src/Mixins/ProductMixin.php

#### Deleted

- None

#### Modified

- packages/admin/resources/lang/en/discount.php
- packages/admin/resources/lang/en/product.php
- packages/admin/resources/lang/hu/discount.php
- packages/admin/resources/lang/hu/product.php
- packages/admin/resources/lang/ro/discount.php
- packages/admin/resources/lang/ro/product.php
- packages/admin/src/Filament/Resources/DiscountResource.php
- packages/admin/src/Filament/Resources/ProductResource.php
- packages/core/config/cart.php
- packages/core/src/Actions/Carts/CreateOrder.php
- packages/core/src/Base/Casts/DiscountBreakdown.php
- packages/core/src/Base/DiscountManagerInterface.php
- packages/core/src/Base/Validation/CouponValidator.php
- packages/core/src/Managers/DiscountManager.php
- packages/core/src/Models/Cart.php
- packages/core/src/Models/CartLine.php
- packages/core/src/Models/Collection.php
- packages/core/src/Models/Discount.php
- packages/core/src/Models/Order.php
- packages/core/src/Models/OrderLine.php
- packages/core/src/Models/Product.php
- packages/core/src/Models/ProductVariant.php
- packages/core/src/PaymentTypes/OfflinePayment.php
- packages/core/src/Pipelines/Cart/Calculate.php
- packages/core/src/Pipelines/Cart/CalculateLines.php
- packages/core/src/Validation/CartLine/CartLineStock.php
- packages/review/src/Mixins/ProductVariantMixin.php
- packages/review/src/ReviewServiceProvider.php
- packages/shipping/src/Services/ShippingService.php
- packages/table-rate-shipping/resources/lang/en/relationmanagers.php
- packages/table-rate-shipping/resources/lang/hu/relationmanagers.php
- packages/table-rate-shipping/resources/lang/ro/relationmanagers.php

## Admin Package

### Field Types Enhancements

#### File Field Type

- **Storage Disk Configuration**: Added ability to configure which storage disk to use for file uploads (`disk` option)
- **Directory Configuration**: Added ability to specify upload directory (`directory` option)
- Translations added for new configuration options in all supported languages

#### TranslatedText Field Type

- **Disable Richtext Toolbar**: New option to disable the richtext editor toolbar while keeping richtext functionality (`disable_richtext_toolbar`)
- Useful for fields that need simple multi-line text with limited formatting

## Core Package

### Field Types Configuration

#### File Field Type

- Configuration schema updated to support `disk` and `directory` options
- Schema validation added for new string-type configuration fields

#### TranslatedText Field Type

- Configuration schema updated to support `disable_richtext_toolbar` option
- Allows fine-grained control over editor behavior

### URL Generator

Major improvements to the URL generator system:

- **Multi-language Support**: URL generation now supports multiple languages with per-language slug generation
- **Language Context**: Added `setLanguage()` and `getLanguage()` methods for language-specific URL handling
- **Attribute-based Generation**: New `generateUrlsForAttribute()` method generates URLs for all configured languages
- **Simple Property Support**: When a model has a simple `name` property, URL is generated only for the default language
- **Attribute Support**: When a model has translatable attributes (in `attribute_data`), URLs are generated for all languages using `translateAttribute()`
