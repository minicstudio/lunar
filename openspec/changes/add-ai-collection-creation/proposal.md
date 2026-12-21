# Proposal

## Why

LFP-836: the admin AI assistant can create discounts (LFP-833), announcements and popups (LFP-838), but not collections. Shop staff want to describe a category structure in the chat ("a Men collection with Shirts, Trousers and Shoes under it", "add Sale under Women") and have the assistant create it. Today they create each collection in the tree one by one, then fill in its name, heading and SEO texts in every language on its edit page.

A new collection is live as soon as it is saved: Lunar enables it in the default channel and customer group, and it can appear in the storefront header menu. The ticket asks the assistant to ask back when information it needs is missing or unclear. It also asks for every request to be logged, so the team can tell exactly what happened if something goes wrong. Staff also want to schedule new collections, such as "available from tomorrow" or "for one week", without setting the dates on each one's Availability page afterwards.

## What Changes

- **New `create_collections` write tool in the admin package.** In one request it creates one or more collections. Each can have subcollections, at any depth. The new collections go either under an existing collection or at the root of a collection group, and every subcollection is attached under its parent. It works like `create_discount` and the content tools:
  - It is offered only while an administrator has turned on **Allow the assistant to make changes**. That is the package's single write tools switch; this tool has no toggle of its own.
  - It is offered only to staff who can use the assistant (`ai:chat`) and manage collections (`catalog:manage-collections`, or administrators).
  - A request creates at most 50 collections, or at most 10 when it fills any attribute other than the name, so the summary to approve stays readable (user decision).
- **The admin approves in the chat before anything is written.** The tool validates the request first. When something is missing, invalid or ambiguous, the tool refuses without asking for approval, and the assistant asks the staff member. When the request is valid, the chat shows a summary with Approve and Reject:
  - the whole new tree, with every name and attribute text in every language;
  - the parent or collection group;
  - the storefront settings, with the defaults marked.

  Only Approve creates the collections. It creates them in one transaction, and only if the result would still match the summary.
- **Texts: the name and the shop's text attributes, in every shop language (user decision).**
  - The tool reads the shop's collection attributes instead of using fixed field names, because they differ per shop. Lunar installs `name` and `description`. lunar-frontend shops add `heading` and the SEO fields: `collection-meta-title`, `collection-meta-description` and `collection-meta-keywords`.
  - Every `TranslatedText` collection attribute can be filled by its handle. Toggles (such as `fixed-url`) and other attribute types are not filled, as in the admin's create modal.
  - The attributes' own limits apply, as on the collection's edit page (user decision):
    - the name, and every attribute the shop marks required, are required for each new collection in every shop language;
    - every text must pass its attribute's validation rules, such as the SEO title's 30–60 characters and the SEO description's 120–155. The tool tells the assistant each attribute's limits up front. It refuses a text that breaks them, giving the text's length and the limit, and the assistant rewrites it.
  - Optional attributes, such as the description, are given only when the staff member asks for them.
  - Each text is written in its own language, whatever language the staff member wrote in. The staff member's wording goes only under the language it is written in, and the assistant translates it into every other shop language itself.
  - The tool refuses a text that lacks a shop language.
  - A rich text attribute, such as the description, is Markdown, stored as the HTML the admin's rich text editor stores. Other attributes are plain text.
  - The assistant may word the names, headings, SEO texts and requested descriptions from the names and what the staff member said. It must not invent facts such as prices, discounts, codes or dates.
  - The assistant writes each attribute for its own purpose, as the attribute's help text describes, and does not repeat the collection's name in it: a heading, for example, is a short marketing line of its own (user decision).
- **What the tool asks back about:**
  - a missing name, required attribute or translation;
  - a text that breaks its attribute's validation rules, such as a character limit;
  - an attribute the shop does not have, or one the tool cannot fill;
  - a parent collection that matches no collection or several (the refusal lists the candidates with their paths and IDs);
  - which collection group to use when the shop has several and no parent was named (the refusal lists the groups);
  - a malformed tree, for example a subcollection without its parent;
  - two new sibling collections with the same name;
  - a date it cannot read, an end that is not after the start, or dates for collections created hidden.

  The tool never asks about settings that have a default.
- **Storefront visibility, like the admin, with two switches (user decision).** By default a new collection gets exactly what Lunar gives one created in the admin:
  - it is enabled in the default channel and for the default customer group from now on, with no end;
  - **Display in header** is on.

  The request can turn either off for all the collections it creates. With `visible` false, they are created disabled in every channel, and staff enable them later on the Availability page. With `display_in_header` false, they stay out of the header menu. The summary names the channels and customer groups the collections will be visible in.
