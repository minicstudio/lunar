# Tasks

No sibling changes are needed. `minic/laravel-ai-assistant` ^1.4 (already required) has the write tools, and lunar-frontend already forgets its header caches on `ModelChannelsUpdated` (see the last paragraph of What Changes in the proposal).

**How to work:**
- Run tests with `php -d memory_limit=-1 vendor/bin/pest <path>`.
- The discount tool's tests are in `tests/admin/Feature/Filament/AiAssistant/` and the content tools' in `…/AiAssistant/Content/`. The new tests go in `…/AiAssistant/Collections/` (design D11).
- Give Pest helper functions file-specific names, use one full-page GET per test, and run the whole `AiAssistant` directory before calling a group green.
- Collection tool code goes in `packages/admin/src/Support/AiAssistant/Tools/CreateCollections/`.
- Run `vendor/bin/pint --dirty --format agent` after each group.

## 1. Shared AI tool code (design D2)

- [x] 1.1 Add `Lunar\Admin\Support\AiAssistant\InvalidToolRequest`, with the same shape as `InvalidDiscountRequest`: `problems` and `because()`.
  - Move `ReferenceResolver` from `Tools/CreateDiscount/` to `Lunar\Admin\Support\AiAssistant\ReferenceResolver`, throwing `InvalidToolRequest`.
  - Add a `COLLECTION_GROUP` kind: handle or name, `id:<n>`, labelled `name (id:n)`.
  - Make `DiscountDraftFactory::resolve()` catch `InvalidToolRequest`, and update the `DiscountDraftFactory` and `DiscountSummary` imports.
  - Move `ReferenceResolverTest`'s expectations to the new class and exception, and add cases for a group by handle, by name, by `id:<n>` and an unknown group.
  - Verify: every other test in `tests/admin/Feature/Filament/AiAssistant/` passes without change, and `grep -rn "CreateDiscount\\\\ReferenceResolver" packages tests docs` finds nothing.
- [x] 1.2 Move `TranslatedTexts` from `Lunar\Content\Support\AiAssistant` to `Lunar\Admin\Support\AiAssistant\TranslatedTexts`, throwing `InvalidToolRequest`.
  - Make `ContentBlockDraftFactory::translated()` catch `InvalidToolRequest`, and update the content tools' imports.
  - Move `TranslatedTextsTest` to `tests/admin/Feature/Filament/AiAssistant/` on the AI assistant `TestCase`, with its own language setup and only its import and exception class changed.
  - Verify: every test in `…/AiAssistant/Content/` passes without change.
- [x] 1.3 Update the "Shared write tool code" row of `docs/ai-assistant.md` and the AI assistant row of `docs/system/CODE_MAP.md` with the moved classes. Verify: `grep -rn "Content\\\\Support\\\\AiAssistant\\\\TranslatedTexts" packages tests docs` finds nothing.

## 2. Test setup and AI mark (design D10, D11)

- [x] 2.1 Add `setUpCollectionShop()` and `makeCollectionStaff(bool $canManageCollections = true)` to the AI assistant `TestCase`, and a `createCollectionsTool()` helper.
  - The shop has the languages `hu` (default) and `ro`, a default channel "Webstore", a default customer group "Retail", the collection group "Main", the collection `name` and `description` attributes (`TranslatedText`, description rich text), and the `catalog:manage-collections` permission.
  - Verify with a smoke test in `Collections/` that the attributes exist and `CollectionResource::getUrl('edit', …, panel: 'lunar')` resolves for a factory collection.
- [x] 2.2 Add a core migration adding `created_by_ai` (boolean, default false) to `lunar_collections`, and a boolean cast on `Collection`. Verify with a test:
  - a collection made like `CreateRootCollection` makes it has `created_by_ai` false;
  - setting the attribute and saving stores `true`, cast to a boolean;
  - `appendNode` / `makeRoot` moves keep it.
- [x] 2.3 Show the AI badge (design D10):
  - in the tree: `CollectionTreeView::mapCollections()` passes `created_by_ai`, and `nested-set-tree` / `nested-set-item` render `<x-filament::badge>` next to the name;
  - on `EditCollection`, through `getSubheading()` when the record is marked;
  - with the keys `lunarpanel::collection.ai_badge` and `ai_badge_tooltip`, translated in all 16 locales.

  Verify with Livewire tests (one page per test):
  - the group's tree shows the badge for a marked root and not for an unmarked one;
  - an expanded child that is marked shows it;
  - the edit page of a marked collection shows it, and that of an unmarked one does not.
- [x] 2.4 Add the `lunar_collections.created_by_ai` migration to the Core section of `UPGRADE.md` (Upcoming), with "run `php artisan migrate`" under host responsibilities. Verify that the entry names the column, its default and the command.

## 3. Draft, validation and summary (design D3–D5, D8)

