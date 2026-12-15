# Proposal

## Why

LFP-833: the admin AI chatbot (`minic/laravel-ai-assistant`, wired into the Lunar panel by `Lunar\Admin\Filament\AiAssistantPlugin`) can only read the database today. Shop staff want to describe a discount in a chat message ("15% off the Summer collection until the end of August, coupon SUMMER15, max 100 uses") and have the assistant set it up, instead of going through the create modal and then the availability and limitations pages.

Creating a discount is a write that affects prices on the storefront and in the product feeds. The ticket asks the assistant to ask back when something it needs is missing, and to log every request so the team can tell exactly what happened if something goes wrong.

## What Changes

- **New `create_discount` write tool** in the admin package. A shop offers it once an administrator turns on the single "Allow the assistant to make changes" switch on the AI Assistant settings page. The switch comes from the package, is off by default and covers every write tool; the discount tool has no toggle of its own (user decision). Staff who can use the assistant (`ai:chat`) and manage discounts (`sales:manage-discounts`, or administrators) get it; nobody else is offered it. It can create either registered discount type and set every setting the admin UI offers.
  - **Advanced amount off:** percentage or fixed amount, free shipping.
  - **Buy X Get Y:** minimum quantity, automatic rewards, condition products/collections, reward products/collections.
  - **For both types:**
    - name, handle, start and end, priority, stop;
    - coupon, max uses, max uses per user, minimum cart amount;
    - channels and customer groups;
    - product, variant, collection and brand limitations and exclusions;
    - customer restriction.

  The assistant refers to records by name, SKU, handle, email or `id:<n>`. The tool resolves each reference to exactly one record. When a reference matches no record or several records, the tool lists the candidates and the assistant asks the admin.
