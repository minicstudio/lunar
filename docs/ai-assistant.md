# AI Assistant

The Lunar admin panel bundles the [`minic/laravel-ai-assistant`](https://github.com/minicstudio/laravel-ai-assistant)
package and registers it with Filament 3 / Livewire 3 compatible, permission-gated pages. It lives in
the `admin` package (`packages/admin`) and is wired into the default Lunar panel automatically — no
per-project registration is required. It adds three things to the admin panel:

- **AI Assistant Settings** page — choose provider/model, persona, chat appearance, and tools.
- **AI Assistant Chat** page — full-page chat.
- **Floating chat bubble** — bottom-right of every admin screen.

## Where it lives

| Concern | Location |
| --- | --- |
| Filament pages | `packages/admin/src/Filament/Pages/AiAssistant{Chat,Settings}Page.php` |
| Panel plugin (registers pages + gated bubble) | `packages/admin/src/Filament/AiAssistantPlugin.php`, added in `LunarPanelManager::defaultPanel()` |
| Permissions state | `packages/admin/database/state/EnsureAiAssistantPermissions.php` (runs on `migrate`) |
| Settings view | `packages/admin/resources/views/filament/ai-assistant/settings.blade.php` |
| Conversation history trait | `Minic\LaravelAiAssistant\Traits\HasAiConversations` on `Lunar\Admin\Models\Staff` |
| Create discount write tool | `packages/admin/src/Support/AiAssistant/Tools/CreateDiscount/`, registered by `LunarPanelProvider::registerAiAssistantTools()` |
| Create collections write tool | `packages/admin/src/Support/AiAssistant/Tools/CreateCollections/`, registered by `LunarPanelProvider::registerAiAssistantTools()` |
| Shared write tool code | `packages/admin/src/Support/AiAssistant/` (`AiToolAuditLogger`, `Concerns\ReadsToolArguments`, `ReferenceResolver` for records named by name, handle, SKU, email or `id:<n>`, `TranslatedTexts` for `code=text` texts in every shop language, and `InvalidToolRequest`, which both throw) |
| Create announcement and popup write tools | `packages/content/src/Support/AiAssistant/`, registered by `ContentPlugin::register()` for each enabled Content resource |

## Permissions

Created idempotently by `EnsureAiAssistantPermissions` (a Lunar migration state), shown
in **Settings → Staff** grouped under `ai`:

| Permission | Grants access to |
| --- | --- |
| `ai:manage-settings` | The AI Assistant **Settings** page |
| `ai:chat` | The AI Assistant **Chat** page and the floating **chat bubble** |

Administrators always pass (Lunar's `Gate::after`). The chat page and bubble additionally depend on
the corresponding toggles in the AI Assistant settings. The [Create discount](#create-discount-tool)
tool also needs `sales:manage-discounts`, the [Create collections](#create-collections-tool) tool needs
`catalog:manage-collections`, and the [Create announcement and popup](#create-announcement-and-popup-tools)
tools need `content:manage`.

## Setup

```bash
# 1. Run composer update
composer update

# 2. Publish the package migrations and assets.
php artisan ai-assistant:install

# 3. The Laravel AI SDK config holds provider API keys.
php artisan vendor:publish --tag=ai-config

# 4. Publish the Laravel AI SDK migrations.
php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider"

# 5. Run migrations — creates the table AND the ai:manage-settings / ai:chat permissions.
php artisan migrate
```

Set the provider key in `.env` (e.g. `GEMINI_API_KEY=...`, read by `config/ai.php`) and run a queue
worker (`php artisan queue:work`) — chat responses are processed on a queue.

Shops that installed the assistant before write tools existed must republish the package migrations
and run them when they upgrade, which adds `ai_assistant_settings.write_tools_enabled`. Lunar always
registers a write tool, so the settings page shows the write tools switch, and saving the page fails
until the column exists:

```bash
php artisan vendor:publish --tag=laravel-ai-assistant-migrations
php artisan migrate
```

## Create discount tool

The assistant can create a discount from a chat request such as "15% off the Summer collection until
the end of August, coupon SUMMER15". It only creates discounts; it cannot change or delete them.

**Turning it on.** The tool is off until an administrator turns on **Allow the assistant to make
changes** in the Tools section of the AI Assistant settings page. The switch covers every write tool
and is stored as `write_tools_enabled`. The tool is then offered to staff with `ai:chat` and
`sales:manage-discounts`; administrators always pass.

**Approve or Reject.** The tool first checks the request and resolves every record it names. A
missing, invalid or ambiguous setting (for example two collections named "Sale") is sent back to the
assistant, which asks the staff member. A record can be named by its name, SKU, handle, email or
`id:<n>`. A bare number is also read as an ID, so it is ambiguous when another record's name, SKU or
searched text contains it. A valid request shows a summary in the chat with **Approve**
and **Reject**: every setting, the defaults marked `(default)`, and each resolved record with its ID.
Nothing is written until the staff member clicks Approve. Approve creates the discount only if it
would still match the summary; otherwise nothing is created and the assistant asks again. The result
links the discount's admin page.

**What it creates.** Advanced Amount Off discounts (a percentage, fixed amounts per currency or free
shipping, with product, variant, collection and brand limitations and exclusions) and Buy X Get Y
discounts (conditions and rewards), with an optional coupon, usage limits, minimum cart amounts,
dates, priority, the stop setting, channels, customer groups and customers. Settings the request
leaves out get defaults:

| Setting | Default |
| --- | --- |
| Handle | From the name, made unique |
| Starts | When created |
| Ends | No end |
| Priority | 1 |
| Stop other discounts | No |
| Channels | The shop's only channel |
| Customer groups | The shop's only customer group |
| Customers | All customers |
| Limitations | None: the discount applies to every product |

**Channels and customer groups.** When the request names no channel and the shop has several, the
tool sends back every channel with its ID, and the assistant asks which ones to use ("all of them"
is a valid answer). Customer groups work the same way. A shop with one channel and one customer
group is never asked. The discount is enabled in the chosen channels, enabled and visible for the
chosen customer groups, and disabled in every other one. There is no customer group for "logged-in
customers": a per-customer usage limit already keeps guests out, because Lunar applies such a
discount only to a cart with a logged-in customer, so the assistant does not ask for one.

The discount is stored as the admin discount pages store it, and the storefront resync runs as when
staff change a discount's channel availability (`ModelChannelsUpdated`).

**AI badge.** Discounts the tool creates have `created_by_ai` set on `lunar_discounts`. The admin
discount list shows an **AI** badge for them in a column of its own, which can be sorted to list them
first. Discounts created in any other way have no badge.

**Activity log.** Every call writes an activity log entry with log name `ai-assistant`: the staff
member as causer, the step (`prepare` or `execute`) as event, the outcome (`requested`, `created`,
`invalid`, `denied` or `failed`) as description, and the created discount as subject. Its properties
hold the staff member's chat message, the conversation and tool call IDs, the tool arguments, and the
summary or the message returned to the assistant. The discount's own `lunar` activity entries name
the staff member as causer, as for a discount created in the admin. A rejected request writes no
entry; the rejection is kept with the conversation.

## Create collections tool

The assistant can create collections (product categories) from a chat request such as "a Gifts
collection with For him and For her under it" or "add Sneakers under Shoes, but keep it out of the
menu". One request creates a whole tree of new collections, under an existing collection or at the
root of a collection group. The tool (`create_collections`) only creates: it cannot change, move or
delete existing collections.

**Turning it on.** The tool follows the same **Allow the assistant to make changes** switch as the
discount tool and has no toggle of its own. It is offered to staff with `ai:chat` and
`catalog:manage-collections`; administrators always pass.

**The numbered tree.** The assistant numbers the new collections as an outline: `1` and `2` are
top-level, `1.1` and `1.2` are subcollections of `1`, and `1.1.1` is a subcollection of `1.1`, at any
depth. Each name is one `number:code=name` entry per collection and shop language, such as
`1.1:en=For her`. Siblings are created in the order of their numbers. One request creates at most 50
collections, or at most 10 when it fills attributes, so the summary stays readable. A name is at most
255 characters.

**Languages and translation.** As for the content tools, every name is given in every shop language,
each written in its own language whatever language the staff member wrote in: the assistant
translates the staff member's wording into every other shop language itself, the default one
included, and the tool refuses a name that lacks a shop language, so the summary shows every
translation for approval. Each language gets its storefront URL from its name, as for a collection
created in the admin.

**Attributes.** Besides the name, the tool fills the shop's collection attributes of type
`TranslatedText`, by handle: one `number:handle:code=text` entry per collection, attribute and
language, such as `1:heading:en=Gifts for every occasion`. It reads them from the shop, so they differ
per shop: Lunar installs `description`, and lunar-frontend shops add `heading` and the SEO texts
`collection-meta-title`, `collection-meta-description` and `collection-meta-keywords`. The tool
description gives the assistant each one's handle, admin name and group, whether it is required,
whether it takes Markdown, its limits and its help text. Toggles (such as `fixed-url`) and other
attribute types are not filled: they stay as for a collection created in the admin.

- **Required attributes** are written by the assistant for every new collection in every shop
  language, worded from the collection's name and what the staff member said. Optional ones, such as
  the description, are given only when the staff member asks for them. Each attribute is written for
  its own purpose, as its help text describes, without repeating the name: a heading, for example, is
  a short marketing line of its own.
- **Limits.** Every name and text must pass its attribute's validation rules (such as `min:30|max:60`
  on the SEO title) in each language, as one text with its length counted in characters, so an
  accented letter counts once. A text that breaks them is refused with its length and the limit, for
  example `Collection 1, collection-meta-title (hu): 72 characters, at most 60 allowed`, and the
  assistant rewrites it.
- **Rich text.** An attribute the admin edits with a rich text editor (`richtext` or
  `disable_richtext_toolbar` in its configuration), such as the description, takes Markdown with
  paragraphs, bold, italic, lists and links. It is stored as HTML, and its rules check that HTML; HTML in
  the text is escaped, and links that are not safe lose their address. Other attributes are plain text.
- **No invented facts.** The assistant may word the names, headings, SEO texts and descriptions from
  the names and what the staff member said, but asks for facts such as prices, discounts, codes or
  dates instead of inventing them.

**Parent and group.** With a parent, the new top-level collections go under that existing collection,
after its subcollections, and into its collection group. A parent is named by its name or `id:<n>`;
when the name matches several collections, the tool sends back each one with its path and ID, and the
assistant asks which one is meant. Without a parent, the new collections become root collections of a
collection group, after its existing roots: the shop's only group by default. When the shop has
several groups, the tool lists them and the assistant asks which one to use (named by its name, handle
or `id:<n>`).

**Availability period.** The request can say when the new collections become available (`starts_at`)
and when they stop being available (`ends_at`), for example "from tomorrow" or "for one week". Each is
`YYYY-MM-DD` or `YYYY-MM-DD HH:MM` in the shop timezone (`app.timezone`), read as for the discount
tool: a date alone starts at the beginning of that day, or ends at the end of that day. The tool
description gives the assistant the timezone and today's date and weekday, so it turns relative dates
into exact ones; it leaves the dates out unless the staff member gives them. The tool sets the start
and end on the default channels and customer groups that show the collections, as the Availability
page stores them, so the storefront shows the collections only within the period. Other channels and
customer groups keep what Lunar gives a new collection. Hidden collections are in no channel, so they
take no dates. The storefront caches its header menu for up to an hour, so a scheduled collection can
appear in it, or leave it, up to an hour after its start or end, as with dates set on the
Availability page.

**Approve or Reject.** As for discounts, the tool checks the request first, and a valid request shows
a summary in the chat with **Approve** and **Reject**: the parent or group, storefront visibility,
channels, customer groups, the start and end dates (for visible collections) and Display in header,
with the defaults marked `(default)`; then each new collection by number, with its name and every
given attribute in every language, in the edit page's order and labelled with the attribute's admin
name (after its group's name, such as `SEO › Title`, when it is not in the name's group); then the
notes. Nothing is written until the staff member clicks Approve. Approve creates the collections only
if they would still match the summary: when the parent was deleted, a collection with the same name
was created under it in the meantime, or the given end has passed, nothing is created and the
assistant gets the reason or the new summary for approval. All the collections of a request are
created together or not at all. The result lists each new collection with its path, its ID and a link
to its admin page.

**What it asks about.** The tool refuses, and the assistant asks or corrects itself, when:

- the names are missing, or a names entry is not `number:code=text`;
- a name or attribute text lacks a shop language, or a name is longer than 255 characters;
- a subcollection's number has no new collection above it (`2.1` without `2`; collections under an
  existing collection are numbered `1`, `2`, ... and the collection goes in the parent);
- an attributes entry is not `number:handle:code=text`, or is given for a number that has no name;
- an attribute is not one the tool fills: the shop's collections do not have it, it is not a
  translated text (such as a toggle), or it is the name (the refusal lists the attributes it fills);
- a new collection lacks a required attribute (one refusal per collection names all it lacks);
- a name or text breaks its attribute's validation rules;
- two new collections under the same parent have the same name in a language, ignoring case and
  repeated spaces;
- the request has more than 50 collections, or more than 10 when it fills attributes;
- the parent or group matches no record or several;
- no group is named and the shop has several, or the shop has no collection group;
- the named group is not the parent's group;
- a start or end is not `YYYY-MM-DD` or `YYYY-MM-DD HH:MM`, the end is not after the start (or after
  now when no start is given), or the end has already passed;
- a start or end is given for hidden collections (the assistant asks whether they should be hidden,
  or available from that date);
- the shop's collection `name` attribute is not a translated text (the tool cannot be used).

Every problem of a request is reported at once. Settings that have a default are never asked about.

**Same name.** When a new top-level collection has the name, in any language, of an existing
collection under the same parent or at the root of the same group (ignoring case and repeated spaces),
the summary notes that collection by path and ID, and the assistant points it out. The note does not
prevent approval.

**Defaults.** Settings the request leaves out get the values of a collection created in the admin:

| Setting | Default |
| --- | --- |
| Collection group | The shop's only collection group (root collections only) |
| Storefront | Visible: enabled from now in the default channels, enabled and visible for the default customer groups. When the staff member asks for hidden collections, they are disabled in every channel, to be enabled later in the admin |
| Start Date | When created (visible collections only) |
| End Date | No end (visible collections only) |
| Display in header | Yes, for every customer group of the collection |
| Optional text attributes (such as the description) | None, unless the staff member asks for them |
| Other attribute types (such as the Fixed URL toggle) | Unset, as in the admin |

The storefront resync runs for each new collection after it is saved, as when staff change a
collection's channel availability (`ModelChannelsUpdated`).

**AI badge.** Collections the tool creates have `created_by_ai` set on `lunar_collections`. The
collection group's tree shows an **AI** badge next to their name, and their edit page shows it in its
header, with the tooltip "Created by the AI assistant". Moving or editing a collection in the admin
keeps its mark; collections created in any other way have no badge.

**Activity log.** Every call writes the same `ai-assistant` activity log entry as the discount tool,
with `create_collections` as the tool and the first new collection, the top of the new tree, as
subject. The result in its properties lists every created collection with its ID. Collections have no
activity log of their own.

## Create announcement and popup tools

The assistant can create a storefront announcement, the banner bar above the header, or a popup from
a chat request such as "a red banner on top: free shipping over 300 lei until Sunday" or "a popup on
the product pages with the code WINTER10". The tools (`create_announcement`, `create_popup`) live in
the Content package. They only create; they cannot change or delete existing announcements or popups.
Hero slides are not covered.

**Turning them on.** The tools follow the same **Allow the assistant to make changes** switch as the
discount tool and have no toggle of their own. `ContentPlugin` registers each tool only while its
resource is enabled (`lunar.content.resources.announcement`, `lunar.content.resources.popup`), so a
panel without the Content plugin has no content tool. They are offered to staff with `ai:chat` and
`content:manage`; administrators always pass.

**Languages and translation.** Every text is given in every shop language, each written in its own
language whatever language the staff member wrote in: the staff member's wording goes only under the
language it is written in, and the assistant translates it into every other shop language itself,
the default one included; the tool refuses a text that lacks a shop language, so the summary always shows every
translation for approval. The assistant may word titles, texts and labels from the staff member's
description, but must not invent facts: link and button addresses, discount codes, dates and amounts
come from the staff member, or the assistant asks for them.

**Approve or Reject.** As for discounts, the tool checks the request first, and a valid request shows
a summary in the chat with **Approve** and **Reject**: every setting, each text as one line per
language (in Markdown, as the assistant wrote it), the defaults marked `(default)`, and the notes
below. Nothing is written until the staff member clicks Approve, and Approve creates the record only
if it would still match the summary; when another popup or a discount changed in the meantime, the
assistant gets the new summary for approval instead. The result links the record's admin page. The
storefront shows it on the next page load its dates and pages allow: the content cache is cleared
once the record is saved.

**What they ask about.** A tool refuses, and the assistant asks or corrects itself, when:

- the announcement text or the popup title is missing, or a text lacks a translation;
- a link or button has a label but no URL, or a URL but no label;
- a URL is not an absolute `http` or `https` address of at most 2048 characters;
- an announcement colour is not a hex code (the assistant converts colour names itself);
- a popup page type is unknown (the refusal lists `home`, `collection`, `product`, `search`, `cart`,
  `checkout`, `blog`, `other`);
- a date cannot be read or the end is not after the start;
- the sort order or popup delay is negative, or the popup width is outside 30–100%;
- a text is longer than the admin form allows (popup title 255 characters, link and button labels
  and the discount code 100).

Every problem of a request is reported at once. Settings that have a default are never asked about.

**Formatting.** The announcement text is Markdown with bold and italic; each line becomes a line of
the banner. The popup body is Markdown with paragraphs, bold, italic, lists and links. HTML in a text
is escaped, and links that are not safe lose their address.

**One popup per page.** The storefront shows only the first active popup of a page, by sort order and
then by age. When the new popup is active and an active popup shares at least one page type and some
dates with it, the summary notes that popup by title and ID, the shared pages, and which of the two
shows there (a new popup with the same sort order comes after the existing one). The note does not
prevent approval.

**Discount code.** A popup's discount code is shown to visitors to copy. The summary names the
discount whose coupon matches it (ignoring case) with its ID, or notes that no discount uses the
code. The note does not prevent approval.

**Defaults.** Settings the request leaves out get the admin form defaults:

| Setting | Announcement | Popup |
| --- | --- | --- |
| Background colour | The storefront's primary colour: `lunar.content.announcement_default_bg_color`, else the lunar-frontend brand or payment primary colour, else `#4F46E5` | – |
| Text colour | `lunar.content.announcement_default_text_color` (`#ffffff`) | – |
| Closable | No | – |
| Pages | – | Every page type |
| Delay | – | 5 seconds |
| Width | – | 60% |
| Show once | – | Yes |
| Active | Yes | Yes |
| Sort order | 0 | 0 |
| Starts | Immediately | Immediately |
| Ends | No end | No end |

**AI badge.** Announcements and popups the tools create have `created_by_ai` set on `content_blocks`.
The admin Announcements and Popups lists show an **AI** badge for them in a column of their own,
which can be sorted to list them first. Editing a record in the admin keeps its mark; records created
in any other way have no badge.

**Activity log.** Every call writes the same `ai-assistant` activity log entry as the discount tool,
with `create_announcement` or `create_popup` as the tool and the created content block as subject.
Content blocks have no activity log of their own.
