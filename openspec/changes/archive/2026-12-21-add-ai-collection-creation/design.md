# Design

## Context

See proposal.md (Why) and `specs/catalog/ai-collection-creation/spec.md` for the behaviour.

**What the assistant already has (LFP-833, LFP-838):**
- `minic/laravel-ai-assistant` ^1.4 provides write tools:
  - `WriteToolInterface`: `availableFor`, `prepare` (returns a summary or throws `WriteToolRefusal`), `executeApproved`;
  - a `ToolContext` (participant, conversation ID, tool call ID, latest user message, approved summary);
  - the `write_tools_enabled` switch and the Approve/Reject card.
- `CreateDiscountTool` (`packages/admin/src/Support/AiAssistant/Tools/CreateDiscount/`) is the precedent in the admin package:
  - flat parameters;
  - a draft factory that collects every problem;
  - a server-built summary;
  - idempotency through the `created` audit entry;
  - summary comparison on execute;
  - one transaction;
  - `ModelChannelsUpdated` after commit.
- Shared code already in `Lunar\Admin\Support\AiAssistant`: `AiToolAuditLogger` and `Concerns\ReadsToolArguments`.
- Two pieces the collection tool needs are still bound to their first tool:
  - `ReferenceResolver` is final, lives in `Tools\CreateDiscount`, and throws `InvalidDiscountRequest`. It already resolves collections: `id:<n>`, a bare number, or the admin collection search with an exact name preferred. It lists candidates as `Group > Parent > Name (id:n)`.
  - `TranslatedTexts` (`Lunar\Content\Support\AiAssistant`) parses `code=text` lists against the shop languages, turns Markdown into safe HTML, and throws `InvalidContentRequest`. The admin package cannot depend on Content; Content depends on admin.

**How collections are created today:**
- Admin: the collection group's tree (`CollectionTreeView`) has two actions:
  - `CreateRootCollection` creates `attribute_data.name` only, in the group;
  - `CreateChildCollection` (`CreatesChildCollections`) creates the child and then `appendNode`s it under the parent.

  Both read the type of the `name` attribute (`TranslatedText` or `Text`) and set nothing else.
- Product import's `TaxonomyCreator::createCategory()` saves the new collection as a root first and then appends it under its parent. A store's own collection class (`Collection::modelClass()`) fires every model event a second time, as Lunar's class, so appending an unsaved node can turn it back into a root.
- Lunar's creation hooks fill in the rest:
  - `HasChannels`: every channel, enabled from now only for the default channel;
  - `HasCustomerGroups`: every group, enabled and visible only for the default group;
  - the fork's `display_in_header` pivot column defaults to `true`;
  - `HasUrls` with `UrlGenerator`: a slug per language from the translated name.
- Collection attributes are per shop. Lunar installs `name` (required) and `description` (rich text), both `TranslatedText`. lunar-frontend shops add more (its `AttributesSeeder` and `attributes.json`):
  - `heading` (required, plain text, with a help text), next to `name` and `description`;
  - an SEO group with three plain `TranslatedText` attributes, all required:
    - `collection-meta-title`, `min:30|max:60`;
    - `collection-meta-description`, `min:120|max:155`;
    - `collection-meta-keywords`, comma-separated;
  - a `fixed-url` `Toggle` in a group of its own.

  The admin create modal sets none of them. The edit page builds each attribute's field from its type (`Lunar\Admin\Support\FieldTypes\TranslatedText`):
  - a rich editor when `configuration.richtext` or `disable_richtext_toolbar` is set;
  - the attribute's `validation_rules`;
  - `required` for the default language only;
  - the attribute's description as help text.

  An attribute's only limits are `required` and `validation_rules`, a free Laravel rule string. There is no separate length setting. The storefront falls back from an empty heading or meta title to the name, and from an empty meta description to the description.
- `catalog:manage-collections` guards `CollectionResource` and `CollectionGroupResource`. `Collection` has `$guarded = []` and no activity log.
- The storefront (lunar-frontend) caches the header collection tree for an hour, with a cached menu per channel and customer group: group 1's roots and three levels, `channel()`, `availableCustomerGroups()`, `displayInHeader()`.
  - It forgets the cache on `eloquent.saved` of a collection, synchronously, so inside a transaction it forgets before the commit.
  - It also forgets it on `ModelChannelsUpdated`.