- [x] 3.1 Add the draft classes and the summary:
  - `InvalidCollectionRequest`;
  - the immutable `NewCollection` (number, parent number, names and descriptions per language code);
  - `CollectionDraft` (parent or group with a default flag, `visible` and `displayInHeader` with default flags, channels and customer groups, ordered new collections, notes);
  - `CollectionSummary`, which renders it as in design D8;
  - `lunarpanel::collection.ai_tool.label` and the `ai_tool.summary.*` keys, translated in all 16 locales.

  Verify with a test that renders a hand-built draft (a parent, two levels, a description, a note, defaults) and asserts the exact text.
- [x] 3.2 Add `CollectionDraftFactory`'s tree parsing (design D3, D4), using `ReadsToolArguments` and `TranslatedTexts`:
  - `names` and `descriptions` as `number:code=text`;
  - number format, parent number present, duplicate number and language, every shop language, names of at most 255 characters;
  - descriptions only for given numbers;
  - at most 50 collections;
  - duplicate sibling names in the same language;
  - sibling order by numeric segments;
  - refusal when the `name` attribute, or for descriptions the `description` attribute, is missing or not `TranslatedText`;
  - Markdown descriptions to HTML through `TranslatedTexts::html()`.

  Verify with tests for each scenario of the spec's tree, language and description requirements, and that one refusal lists several problems.
- [x] 3.3 Add the parent, group, visibility and notes parts of the factory (design D4):
  - `parent` through `ReferenceResolver::COLLECTION`;
  - `collection_group` through `COLLECTION_GROUP`, defaulting to the only group, refused with every group listed when there are several and with "create a group first" when there are none, and refused when it is not the parent's group;
  - `visible` and `display_in_header` with their defaults;
  - the default channels and customer groups, or no channel when hidden;
  - the existing same-name sibling notes for a parent and for a group's roots.

  Verify with tests for each scenario of the spec's parent, group, visibility and notes requirements: an ambiguous parent with paths and IDs, an unknown parent, one group, several groups, a group conflict, the default and hidden channels, a note under a parent and at the root, and no note for a different parent.

## 4. Creation and the tool (design D1, D6, D7, D9)

- [x] 4.1 Add `CollectionCreator` (design D7):
  - parents before children;
  - each saved as a root in the parent's group with `attribute_data` and `created_by_ai`, then appended under its parent;
  - `visible` false disables every channel, and `display_in_header` false turns the pivot off for every customer group;
  - `ModelChannelsUpdated` for each new collection after commit.

  Verify with tests:
  - a tree under an existing parent and a root tree come out in the right parents, order and group, with `Collection::isBroken()` false;
  - names and descriptions are stored per language;
  - default visibility gives the default channel and customer group enabled, and Display in header on;
  - hidden and not-in-header give the pivots described;
  - URLs are generated per language;
  - with `Event::fake([ModelChannelsUpdated::class])`, nothing is dispatched while the transaction is open, and one event per collection is dispatched after the commit.
- [x] 4.2 Add `CreateCollectionsTool` (`create_collections`) with the prepare/execute flow of design D6:
  - permission `catalog:manage-collections`;
  - audit through `AiToolAuditLogger`;
  - idempotency by tool call ID;
  - summary comparison;
  - one transaction with the `created` entry, whose subject is the first new top-level collection;
  - a result listing each collection's path, ID and edit URL (`panel: 'lunar'`);
  - `Log::error` on failures;
  - parameters and description as in design D3 and D9, with the shop's languages listed.

  Verify with tests:
  - `prepare()` returns the summary and writes a `requested` entry;
  - an invalid request throws `WriteToolRefusal` with every problem and writes an `invalid` entry;
  - staff without the permission get `denied`;
  - `executeApproved()` with the matching summary creates the tree exactly as summarized, writes a `created` entry with the subject and every ID in the result, and returns the edit URLs;
  - a second `executeApproved()` with the same tool call ID creates nothing and returns the first result;
  - a same-name sibling created after the summary, or a deleted parent, creates nothing and returns the new summary or the reason;
  - a failure while writing the `created` entry leaves no collection and returns the generic failure message, audited `failed`.
- [x] 4.3 Register the tool in `LunarPanelProvider::registerAiAssistantTools()` next to `CreateDiscountTool` (design D1). Verify with tests:
  - with `write_tools_enabled` on, `writeToolsFor()` contains `create_collections` for collection staff and admins, but not for staff without `catalog:manage-collections`;
  - it is empty with the switch off;
  - `ToolRegistry::all()` does not list it;
  - `create_discount` is still offered as before.
