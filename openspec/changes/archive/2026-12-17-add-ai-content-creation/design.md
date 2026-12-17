# Design

## Context

See proposal.md (Why) and `specs/content/ai-content-creation/spec.md` for the behaviour.

**What the assistant already has (LFP-833):**
- `minic/laravel-ai-assistant` ^1.4 offers write tools: `WriteToolInterface` (`availableFor`, `prepare` → summary or `WriteToolRefusal`, `executeApproved`), a `ToolContext` with the participant, conversation ID, tool call ID, latest user message and approved summary, the `write_tools_enabled` switch, and the Approve/Reject card. `ToolRegistry` is a singleton keyed by tool name and handles any number of write tools.
- `CreateDiscountTool` (`packages/admin/src/Support/AiAssistant/Tools/CreateDiscount/`) is the precedent: flat parameters, a draft factory that collects every problem, a server-built summary, idempotency through the `created` audit entry, summary comparison on execute, one transaction.
- Two of its pieces are generic but discount-bound: `AiDiscountAuditLogger` (final, hard-codes `CreateDiscountTool::NAME` and a `Discount` subject) and the argument readers in `DiscountDraftFactory` (`given`, `text`, `integer`, `number`, `boolean`, `strings`, `date`, all private and writing to `$this->problems`).

**How announcements and popups work today (`packages/content`):**
- One `content_blocks` table and `ContentBlock` model; `type` is `announcement` or `popup`, settings live in the `data` JSON. The model has no `LogsActivity`.
- `CreateAnnouncement` / `CreatePopup` add `type`, move `is_closable` / `show_once` into `data`, cast popup numbers and clamp the width.
- Translatable fields (`TranslatedText`) store one value per `Language` code. Rich text fields (announcement `text`, popup `body`) store HTML per language (Filament 4 `RichEditor` default). `translateData()` falls back to the app locale's value, then the first value.
- `ContentPlugin::register()` adds the resources enabled in `lunar.content.resources`; hosts add the plugin to the Lunar panel (lunar-frontend does when `lunar.content.enabled`). Filament calls `register()` as soon as the plugin is added, so it runs in every process, the queue worker included.
- Resources require `content:manage` (`EnsureContentPermissions`).
- The storefront caches active blocks per type for 300 s (`content.announcements`, `content.popups`). `ContentBlockObserver` forgets the key on `saved`/`deleted`, synchronously.
- Storefront rendering: announcement text through `sanitizeHtml()`, link shown only with a URL and its label is the anchor text (empty label = empty link); popup body through the `richtext` component (sanitized), button shown only with both URL and label. One popup per page: the first of `active()->ordered()` (sort order, then ID) whose `display_on` matches the route.
- Content has no tests and no test suite; the CI matrix runs only `core`, `admin`, `shipping`, `stripe` and `search`.

## Goals / Non-Goals

**Goals:**
- Content tools store a block exactly as the admin create pages do, plus `created_by_ai`, so no storefront code changes.
- Reuse the discount tool's flow and audit format; approval and permissions are enforced in code.
- The discount tool's behaviour, messages and audit entries stay byte-for-byte the same.

**Non-Goals:**
- A generic "write tool" base class shared with the discount tool. The two Content tools share one; folding `CreateDiscountTool` into it would rewrite tested code for no user-visible gain.
- Resolving storefront URLs for products or collections; an admin screen for the audit log.

## Decisions

### D1. Two tools in the Content package, registered by `ContentPlugin`

**What:**
- `Lunar\Content\Support\AiAssistant\CreateAnnouncementTool` (`create_announcement`) and `CreatePopupTool` (`create_popup`) extend an abstract `CreateContentBlockTool` that implements `WriteToolInterface`.
- `ContentPlugin::register()` registers the tool of each enabled resource (`announcement`, `popup`) with the `ToolRegistry`, when `WriteToolInterface` exists, through `afterResolving` plus an immediate call if the registry is already resolved (what `ServiceProvider::callAfterResolving()` does). Registering the same tool twice only replaces it (keyed by name).
- `availableFor()`: a `Staff` that passes `Gate::forUser($staff)->allows('content:manage')`. `requiresLunar()` false, `settings()` empty, `execute()` returns a refusal, as in the discount tool.
- Labels: `lunarpanel.content::announcement.ai_tool.label` / `popup.ai_tool.label` (en, hu, ro).