- Availability dates live on the same pivots, as `starts_at` and `ends_at` of the channel pivot (`channelables`) and of the customer group pivot:
  - Lunar's hooks set the default channel's and every customer group's `starts_at` to now, with no `ends_at`;
  - the storefront's `channel()` and `Collection::scopeAvailableCustomerGroups()` show a collection only while now is between them, a null start or end being open;
  - the admin's Availability page edits them per channel and customer group.
- The discount tool's `starts_at` and `ends_at` parameters are read by the shared `ReadsToolArguments::date()`: `YYYY-MM-DD` or `YYYY-MM-DD HH:MM` in the app timezone, a date alone at the start or the end of the day. Its description gives the timezone and today's date.

## Goals / Non-Goals

**Goals:**
- Collections are stored exactly as the admin tree stores them, plus the given text attributes, `created_by_ai`, the two visibility switches and the availability period, so no storefront code changes.
- The tool fills the shop's own text attributes, whatever their handles, and keeps the limits the edit page sets for them.
- Reuse the discount tool's flow, audit format and reference resolution, and the content tools' translations. Approval and permissions are enforced in code.
- The discount and content tools keep their behaviour, messages and audit entries.

**Non-Goals:**
- A generic write tool base class shared by all tools (as in the content change: it would rewrite tested code for no user-visible gain).
- Filling attributes that are not `TranslatedText` (toggles, numbers, lists, media), or predicting URL slugs in the summary. Lunar's `UrlGenerator` makes the slugs on creation, as in the admin.
- Filling or changing the attributes of existing collections, such as their SEO texts. That needs an update tool, in a change of its own.
- Supporting a `name` attribute that is not `TranslatedText`. That covers every shop today; such a request is refused with a message instead (D5).

## Decisions

### D1. One `create_collections` tool in the admin package

**What:**
- `Lunar\Admin\Support\AiAssistant\Tools\CreateCollections\CreateCollectionsTool` implements `WriteToolInterface`. Its collaborators are `final` classes in the same folder, following the discount tool's convention: `CollectionDraftFactory`, `CollectionDraft`, `NewCollection`, `CollectionSummary`, `CollectionCreator`, `InvalidCollectionRequest`.
- `LunarPanelProvider::registerAiAssistantTools()` registers it next to `CreateDiscountTool`, in the same `callAfterResolving` callback, behind the same `interface_exists(WriteToolInterface::class)` guard.
- `availableFor()`: a `Staff` that passes `Gate::forUser($staff)->allows('catalog:manage-collections')`.
- `requiresLunar()` returns false, `settings()` is empty, and `execute()` returns a refusal, as in the other tools.
- The label is `lunarpanel::collection.ai_tool.label` ("Create collections"), in all 16 locales.

**Why one tool for a whole tree:** the ticket's main case is a collection together with its subcollections. One call per collection would need one approval each. Worse, a subcollection could not name a parent that does not exist until its own approval.

**Alternatives:**
- `create_collection` creating one collection under an existing parent: simpler, but N approvals, and the tree is not atomic.
- Putting the tool in a catalog package: collections are core/admin, as discounts are.

### D2. Shared code: `InvalidToolRequest`, `ReferenceResolver`, `TranslatedTexts`

**What:**
- New `Lunar\Admin\Support\AiAssistant\InvalidToolRequest`: the problem-list exception (`problems`, `because()`). It has the same shape as `InvalidDiscountRequest` and `InvalidContentRequest`, which stay as their tools' whole-request exceptions.
- `ReferenceResolver` moves to `Lunar\Admin\Support\AiAssistant\ReferenceResolver` and throws `InvalidToolRequest`. It gains a `COLLECTION_GROUP` kind (handle or name, like channels), and its `label()` covers groups as `name (id:n)`. `DiscountDraftFactory::resolve()` catches `InvalidToolRequest`. The discount messages and their order do not change.
- `TranslatedTexts` moves to `Lunar\Admin\Support\AiAssistant\TranslatedTexts` and throws `InvalidToolRequest`. `ContentBlockDraftFactory::translated()` catches it, and the content tools import it from admin.
- The moved classes' own tests move with them and change only their imports and the expected exception class: `ReferenceResolverTest`, and `TranslatedTextsTest` to `tests/admin/Feature/Filament/AiAssistant/`. Every other discount and content test passes unchanged.