- [x] 4.4 Document the tool:
  - in `docs/ai-assistant.md`, a "Create collections tool" section: turning it on, who gets it, the numbered tree, languages and translation, descriptions, parent and group, approve/reject, what it asks about, notes, a defaults table (visibility, Display in header, group), the AI badge, and the activity log entries;
  - the `catalog:manage-collections` note in Permissions, and the "Where it lives" row;
  - the AI assistant row of `docs/system/CODE_MAP.md`;
  - the Admin section of `UPGRADE.md`;
  - a changelog entry in the branch's day file, or today's `docs/changelog/YYYY-MM-DD.md` if the branch has none.

  Verify that the docs match the parameters, defaults and messages in the code.

## 5. Shop text attributes and their limits (design D3–D5, D8, D9, D11)

This group revises the finished groups 3 and 4: the `descriptions` parameter becomes the general `attributes` parameter, and the attributes' required flags and validation rules apply.

- [x] 5.1 Add `setUpLunarFrontendCollectionAttributes()` to the AI assistant `TestCase` (design D11). It adds lunar-frontend's attributes as `AttributesSeeder` and `attributes.json` seed them:
  - `heading` (required);
  - the SEO group, all required plain `TranslatedText`: `collection-meta-title` (`min:30|max:60`), `collection-meta-description` (`min:120|max:155`) and `collection-meta-keywords`;
  - the `fixed-url` `Toggle`.

  Also check how `EditCollection` applies `validation_rules` to a `TranslatedText` attribute: to each language's text, or to the whole array. Do not change it here. If it counts languages instead of characters, report it for a separate fix.

  Verify with a smoke test that the attributes exist in the edit page's order.
- [x] 5.2 Revise `CollectionDraftFactory` (design D3–D5):
  - load the shop's `TranslatedText` collection attributes in the edit page's order, each with its rich text flag, `required` and `validation_rules`;
  - parse `attributes` as `number:handle:code=text`, replacing `descriptions`;
  - refuse an unknown handle, `name` or a non-text type, listing the handles the tool fills;
  - refuse numbers not in `names`, and missing languages;
  - refuse a request where a required attribute is missing for any new collection;
  - check every name and attribute text against its attribute's `validation_rules`, per language, counting characters. For size rules, the refusal gives the text's length and the limit;
  - allow at most 10 collections when `attributes` is given;
  - keep each `NewCollection`'s texts per handle, with the values to store (rich text as HTML).

  Verify with tests:
  - each new spec scenario: a required attribute missing, an SEO title too long, an SEO description too short, accented letters, unknown and toggle handles, 12 collections with attributes;
  - a core Lunar shop still accepts 50 collections with names only;
  - the existing tree, placement and description tests pass with `descriptions` rewritten as `attributes`.
- [x] 5.3 Revise `CollectionSummary` (design D8):
  - each given attribute in the edit page's order, one line per language;
  - labelled with the attribute's admin name, with its group's name in front when it is outside the `name` attribute's group;
  - remove the unused `ai_tool.summary.description` key from all 16 locales.

  Verify with an exact-text test that has a heading, the SEO texts and a multi-line description.
- [x] 5.4 Revise `CollectionCreator` (design D7) to store every given attribute in `attribute_data`. Verify:
  - heading and SEO texts are stored per language;
  - a rich text attribute is stored as HTML;
  - `fixed-url` is left as for an admin-created collection.
- [x] 5.5 Revise `CreateCollectionsTool` (design D9):
  - the `attributes` parameter, and the limits in the parameter descriptions;
  - the description, listing the shop's text attributes: required or optional, Markdown or plain text, their limits in words and their help texts;
  - the rule to fill every required attribute within its limits, and the rule not to invent facts.

  Verify:
  - for a lunar-frontend shop, the description lists the heading and the three SEO attributes as required, with "30–60 characters" and "120–155 characters", and does not list `fixed-url`;
  - prepare and execute create a collection with its heading and SEO texts exactly as summarized;
  - the existing tool tests pass with `descriptions` rewritten as `attributes`.
- [x] 5.6 Update the docs for the attributes:
  - the "Create collections tool" section of `docs/ai-assistant.md`: attributes by handle, required attributes, the limits, the 10-collection limit, and no invented facts;
  - the AI assistant row of `docs/system/CODE_MAP.md`;
  - the Admin entry of `UPGRADE.md`;
  - the branch's changelog file, `docs/changelog/2026-12-18.md`.

  Verify that the docs match the parameters, limits and messages in the code.

## 6. Availability period (design D3, D4, D6–D9)

This group revises the finished groups 3–5. The request can give when the new collections are available, which is set on the channel and customer group pivots. The tool description also asks for each attribute to be worded for its own purpose.