**Why the plugin:** a tool needs its resource for the edit link in the result, and the plugin is exactly where a host decides which resources exist. A host with the package but without the plugin gets no tool.

**Alternatives:**
- `ContentServiceProvider` checking `lunar.content.*` config: duplicates the plugin's logic and offers tools to hosts that never registered the resources, where building the edit URL throws.
- One `create_content` tool with a `type` parameter: one schema mixing two sets of settings, worse for the model and the refusal messages.
- Tools in `packages/admin`: admin would depend on Content classes; Content already depends on admin.

### D2. Shared code moves to `Lunar\Admin\Support\AiAssistant`

**What:**
- `AiToolAuditLogger` replaces `AiDiscountAuditLogger`: `record(string $tool, string $step, string $outcome, ToolContext $context, array $arguments, string $result, ?Model $subject = null)` and `createdEntryFor(string $tool, ?string $toolCallId)`. Same constants, same properties (`tool`, `outcome`, `prompt`, `conversation_id`, `tool_call_id`, `arguments`, `result`), same log name. `CreateDiscountTool` passes its name.
- `Concerns\ReadsToolArguments`: the trait form of the discount factory's readers (`given`, `text`, `integer`, `number`, `boolean`, `strings`, `date`), writing to the using class's `$problems` array. `DiscountDraftFactory` uses it and drops its copies; its problem messages and their order do not change.

**Why:** the Content factories need the same readers and the same audit entries. A trait over the existing `$problems` property is the smallest extraction that keeps the discount messages identical; the existing discount tests are the regression check.

**Alternatives:** copying both into Content (two drifting copies of the audit format, which the spec says must match); a `ToolArguments` object with its own problem list (problem order in discount messages could change).

### D3. Flow: same as the discount tool, shared by the abstract tool

`CreateContentBlockTool` holds the flow; each subclass gives `name()`, `label()`, `description()`, `parameters()`, its draft factory and its resource class.

1. `prepare()`: deny without permission (audit `denied`); build the draft; on `InvalidContentRequest` refuse with the problems and "ask the user, then call again" (audit `invalid`); on any other exception log and refuse generically (audit `failed`); otherwise audit `requested` and return the rendered summary.
2. `executeApproved()`: deny without permission; return the earlier result when a `created` entry exists for the tool call ID; inside `DB::transaction`: rebuild the draft, render the summary, refuse with the new summary if it differs from `$context->approvedSummary`, create the block, write the `created` entry with the block as subject. The result names the block's ID and `Resource::getUrl('edit', ['record' => $block], panel: 'lunar')`.

Failures go to `Log::error` with the arguments and tool call ID. Results and refusals are English text for the model.

### D4. Translatable texts are `code=text` entries in every shop language

