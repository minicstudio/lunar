# Proposal

## Why

LFP-838: the admin AI assistant can create discounts (LFP-833) but not storefront content. Shop staff want to describe a banner or a popup in the chat ("a red banner on top: free shipping over 300 lei until Sunday", "a popup on the product pages with the code WINTER10") and have the assistant set it up, instead of filling in the Content forms in every language.

Announcements and popups are shown to every visitor as soon as they are saved. The ticket asks the assistant to ask back when information it needs is missing or unclear, and to log every request so the team can tell exactly what happened if something goes wrong.

## What Changes

- **"Banner" means the announcement bar (user decision).** The Content package's Announcements (the bar above the storefront header; its admin form is titled "Banner content / Banner text") are the banners. Hero slides are out of scope: the storefront hides a slide without an image, and the chat cannot take an image.
- **Two new write tools in the Content package:**
  - `create_announcement`: text, an optional link with its label, background and text colour, whether visitors can close it, active, sort order, start and end.
  - `create_popup`: title, body, discount code, button label and URL, the pages it shows on, delay, width, show once, active, sort order, start and end.

  Both work like `create_discount`. They are offered only while an administrator has turned on **Allow the assistant to make changes** on the AI Assistant settings page (the package's single write tools switch; no toggle of their own), and only to staff who can use the assistant (`ai:chat`) and manage content (`content:manage`, or administrators). A tool is offered only when its Content resource is enabled in the admin panel.
- **The admin approves in the chat before anything is written.** The tool validates the request first. A missing, invalid or unclear setting is refused without asking for approval, and the assistant asks the staff member. A valid request shows a summary of exactly what will be created, with Approve and Reject: every setting, every language of every text, and the defaults marked. Only Approve creates the announcement or popup, and only if it would still match the summary.
- **Every shop language is filled in (user decision).** Texts are given per language. Each is written in its own language whatever language the staff member wrote in: the staff member's wording goes only under the language it is written in, and the assistant translates it into every other shop language itself, the default one included. The tool refuses a text that lacks a shop language, so the summary always shows every translation for approval. The assistant may word the copy (title, text, labels) from the staff member's description, but must not invent facts: links, discount codes, dates and amounts come from the staff member, or the assistant asks for them.
- **What the tool asks back about.** A link or button needs both its URL and its label; a URL must be an absolute `http(s)` URL; colours must be hex; dates must be valid with the end after the start; popup pages must be known page types. The tool never asks about settings with a default.
- **Defaults when the request does not say otherwise,** as the admin forms default them: active, sort order 0, shown from now with no end. Announcements use the storefront's primary colour as background, white text, and cannot be closed. Popups show on every page type after 5 seconds, at 60% width, once per visitor.
- **Notes in the popup summary.** The storefront shows only one popup per page: the first active one by sort order. When an active popup shares pages and dates with the new one, the summary says which of the two shows on those pages. When a discount code matches no discount's coupon, the summary says so. These are notes, not refusals: the staff member decides.
- **AI-created content is marked (user decision).** A new `created_by_ai` column on `content_blocks` is set by the tools. The admin Announcements and Popups lists show a sortable "AI" badge column for these records, as the discount list does.
- **Audit log.** Every call writes an `ai-assistant` activity log entry, exactly like the discount tool: causer, the staff member's chat message, conversation and tool call IDs, arguments, outcome, and the created record as subject.
- **Shared AI tool code in the admin package.** The discount tool's audit logger and its argument readers (text, numbers, booleans, lists, dates) move to `Lunar\Admin\Support\AiAssistant` so the Content tools reuse them. The discount tool's behaviour and its audit entries do not change.
- **Storefront cache cleared after commit.** `ContentBlockObserver` clears the storefront content cache after the transaction commits, so a page rendered while the tool is saving cannot cache the old list for five minutes.
- **Out of scope:** hero slides and other content types; changing or deleting existing announcements or popups; links built from a product or collection name (the staff member gives the URL); approvals in the JS embed widget.

**No sibling changes are needed.** `laravel-ai-assistant` 1.4 already supports several write tools, per-user availability and the approval card; lunar-frontend reads announcements and popups from `content_blocks` and its cache, which the observer clears. No OpenSpec change is created in `../laravel-ai-assistant` or `../lunar-frontend`.

## Capabilities

### New Capabilities
- `content/ai-content-creation`: how the admin AI assistant creates announcements and popups from a chat request after the staff member approves a summary. Covers the settings, translations, defaults, validation and questions, permissions, approval, popup notes, audit logging and the AI mark in the Content lists.

### Modified Capabilities
<!-- None. `discounts/ai-discount-creation` keeps its behaviour and audit entries; only its code moves to shared classes. -->

## Impact

- **Code (`packages/content`):**
  - the two tools and their collaborators under `src/Support/AiAssistant/`;
  - tool registration in `ContentPlugin::register()`, per enabled resource, guarded by `interface_exists`;
  - a migration adding `content_blocks.created_by_ai` (boolean, default false) and its cast on `ContentBlock`;
  - the sortable AI badge column in `AnnouncementResource` and `PopupResource`;
  - `ContentBlockObserver` handles events after commit;
  - tool labels, summary labels and badge column translations in `en`, `hu` and `ro`.
- **Code (`packages/admin`):** `AiToolAuditLogger` and `ToolArguments` under `src/Support/AiAssistant/`, extracted from the discount tool; `CreateDiscountTool` and `DiscountDraftFactory` use them.
- **Dependencies:** none new; `minic/laravel-ai-assistant` ^1.4 is already required.
- **Data:** one Content migration; announcements and popups are written to `content_blocks` exactly as the admin create pages write them, plus `created_by_ai`. Audit entries go to `activity_log`, log name `ai-assistant`.
- **Runtime:** creation runs in the queued `ProcessAiMessage` job, which already needs a queue worker.
- **Docs:** `docs/ai-assistant.md`, `docs/system/CODE_MAP.md`, `UPGRADE.md`, a changelog entry.
- **Tests:** new feature tests under `tests/admin/Feature/Filament/AiAssistant/Content/`; the existing discount tool tests must pass unchanged.