- **The admin approves in the chat before anything is written (user decision, as in Shopify Sidekick's "Review new discount").** The assistant calls `create_discount` with everything the admin said. The tool validates the request and resolves every reference first.
  - When something is missing, invalid or ambiguous, the tool refuses the call without asking for approval, and the assistant asks the admin.
  - When the request is valid, the chat shows a summary of exactly what will be created, with Approve and Reject buttons. The summary includes every default the tool filled in and every resolved record with its ID.

  The discount is created only when the admin clicks Approve. Reject, or a new chat message instead of a decision, creates nothing. When the admin changes something ("make it 20%"), the assistant calls the tool again and the new summary needs approval. The laravel/ai SDK stores the pending call with the conversation, so there is no cache entry and no confirmation token.
- **Defaults when the prompt does not say otherwise:**
  - the discount starts when it is created and has no end;
  - it applies in the shop's channel when the shop has only one, and to the shop's customer group when it has only one;
  - priority is 1 and stop is off;
  - the handle is a unique slug of the name.

  The summary shows all of these defaults.
- **Channels and customer groups are asked for only when there is a choice (user decision).** When the shop has more than one channel and the request names none, the tool refuses the call and lists every channel, and the assistant asks which ones to use. Customer groups work the same way. The chosen ones are enabled (customer groups also visible) from when the discount is created, and every other one is disabled, as the admin availability page stores them.
- **The assistant does not ask about what it may leave out.** The tool description tells it that:
  - channels and customer groups are left out unless the admin names some;
  - a discount without limitations applies to every product;
  - a per-customer usage limit already keeps guests out, so "logged-in customers" needs no customer group.
- **Discounts the assistant creates are marked (user decision).** The tool stores a new `created_by_ai` flag on the discount. The admin discount list shows an "AI" badge for these discounts in a column of its own, and the list can be sorted by that column, as by name or dates. Discounts created in any other way get no badge.
- **Same permissions and side effects as the admin UI.**
  - Only staff who have `sales:manage-discounts` (or are admins) are offered the tool, and the tool checks it again before writing.
  - Creation runs in one transaction.
  - After the transaction commits, the tool dispatches `ModelChannelsUpdated` for the discount, as the admin availability page does. Scout and the storefront's Algolia, Google Merchant, Meta and Mailchimp listeners then resync the affected products.
- **Audit log in the activity log (user decision).** Every call of the tool writes an `ai-assistant` activity entry: when a summary is shown for approval, when the discount is created, and when the call is invalid, denied or fails. The entry holds:
  - the staff member who chatted, as the causer;
  - the admin's latest chat message;
  - the conversation ID and the tool call ID;
  - the tool arguments;
  - the outcome and the created discount, as the subject.

  The Approve or Reject decision itself is stored on the conversation turn by the SDK. The discount's own `created` activity entries are also attributed to that staff member.
- **Out of scope.** Editing or deleting existing discounts. Approvals in the JS embed widget: the package offers write tools only in the Livewire chat.

**Depends on two sibling changes**, each implemented in its own repository, which must land first:
- laravel-ai-assistant's change `add-approval-gated-write-tools` (in `../laravel-ai-assistant`). It adds write tools behind one settings switch that is off by default and shown only to hosts with a write tool, so every other host keeps a read-only assistant and an unchanged settings page. It also adds per-user tool availability, the acting user and conversation passed to the tool, and Approve/Reject in the chat UI on top of the SDK's tool approvals.
- lunar-frontend's change `fix-discount-availability-resync` (in `../lunar-frontend`). Today the storefront's `ModelChannelsUpdated` listener fails for discounts: it passes the discount to jobs that expect a product. So neither the admin availability page nor this tool resyncs the storefront yet.

## Capabilities

### New Capabilities
- `discounts/ai-discount-creation`: how the admin AI assistant creates discounts from a chat request after the admin approves a summary. Covers the supported settings, reference resolution, defaults, validation, permissions, approval, storefront resync, audit logging and the AI mark in the discount list.

### Modified Capabilities
<!-- None. `discounts/discount-free-shipping` is unchanged: the tool sets `data.free_shipping` exactly as the admin toggle does. -->

## Impact

- **Code (`packages/admin`):**
  - the new tool and its collaborators under `src/Support/AiAssistant/`;
  - tool registration in `LunarPanelProvider`, guarded by `interface_exists`;
  - the package's write-tools switch on Lunar's own `Filament/Pages/AiAssistantSettingsPage` (Lunar overrides the package page);
  - the sortable AI badge column in `DiscountResource`'s discount table;
  - translations of the tool label, the approval summary labels and the AI badge column in all 16 `lunarpanel` locales.
- **Code (`packages/core`):** a migration that adds a boolean `created_by_ai` column, default false, to `lunar_discounts`, and its cast on `Discount`.
- **Dependencies:** the laravel-ai-assistant version with write tools. Locally it is the `../laravel-ai-assistant` path repository; tag a release before deploying.
- **Data:** one Lunar migration adds `created_by_ai` to `lunar_discounts` (default false, so existing discounts get no badge); the package adds one settings column (see Settings). Discounts, discountables, collection/brand/customer pivots, channel and customer group pivots are written exactly as the admin UI writes them. Audit entries go to the existing `activity_log` table, log name `ai-assistant`. Pending approvals live in the SDK's existing conversation tables.
- **Settings:** each shop publishes the package's migration for the switch (`php artisan vendor:publish --tag=laravel-ai-assistant-migrations`, then `migrate`). Until an administrator turns the switch on, the shop keeps the read-only assistant.
- **Runtime:** creation runs inside the queued `ProcessAiMessage` job, so it needs a queue worker, which the assistant needs already.
- **Docs:** `docs/ai-assistant.md` (the tool, the settings switch and the package migration, who gets it, when it asks about channels and customer groups, the approval flow, logging and the AI badge), `docs/system/CODE_MAP.md`, a changelog entry.
- **Tests:** new feature tests under `tests/admin/Feature/Filament/AiAssistant/`, and the badge column in `ListDiscountsTest`.