**Why:** reference resolution and translated texts are needed by a third tool now, which is when the content change moved its shared pieces too. A shared exception keeps the helpers free of any one tool's name.

**Alternatives:**
- Catching `InvalidDiscountRequest` and `InvalidContentRequest` in the collection tool: the collection code would depend on the discount and content tools.
- Copying the resolver's collection search: two copies of the ambiguity rules would drift.

### D3. Parameters: the tree as numbered `number:code=text` entries

**What:**
- `names` (array, required): one entry per new collection per language, `<number>:<code>=<name>`. The number is the collection's place in the tree, as in an outline: `1`, `2` are top-level, `1.1`, `1.2` are subcollections of `1`, `1.1.1` is under `1.1`. Example: `["1:hu=Férfi", "1:ro=Bărbați", "1.1:hu=Ingek", "1.1:ro=Cămăși"]`.
- `attributes` (array): the other text attributes, one entry per new collection, attribute and language, as `<number>:<handle>:<code>=<text>`.
  - Example: `["1:heading:hu=Férfi ruházat", "1:heading:ro=Îmbrăcăminte bărbați", "1:collection-meta-title:hu=…"]`.
  - A rich text attribute takes Markdown.
  - It replaces a `descriptions` parameter: the description is simply the `description` attribute.
- `parent` (string): the existing collection that the top-level new collections go under, by name or `id:<n>`. Leave it out for root collections.
- `collection_group` (string): the group of new root collections, by name, handle or `id:<n>`.
- `visible` (boolean, default true) and `display_in_header` (boolean, default true).
- `starts_at` and `ends_at` (strings): when the new collections become available and when they stop being available, as `YYYY-MM-DD` or `YYYY-MM-DD HH:MM` in the shop timezone, read like the discount tool's. A date alone starts at the beginning of the day, or ends at the end of the day. Left out: from when they are created, with no end.

**Parsing:**
- An entry splits at its first `:` into a number, which must match `^\d+(\.\d+)*$`, and a `code=text` part.
- Entries are grouped by number, and each group goes through `TranslatedTexts::parse()` with the key `names[1.1]`, so missing and unknown languages are reported per collection.
- An `attributes` entry splits at its first two `:` into a number, a handle and a `code=text` part. Lunar handles are slugs, so they contain no `:`. Entries are grouped by number and handle, and each group goes through `TranslatedTexts::parse()` with the key `attributes[1.1][heading]`.
- Siblings are ordered by their numbers, compared segment by segment as integers. The numbers need not be contiguous.

**Why:** `SdkToolAdapter` cannot describe nested objects, so a tree has to be flat strings. Numbers make the parent of each entry explicit, keep every language of a collection together, and allow any depth. That is the same trade-off as `kind:reference` in the discount tool and `code=text` in the content tools.

**Why one `attributes` parameter keyed by handle:** attributes differ per shop, and the admin package cannot know lunar-frontend's handles. The tool description lists the shop's handles (D9). A parameter per attribute would change with every attribute edit, and the description would need a parameter of its own anyway.

**Alternatives:**
- Paths per language (`hu=Férfi > Ingek`): the languages of one collection cannot be lined up reliably, and a name may contain `>`.
- One parameter per depth (`collections`, `subcollections`): this cannot express grandchildren or which parent a child has.
- A JSON string parameter: models get the escaping wrong, and refusals could not point at one entry.

### D4. Validation turns parameters into an immutable `CollectionDraft`