- **An availability period through the channel and customer group dates (user decision).** The request can say when the collections become available (`starts_at`) and when they stop being available (`ends_at`), for example "from tomorrow" or "for one week":
  - the tool sets the dates on the default channels and customer groups that show the collections, as the Availability page stores them, so the storefront shows the collections only within the period;
  - left out, the collections are available from when they are created, with no end;
  - dates are in the shop timezone and read as in the discount tool: a date without a time starts at the beginning of that day, or ends at the end of that day;
  - the tool description gives today's date, so the assistant turns the staff member's relative dates into exact ones, and the summary shows the exact start and end;
  - dates for collections created hidden are refused, because those collections are in no channel.
- **Notes in the summary.** When an existing collection under the same parent, or at the root of the same group, already has the name of a new one, the summary says so. This is a note, not a refusal: the staff member decides.
- **AI-created collections are marked (user decision).** The tool sets a new `created_by_ai` column on `lunar_collections`. An "AI" badge shows next to the collection's name in the collection group's tree and in the header of the collection's edit page.
- **Audit log.** Every call writes an `ai-assistant` activity log entry, exactly like the discount and content tools:
  - the causer and the staff member's chat message;
  - the conversation and tool call IDs, and the arguments;
  - the outcome;
  - the first created top-level collection as the subject, with the result listing every created collection.
- **Storefront caches cleared after commit.** After the transaction commits, the tool dispatches `ModelChannelsUpdated` for each new collection, as the admin's Availability page does. Lunar then syncs search, and lunar-frontend forgets its header menu caches. A page rendered while the tool is saving can therefore not keep the old menu cached for an hour.
- **Shared AI tool code moves to `Lunar\Admin\Support\AiAssistant`.** `ReferenceResolver` moves there from the discount tool, and `TranslatedTexts` from the Content package. Both throw a new shared `InvalidToolRequest`, and the collection tool reuses them. The discount, announcement and popup tools keep their behaviour, messages and audit entries.
- **Out of scope:**
  - changing, moving or deleting existing collections. That includes filling in their SEO texts, which needs a separate update tool in a change of its own;
  - attributes that are not translatable texts: toggles such as `fixed-url`, numbers, lists and media;
  - images, URL slugs (Lunar generates them from the names, as in the admin) and brands;
  - different visibility, availability dates or header settings per collection within one request;
  - approvals in the JS embed widget.

**No sibling changes are needed.** `laravel-ai-assistant` 1.4 already supports several write tools, per-user availability and the approval card. lunar-frontend already forgets its header caches on `ModelChannelsUpdated` and reads collections as Lunar stores them. No OpenSpec change is created in `../laravel-ai-assistant` or `../lunar-frontend`.

## Capabilities

### New Capabilities
- `catalog/ai-collection-creation`: how the admin AI assistant creates collections and their subcollections from a chat request after the staff member approves a summary. Covers:
  - the tree, the parent and the collection group;
  - names and the shop's text attributes in every language, with their required flags and validation rules;
  - visibility, the availability period and header defaults;
  - validation and questions, permissions and approval;
  - the existing-name notes, audit logging and the AI mark in the admin.

### Modified Capabilities
<!-- None. `discounts/ai-discount-creation` and `content/ai-content-creation` keep their behaviour and audit entries; only `ReferenceResolver` and `TranslatedTexts` move to shared classes. -->

## Impact

- **Code (`packages/admin`):**
  - the tool and its collaborators under `src/Support/AiAssistant/Tools/CreateCollections/`;
  - `InvalidToolRequest`, `ReferenceResolver` (moved from `Tools/CreateDiscount/`, with a collection group kind) and `TranslatedTexts` (moved from the Content package) under `src/Support/AiAssistant/`;
  - tool registration in `LunarPanelProvider::registerAiAssistantTools()`;
  - the AI badge in `CollectionTreeView` / `nested-set-item` and on `EditCollection`;
  - tool label, summary labels and badge translations in all 16 `lunarpanel` locales.
- **Code (`packages/core`):** a migration adding `lunar_collections.created_by_ai` (boolean, default false) and its cast on `Collection`.
- **Code (`packages/content`):** the content tools import `TranslatedTexts` from the admin package and catch `InvalidToolRequest`. There is no behaviour change.
- **Dependencies:** none new; `minic/laravel-ai-assistant` ^1.4 is already required.
- **Data:**
  - Collections are written as the admin tree writes them: the name and the given text attributes in `attribute_data`, in the parent's group, appended under the parent. Lunar's own creation hooks add the channels, customer groups and URLs.
  - When the request gives an availability period, or turns `visible` or `display_in_header` off, the tool then updates the channel and customer group pivots.
  - Audit entries go to `activity_log`, log name `ai-assistant`.
- **Runtime:** creation runs in the queued `ProcessAiMessage` job, which already needs a queue worker.
- **Docs:** `docs/ai-assistant.md`, `docs/system/CODE_MAP.md`, `UPGRADE.md`, a changelog entry.
- **Tests:** new feature tests under `tests/admin/Feature/Filament/AiAssistant/Collections/`. The discount and content tool tests must pass, with only the moved classes' imports and exception class updated.