- [x] 6.1 Revise `CollectionDraftFactory` and `CollectionDraft` (design D3, D4):
  - read `starts_at` and `ends_at` through `ReadsToolArguments::date()` into `startsAt` and `endsAt`, flagged as defaults when left out;
  - an end that is not after the start, or after now without a start, is a problem with the discount tool's message, and an end that has already passed after a given start is a problem too (user decision);
  - a given date with `visible` false is a problem.

  Verify with tests, using `Carbon::setTestNow()`:
  - a date alone starts at the beginning of the day, or ends at the end of the day, in the app timezone, and a date with a time is kept;
  - an unreadable date, an end before the start, an end in the past without a start, and a date with `visible` false are each refused;
  - left out, both are flagged as defaults.
- [x] 6.2 Revise `CollectionSummary` (design D8):
  - the Start Date and End Date lines after the customer groups, with `When created` and `No end` marked as defaults, and no period when hidden;
  - the `ai_tool.summary.when_created` and `no_end` keys, translated in all 16 locales.

  Verify with exact-text tests for the default period, a given start and end, and a hidden request.
- [x] 6.3 Revise `CollectionCreator` (design D7): when a start or an end is given, set `starts_at` and `ends_at` on the draft's channels and customer groups. Verify with tests:
  - from tomorrow: the default channel's and customer group's pivots start at tomorrow 00:00 with no end, and `Collection::channel()` with `availableCustomerGroups()` finds the collection only after travelling to tomorrow;
  - with an end: `ends_at` is the end of that day, and the collection is not found after it;
  - other channels and customer groups keep the pivots Lunar's hooks gave them;
  - without dates, the pivots are as before: from creation, with no end.
- [x] 6.4 Revise `CreateCollectionsTool` (design D9):
  - the `starts_at` and `ends_at` parameters;
  - the shop timezone with today's date and weekday in the description, and the rule to leave the dates out unless the user gives them, turning relative dates into exact ones;
  - the rule to write each attribute for its own purpose without repeating the name, a heading being a short marketing line of its own;
  - no mention of products: the opening line says only that the tool cannot change, move or delete existing collections.

  Verify:
  - the description names the timezone and today's date (with `Carbon::setTestNow()`), and contains both rules;
  - the description no longer mentions adding products, with the expectation in `CreateCollectionsToolPrepareTest` updated to match;
  - prepare and execute with `starts_at` create the collections with the summarized dates;
  - an approval after the given end creates nothing and returns the reason.
- [x] 6.5 Update the docs for the period:
  - the "Create collections tool" section of `docs/ai-assistant.md`: the dates and their format, the period rows of the defaults table, and what the tool asks about, and without "or add products to them" in its opening paragraph;
  - the Admin entry of `UPGRADE.md`;
  - the branch's changelog file, `docs/changelog/2026-12-18.md`.

  Verify that the docs match the parameters, defaults and messages in the code.

## 7. Integration checks

- [x] 7.1 After group 6, run again the admin suite (`php -d memory_limit=-1 vendor/bin/pest --testsuite admin --parallel --passthru-php="-d memory_limit=-1"`; `phpunit.xml` stops on the first failure, so use a temporary copy with `stopOnFailure="false"`), `vendor/bin/phpstan analyse --memory-limit=-1 --no-progress`, and `vendor/bin/pint --test` on the changed paths. Verify there are no failures or errors beyond the known pre-existing ones (compare with main when in doubt).
- [ ] 7.2 Test end to end on `webshop-demo.test`, a lerd site with lunar-frontend's collection attributes:
  - Since 2026-12-18 it installs lunar from GitHub, so first ask the user how to point it at this checkout.
  - Take a lerd `db snapshot` first, ask before running `composer update` there, and have the user log in to the admin.
  - Run `migrate` and turn on **Allow the assistant to make changes**.
  - In the admin chat, ask for a new root collection with two subcollections (one with a description) and approve it.
  - Then ask to add a subcollection under an existing collection whose name exists twice, and to keep a collection out of the menu.
  - Then ask for a collection with a subcollection, "available from tomorrow for one week".
  - Run `queue:work --queue=default --stop-when-empty`.

  Verify:
  - the summaries show every language, the tree and the defaults;
  - every new collection gets its heading and SEO texts in every language, within their limits, and its edit page shows them filled;
  - the headings are marketing lines of their own, not the names repeated;
  - the dated collections' summary shows tomorrow 00:00 and the end a week later, their Availability page shows these dates for the default channel and customer group, and the storefront does not show them today;
  - the ambiguous parent makes the assistant ask which one is meant;
  - the collections appear in the right place in the tree with the AI badge, and on their edit pages;
  - the storefront header menu shows the new root and its subcollections on the next page load, and not the one kept out of the menu;
  - the `ai-assistant` activity entries exist with the right outcomes.

## Workflow follow-up

- Archive the change with `/opsx:archive` after review, syncing `catalog/ai-collection-creation` into `openspec/specs/`.
- Propose the tool that updates existing collections' attributes (for example their SEO texts) as a change of its own.