**What:**
- Translatable parameters are arrays of strings, each `<language code>=<text>`, split at the first `=`, like `fixed_amounts` (`"EUR=5"`) in the discount tool. Codes match the shop's `Language` codes case-insensitively.
- A `TranslatedTexts` helper parses one parameter against the shop languages and reports: an entry without a known code (listing the shop's codes), a duplicate language, a missing language ("translate it into: ro"), an over-long value. Any given text needs all languages, the default one included (user decision: every shop language).
- The descriptions list the shop's languages with the default first, so the first call usually has them all, and tell the assistant to translate itself and not ask.
- The summary shows each text as one line per language, in the shop's language order.

**Alternatives:** dynamic per-language parameters (`text_hu`, `text_ro`): the schema would depend on the database at registration time, and every provider would see a different tool; a JSON object parameter: `SdkToolAdapter` cannot describe nested objects.

### D5. Formatting: the assistant writes Markdown, the tool stores HTML

- Announcement `text`: each line becomes `<p>` + `Str::inlineMarkdown()` (bold, italic) + `</p>`, matching the editor's bold/italic toolbar.
- Popup `body`: `Str::markdown()` (paragraphs, bold, italic, lists, links).
- Both with `html_input => 'escape'` and `allow_unsafe_links => false`, so raw HTML and `javascript:` links never reach the database; the storefront sanitizes on output as well.
- Plain fields (popup title, link and button labels) are stored as given, trimmed; the storefront escapes them.
- The summary shows the Markdown the assistant gave, not HTML: that is what staff read and approve.

### D6. Validation and defaults per type

Draft factories (`AnnouncementDraftFactory`, `PopupDraftFactory`) use `ReadsToolArguments` and `TranslatedTexts`, collect every problem, and return an immutable `ContentBlockDraft`: `type`, `data`, `isActive`, `sortOrder`, `startsAt`, `endsAt`, plus the summary lines (label, value, default flag) and notes. `ContentBlockSummary` renders it.

**Announcement** parameters: `text` (required), `link_url`, `link_label`, `background_color`, `text_color`, `closable`, `active`, `sort_order`, `starts_at`, `ends_at`.
**Popup** parameters: `title` (required), `body`, `discount_code`, `button_label`, `button_url`, `pages`, `delay_seconds`, `width_percentage`, `show_once`, `active`, `sort_order`, `starts_at`, `ends_at`.

**Rules** (spec has the full list):
- URL and label both or neither; URL absolute `http`/`https`, ≤ 2048 (`filter_var` plus scheme check). Stricter than the admin's `url()` rule on purpose.
- Colours `#rgb` or `#rrggbb`, stored lower-case; refusals suggest a hex example.
- Lengths as the admin forms: popup title 255, labels and discount code 100.
- `pages` values from `PopupDisplayPages` keys; refusal lists them.
- Dates as in the discount tool (date-only = start/end of day in `config('app.timezone')`); end after start, or after now when there is no start.
- Sort order and delay ≥ 0 (the column is unsigned), width 30–100.

**Defaults** (marked in the summary): active, sort order 0, no start, no end; announcement background `StorefrontColors::primary()`, text `StorefrontColors::text()`, not closable; popup pages `PopupDisplayPages::defaults()`, delay 5, width 60, show once. These are the admin form defaults.

**Stored `data`** uses the admin keys: announcement `text`, `link_url`, `link_label`, `bg_color`, `text_color`, `is_closable`; popup `title`, `body`, `discount_code`, `cta_label`, `cta_url`, `display_on` (list), `delay_seconds` (int), `width_percentage` (int), `show_once` (bool). Optional texts not given are stored as `null`.

### D7. Popup notes are computed from the database at draft time

- **Overlapping popups:** when the draft is active, query active popups whose schedule overlaps the draft's (`starts_at` before the draft's end, `ends_at` after the draft's start or now) and intersect `display_on` in PHP. The existing popup shows first when its sort order is lower or equal (equal: lower ID, and the new popup gets the highest). One note per popup: title, ID, shared page labels, which one shows.
- **Discount code:** a case-insensitive match on `lunar_discounts.coupon` (`Discount::modelClass()`); the summary line names the discount, or a note says none uses the code.

Notes are part of the summary, so a change in other popups or discounts between summary and approval forces a new approval (D3). The description tells the assistant to point notes out to staff.

### D8. Creation, AI mark and cache

- `ContentBlockCreator` creates the `ContentBlock` from the draft and sets `created_by_ai = true` as an attribute, not through `$fillable`, so no admin form can set it.
- A Content migration adds `created_by_ai` (boolean, default false) to `content_blocks`; `ContentBlock` casts it. Admin edits leave it alone because the forms do not contain it.
- `AnnouncementResource` and `PopupResource` get a `created_by_ai` `TextColumn` after the text/title column: badge, `state()` returns the badge text or `''`, `sortable()`, `toggleable()`, labels `…table.created_by_ai.label|badge` (en, hu, ro), as `DiscountResource` does.
- `ContentBlockObserver` implements `ShouldHandleEventsAfterCommit`. Inside the tool's transaction the cache is otherwise forgotten before commit, and a storefront request in between would cache the old list for up to 300 s. Outside a transaction (admin pages) it still runs at once.

**Why a column:** the same reasons as D10 of the discount change: it survives `activitylog:clean` and sorts with a plain `sortable()`. `content_blocks` is fork-only, so there is no upstream merge cost.

### D9. The tool description is the model's operating manual

Both descriptions tell the assistant to:
- call the tool with everything the user asked for; word titles, texts and labels from the user's description, but never invent URLs, discount codes, dates or amounts, and ask for them when needed;
- give every text in every shop language (listed with the default first), each in its own language whatever language the user wrote in: the user's wording only under the language it is written in, translated into every other language (the default included) by the assistant, without asking;
- write formatting as Markdown (announcement: bold and italic only);
- leave out settings the user did not mention: the defaults apply and the summary shows them;
- give colours as hex codes, converting colour names itself;
- ask about exactly what a refusal reports, then call again;
- not restate or confirm the details: the chat shows the summary with Approve and Reject; after a rejection or change, call again;
- mention the summary's notes (popup overlap, unknown discount code) to the user;
- never say the record exists until the result says it was created.

The popup description also says only one popup shows per page and how the order works. Dates are in the shop timezone, with today's date, as in the discount tool.

### D10. Tests live in the admin suite

Feature tests go to `tests/admin/Feature/Filament/AiAssistant/Content/`, with a `TestCase` that extends the AI assistant `TestCase`, adds `ContentServiceProvider`, and registers the panel with `ContentPlugin` (as `BlogPanelTestServiceProvider` does, in place of `LunarPanelTestServiceProvider`). That way they run in CI and reuse the AI helpers (`makeAiStaff`, `toolContext`).

*Alternative:* a new `content` suite and autoload entry: not in the CI matrix, and it would need its own copy of the AI test setup.

## Risks / Trade-offs

- **[Machine translation is wrong or off-brand]** → Every language is in the summary before approval; staff can reject or edit the record afterwards in the admin.
- **[Staff approve without reading]** → The summary lists everything, the audit entry keeps the request, and the record can be deactivated or deleted in the admin. New content is visible at once, so this is the main residual risk; it is the same as saving the admin form.
- **[The extraction changes discount behaviour]** → Trait over the same `$problems` property, logger with identical properties; the discount tool's existing tests must pass unchanged.
- **[`ShouldHandleEventsAfterCommit` changes admin timing]** → Only when a transaction is open; Filament create/edit pages then clear the cache right after commit instead of before it, which is the correct order.
- **[Popup notes miss an edge]** → They are advisory; the storefront's own ordering stays the source of truth, and the description tells the assistant to mention them.
- **[A shop with many languages]** → Each text costs one entry per language; the refusal names exactly the missing ones.
- **[Prompt injection through chat text or existing titles]** → Only validated, typed fields are written; Markdown is escaped and unsafe links dropped; permission and approval are enforced in code.

## Migration Plan

1. Deploy and run `php artisan migrate`, which adds `content_blocks.created_by_ai` (hosts that disable Lunar migrations publish `lunar.content.migrations` first).
2. Shops that already allow the assistant to make changes get the two tools at once for staff with `ai:chat` and `content:manage`; others get them when an administrator turns the switch on.

**Rollback:** turn the switch off, or revert the release. Created announcements and popups stay and can be edited or deleted in the admin; the column can stay, older code ignores it.