`CollectionDraftFactory` uses `ReadsToolArguments`, `TranslatedTexts` and `ReferenceResolver`. It collects every problem into one `InvalidCollectionRequest`, or returns a `CollectionDraft`:
- the parent (`Collection`) or the group (`CollectionGroup`), with a default flag;
- `visible` and `displayInHeader`, each with a default flag;
- `startsAt` and `endsAt` (`CarbonImmutable`, null for "when created" and "no end"), each with a default flag;
- the channels and customer groups that will show the collections;
- an ordered list of `NewCollection`s (number, parent number, names per language, and each given attribute's texts per language with the values to store);
- the notes.

**Rules (the spec has the scenarios):**
- `names` is required, and every number needs a name in every shop language. Each name is at most 255 characters and passes the `name` attribute's validation rules.
- `attributes` (D5):
  - every handle must be a `TranslatedText` collection attribute other than `name`; any other handle is a problem listing the handles the tool fills;
  - its numbers must be among the `names` numbers, and a given attribute needs every language;
  - every required `TranslatedText` attribute must be given for every new collection;
  - every text must pass its attribute's validation rules.
- A malformed entry or number, a duplicate language for one number (and handle), or a subcollection whose parent number is missing is each a problem.
- At most 50 collections, or 10 when `attributes` is given.
- Two new siblings with the same name, compared case-insensitively and squished in the same language, are a problem.
- `parent` is resolved with `ReferenceResolver::COLLECTION`. Its candidates are listed as `Group > … > Name (id:n)`.
- Without `parent`:
  - `collection_group` resolves with `COLLECTION_GROUP`;
  - when it is left out, a shop's only group is used and marked as default;
  - several groups are a problem listing each as `name (id:n)`;
  - no group at all is a problem ("create a collection group in the admin first").
- With `parent`, a `collection_group` that is not the parent's group is a problem.
- `starts_at` and `ends_at` go through `ReadsToolArguments::date()`, which reports a date it cannot read.
  - An end that is not after the start, or after now when there is no start, is a problem with the discount tool's message.
  - An end that has already passed after a given start is also a problem ("has already passed"), so an approval after the end never creates expired collections (user decision). The discount tool keeps its own rule.
  - A given `starts_at` or `ends_at` with `visible` false is a problem: hidden collections are in no channel, so they have no availability dates. The assistant asks whether they should be hidden or available from the date. Termék csatolása: ez a proposalban kifejezetten out of scope.
  - A start in the past is allowed: the collections are available at once.
- The shop's collection `name` attribute must be `TranslatedText`. Otherwise the request is refused, saying so (D5).

**Channels and customer groups in the draft:**
- `visible` true: the default channels and the default customer groups, which Lunar's hooks will enable.
- `visible` false: no channel.

They are read at draft time, so a change of the default before approval changes the summary (D6).

**Notes (computed at draft time):** for each new top-level collection, the existing children of the parent, or the existing roots of the group, are loaded once with their names. A new collection whose name equals an existing sibling's name in any shop language gets the note `"Women > Sale (id:15)" already has this name`. New subcollections of new collections have no existing siblings.

### D5. Texts: the name and the shop's text attributes, with their limits

- The factory loads the shop's collection attributes once per draft. It uses those of type `TranslatedText`, in the edit page's order (attribute group position, then attribute position), and ignores every other type.
- An attribute is rich text when `configuration.richtext` or `disable_richtext_toolbar` is set, as the admin decides.
  - Its Markdown goes through `TranslatedTexts::html()` (CommonMark, `html_input => escape`, `allow_unsafe_links => false`), the popup body's conversion.
  - It is stored as the HTML the admin's rich text editor stores.
- Other attributes are plain text, stored as given.
- Names and attribute texts are stored as `TranslatedText` of one `Text` per language code, as the admin's `TranslatedText` form component stores them. The summary shows the Markdown the assistant gave, not HTML.
- **The attributes' limits apply, as on the edit page (user decision):**
  - `required`: a required attribute must be given for every new collection, in every shop language. The edit page requires only the default language, but the tool needs every language anyway.
  - `validation_rules`:
    - Each language's value goes through Laravel's validator with the attribute's rules: the text, or a rich text attribute's HTML, which its editor validates.
    - String sizes count characters (`mb_strlen`), so an accented letter counts once.
    - A failure names the collection, the attribute, the language and the validator's message. For a size rule (`min`, `max`, `between`, `size`) it also gives the text's length, so the assistant can shorten or extend it precisely: `Collection 1, collection-meta-title (hu): 72 characters, at most 60 allowed. Rewrite it within the limit.`
  - The name keeps its 255-character cap and also gets the `name` attribute's rules.
- When the shop's `name` attribute is not `TranslatedText`, the factory refuses the request rather than storing something the summary did not show. Every Lunar and lunar-frontend shop uses `TranslatedText` today, and the admin modal can still create collections in a shop that does not.

### D6. Flow: the same as the discount tool

1. `prepare()`:
   - without permission, it refuses (audit `denied`);
   - it builds the draft; on `InvalidCollectionRequest` it refuses with the problems and "ask the user, then call again" (audit `invalid`);
   - on any other exception it logs and refuses with a generic message (audit `failed`);
   - otherwise it audits `requested` and returns the summary.
2. `executeApproved()`:
   - it refuses without permission;
   - when a `created` entry exists for the tool call ID, it returns that entry's result;
   - inside `DB::transaction` it rebuilds the draft and renders the summary, and refuses with the new summary when it differs from `$context->approvedSummary`;
   - it then creates the collections and writes the `created` entry, with the first new top-level collection as subject.
3. The result lists each collection as `path (id:n): <edit URL>`, using `CollectionResource::getUrl('edit', ['record' => $collection], panel: 'lunar')`.

Failures go to `Log::error` with the arguments and tool call ID. Results and refusals are English text for the model.

**Why compare summaries:** the parent can be renamed or deleted, a same-name sibling can appear, and the default channel can change between the summary and the click. The parent's path and ID, the notes and the channels are all in the summary. An approval after the given end no longer passes validation, so it creates nothing and returns the reason.

### D7. `CollectionCreator` writes like the admin tree, then fixes the switches

Inside the transaction, for each `NewCollection` in tree order (parents before children):
1. `new (Collection::modelClass())([...])` with the parent's `collection_group_id`, `attribute_data` (`name` and every given attribute) and `created_by_ai` true. Then `save()` as a root, so Lunar's hooks add the channels, customer groups and URLs.
2. When it has a parent (an existing one or a new one created earlier in the loop), `$parent->appendNode($collection)`, as `TaxonomyCreator` does.
3. `visible` true with a start or an end given: `channels()->updateExistingPivot()` for the draft's channels and `customerGroups()->updateExistingPivot()` for its customer groups set `starts_at` (the given start, or now) and `ends_at` (the given end, or null). Other channels and customer groups stay as Lunar's hooks left them, disabled.
4. `visible` false: `channels()->sync()` sets every channel to `enabled` false with no `starts_at`, as non-default channels are stored.
5. `display_in_header` false: `customerGroups()->updateExistingPivot()` sets `display_in_header` false for every group. True leaves the column default, `true`.

**After commit:** `DB::afterCommit(fn () => ModelChannelsUpdated::dispatch($collection))` for each new collection:
- Lunar runs `sync_with_search()`;
- lunar-frontend's `ForgetHeaderCollectionsCache` and `ForgetHeaderMenuItemCollectionsCache` drop the header caches after the commit.

The `eloquent.saved` forget inside the transaction can otherwise be undone by a storefront request that caches the old tree for an hour. The admin dispatches the same event after availability edits. lunar-frontend's `ModelChannelsUpdated` product resync listener ignores collections.

**Alternative:** `ChildCollectionCreated` for each parent, as `ManageCollectionChildren` does. lunar-frontend does not listen to it, so the header cache would stay stale.

### D8. The summary

`CollectionSummary` renders the draft as plain text in the app locale:
- `Parent collection: Main > Women (id:7)` or `Collection group: Main (id:1) (default)`;
- the visibility setting with the channels and customer groups, `(default)` when not given;
- for visible collections, the period: `Start Date: 2026-12-19 00:00:00 CET` or `Start Date: When created (default)`, and `End Date: No end (default)`. Hidden collections have no period in the summary;
- `Display in header: Yes (default)`;
- then each new collection in tree order:
  - a heading line `1.1 Ingek`: the number plus the default language's name;
  - one indented line per language, `Name (ro): Cămăși`;
  - each given attribute the same way, in the edit page's order. Its label is the attribute's admin name in the app locale, with its group's name in front when the group is not the `name` attribute's: `Heading (ro): …`, `SEO › Title (hu): …`. A multi-line text puts its label alone and indents its lines;
- the notes last.

Labels reuse the admin's keys where they exist: `lunarpanel::relationmanagers.customer_groups.form.display_in_header.label`, the Availability page's `…customer_groups.form.starts_at.label` and `…ends_at.label`, the collection group and channel labels, `lunarpanel::collection.form.*`. New `lunarpanel::collection.ai_tool.summary.*` keys (parent, collection group, visible, hidden, default, note, name, when created, no end) are added and translated in all 16 locales, as the discount change did. Attribute labels come from the attributes themselves, so there is no description key.

### D9. The tool description is the model's operating manual

It tells the assistant to:
- use the tool for new collections, categories and subcollections, and say that it cannot change, move or delete existing collections;
- number the tree as in D3, with an example that includes a required attribute;
- give every name in every shop language, listed with the default first by `TranslatedTexts::describe()`. Each name is in its own language: the user's wording only under the language it is written in, and its translation into every other language, the default included, without asking;
- list the shop's text attributes, read when the tool is described. Each is given with:
  - its handle, admin name and group;
  - required or optional;
  - Markdown or plain text;
  - its limits: size rules in characters ("30–60 characters") and any other rule as written;
  - its help text (English, else the default language's);
- give every required attribute for every new collection, in every language and within its limits, worded from the collection's name and what the user said. Give optional attributes, such as the description, only when the user asks for them;
- word names, headings, SEO texts and descriptions freely, but never invent facts such as prices, discounts, codes or dates: ask the user for them;
- write each attribute for its own purpose, as its help text describes, and not repeat the collection's name in it: a heading, for example, is a short marketing line of its own;
- when a refusal gives a text's length and limit, rewrite that text within the limit;
- name the parent by its name or `id:<n>`, and ask the user when a refusal lists several candidates;
- leave `collection_group` out unless the user names one, because the refusal lists the groups when there is a choice;
- leave `visible` and `display_in_header` out unless the user says otherwise ("hidden", "not in the menu");
- leave `starts_at` and `ends_at` out unless the user says when the collections become available or stop being available ("from tomorrow", "for one week", "until the end of January"). Turn such relative dates into exact ones from today's date and weekday in the shop timezone, which the description names, as the discount tool's does. These are the user's dates, not invented ones;
- ask about exactly what a refusal reports, then call again;
- not restate or confirm the details, because the chat shows the summary with Approve and Reject; after a rejection or a change, call again;
- point out the summary's notes about existing collections with the same name;
- never say a collection exists until the result says it was created.

### D10. AI mark: a `created_by_ai` column, shown in the tree and on the edit page

- A core migration adds `created_by_ai` (boolean, default false) to `lunar_collections`, and `Collection` casts it to boolean. Only `CollectionCreator` sets it. The admin forms do not contain it, so editing keeps it. The nested-set moves only update `_lft`, `_rgt` and `parent_id`.
- `CollectionTreeView::mapCollections()` adds `created_by_ai`. `nested-set-tree` passes it to `nested-set-item`, which shows `<x-filament::badge>` with `lunarpanel::collection.ai_badge` next to the name link.
- `EditCollection` shows the same badge in its header through `getSubheading()`, only when the record is marked.
- Keys `lunarpanel::collection.ai_badge` ("AI") and `…ai_badge_tooltip` ("Created by the AI assistant") go in all 16 locales.

**Why not a sortable column:** collections have no admin table; they are managed in the tree. The children table of `ManageCollectionChildren` is left as it is (not requested).

**Why a column:** the same reasons as the discount and content changes. It survives `activitylog:clean`, and the fork already adds columns to core tables (`lunar_discounts.created_by_ai`, `display_in_header`).

### D11. Tests

Feature tests go in `tests/admin/Feature/Filament/AiAssistant/Collections/` on the AI assistant `TestCase`. A `setUpCollectionShop()` helper creates:
- the languages `hu` (default) and `ro`;
- a default channel and customer group;
- the group "Main";
- the collection `name` and `description` attributes (`TranslatedText`);
- the `catalog:manage-collections` permission.

`makeCollectionStaff()` mirrors `makeDiscountStaff()`. Tree view and edit page checks use Livewire tests, with one full page per test.

A `setUpLunarFrontendCollectionAttributes()` helper adds lunar-frontend's attributes on top:
- `heading` (required);
- the SEO group, all required: `collection-meta-title` (`min:30|max:60`), `collection-meta-description` (`min:120|max:155`) and `collection-meta-keywords`;
- the `fixed-url` `Toggle`.

Tests without it keep a core Lunar shop, where names-only requests up to 50 collections stay possible.

## Risks / Trade-offs

- **[The model numbers the tree wrongly]** The refusal names the exact entry and the missing parent number, and the summary shows the tree with numbers before anything is written.
- **[Machine translation is wrong]** Every language is in the summary. Staff can reject, or edit the names afterwards in the admin.
- **[Empty collections appear in the header menu at once]** This is the admin's behaviour, kept by user decision. The summary shows the visibility and Display in header settings, and the request can turn either off or give a later start.
- **[The model works out a relative date wrongly]** The tool description gives today's date, weekday and timezone, and the summary shows the exact start and end before anything is written.
- **[The header menu shows or drops a scheduled collection late]** lunar-frontend caches the header collection tree for an hour, and forgets it on saves and `ModelChannelsUpdated`, not when a start or end passes. A collection can therefore appear in, or leave, the header menu up to an hour after its start or end. Dates set on the Availability page behave the same, so no storefront change is made here.
- **[Staff approve without reading]** The summary shows the whole tree, and the audit entry keeps the request. Collections can be deleted in the admin.
- **[A store's own collection class fires events twice]** Each collection is saved as a root and then appended, as `TaxonomyCreator` does. Lunar's hooks are idempotent (`sync`, and the URL generator skips a model with URLs).
- **[Moving the shared classes changes discount or content behaviour]** Only namespaces and the exception class change. The discount and content tests are the regression check.
- **[`display_in_header` is per customer group]** The switch sets every group the same way. Per-group header settings stay on the Availability page.
- **[AI-written headings and SEO texts are weak or wrong]** Every text is in the summary in every language, and the tool description forbids invented facts. Staff can reject, or edit the texts afterwards.
- **[The model miscounts characters]** The tool description gives each limit. A refusal gives the text's actual length and the limit, so the assistant can rewrite it precisely.
- **[Long summaries]** A request that fills attributes creates at most 10 collections. In a lunar-frontend shop every request fills the required heading and SEO fields, so 10 is that shop's limit.
- **[A shop rule that does not fit one text]** A rule that refers to other fields cannot pass on its own. The tool refuses with the validator's message. When the attribute is required, those collections have to be created in the admin.
- **[The edit page may apply `validation_rules` to the whole translation array]** The admin attaches the rules to the `TranslatedText` field, whose state is an array of languages (unverified). If so, `min:30` would count languages rather than characters. The tool checks each language's text, which is what the rules mean. A task checks the edit page; a real fault there is reported for a separate fix.
- **[Prompt injection through chat text or existing names]** Only validated, typed fields are written. Markdown is escaped and unsafe links are dropped. Permission and approval are enforced in code.

## Migration Plan

1. Deploy, then run `php artisan migrate`, which adds `lunar_collections.created_by_ai`.
2. In shops that already allow the assistant to make changes, staff with `ai:chat` and `catalog:manage-collections` get the tool at once. Elsewhere they get it when an administrator turns the switch on.

**Rollback:** turn the switch off, or revert the release. Created collections stay and can be edited or deleted in the admin. The column can stay, because older code ignores it.
