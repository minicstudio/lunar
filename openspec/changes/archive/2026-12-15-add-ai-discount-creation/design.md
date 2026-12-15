# Design

## Context

See proposal.md (Why) and `specs/discounts/ai-discount-creation/spec.md` for the behaviour.

**How the assistant runs today:**
- The admin chatbot is `minic/laravel-ai-assistant`. Locally it is a path repository at `../laravel-ai-assistant`. The laravel/ai SDK is 1.6.
- `ProcessAiMessage` is a queued job. It builds `Minic\LaravelAiAssistant\Assistant`, calls `continue($conversationId, $staff)` or `forUser($staff)`, then `prompt($message)`. The job runs on a queue worker, so `auth()->user()` is null there.
- Tools implement the package's `ToolInterface`. `SdkToolAdapter` passes `execute()` only the LLM arguments: no user, no conversation.
- `ToolRegistry::register()` drops a tool that `requiresLunar()` when `\Lunar\Lunar` does not exist. That class does not exist in this fork, so the package's own `StoreInsightsTool` is never registered. This is a pre-existing package issue and out of scope here.
- `SdkToolAdapter::schema()` maps `array` parameters to arrays of scalars and `object` to an empty object with no property schema. Nested structures cannot be described to the model.

**What laravel-ai-assistant's `add-approval-gated-write-tools` adds (this change builds on it):**
- a single `write_tools_enabled` switch on the settings page ("Allow the assistant to make changes"), off by default, shown only when a write tool is registered;
- `WriteToolInterface`: `availableFor($participant)`, `prepare($params, $context)` returning the summary to approve or refusing with a `WriteToolRefusal`, and `executeApproved($params, $context)`;
- a `ToolContext` with the participant, conversation ID, tool call ID, the user's latest message and the approved summary;
- the run pauses on a write tool call (SDK tool approvals); the Livewire chat shows the summary with Approve and Reject, and the decision resumes the run in the queue;
- write tools are kept out of `ToolRegistry::all()` and `enabled()`, so no settings page lists them among the tools to enable.

**How discounts are created today:**
- Admin UI: `ListDiscounts` has a create modal with name, handle, dates and type. `EditDiscount` holds the type data and the fixed-amount coupon rule. `ManageDiscountAvailability` holds channels and customer groups. `ManageDiscountLimitations` and the Buy X Get Y relation managers hold the related records.
- Discount types are `AdvancedAmountOff` and `BuyXGetY`. `AmountOff` is commented out in `DiscountManager::$types`.
- A discount applies only when it has an enabled channel pivot and an enabled customer group pivot (`scopeChannel`, `applyCustomerGroupScope`).
- Product-import's `TaxonomyCreator::createDiscount()` is the existing code-side precedent:
  - every channel enabled from now with no end;
  - every customer group enabled and visible;
  - a unique slug handle.
- The storefront keeps Algolia, Google Merchant, Meta and Mailchimp in step through Lunar admin events. `ModelChannelsUpdated` for a `Discount` is meant to resync every product it affects; lunar-frontend's `fix-discount-availability-resync` makes that work. Lunar admin also runs `sync_with_search()` on that event.
- `Discount` uses `LogsActivity` (log name `lunar`). Admin code writes extra entries with `activity()`.

## Goals / Non-Goals

**Goals:**
- Lunar code holds only the discount logic: validation, reference resolution, the summary, creation and audit. The approval flow, the acting user and the chat UI come from the package.
- A created discount is stored exactly as the admin UI would store it, apart from the `created_by_ai` mark (D10), so cart, order and storefront code needs no change.
- Approval is enforced in code (SDK and package), not by the prompt.
- The tool fails closed: no identifiable staff member or no permission means nothing is written.

**Non-Goals:**
- Updating or deleting discounts, and write tools for other models.
- An admin screen for the audit log. Entries can be queried in `activity_log`.

## Decisions

### D1. One `create_discount` write tool in the admin package, behind the settings switch

**What:**
- `Lunar\Admin\Support\AiAssistant\Tools\CreateDiscount\CreateDiscountTool` implements the package's `WriteToolInterface`. It follows the package's folder convention for complex tools: the main tool plus `final` collaborators.
- `LunarPanelProvider::boot()` registers it with `AiAssistant::registerTool()` when `Minic\LaravelAiAssistant\Contracts\WriteToolInterface` exists. An older package without write tools simply gets no tool.
- A shop offers the tool once an administrator turns on the settings page's single switch, `write_tools_enabled` (user decision). While it is off, the registry never offers the tool.
- Lunar overrides the settings page, so its `AiAssistantSettingsPage` adds the package's toggle to the Tools section, as the package page does: visible when `ToolRegistry::hasWriteTools()`, label and helper text as plain `__()` strings like the rest of that page. `save()` already stores every form field through `$settings->update($data)`.
- `availableFor($participant)` is true only for a `Staff` that passes `Gate::forUser($staff)->allows('sales:manage-discounts')` (admins pass). The package offers the tool only then.
- No toggle of its own: the package keeps write tools out of the `enabled_tools` options, so the page's tool checkboxes do not change.
- `requiresLunar()` returns `false`. Returning `true` would make the registry skip it, see Context.
- The label is `__('lunarpanel::discount.ai_tool.label')` in all 16 locales. The package uses it as the title of the approval card.

**Alternatives:**
- A toggle for this tool alone. Rejected by the user: one switch allows changes, and staff permissions decide who may make which.
- An environment variable per shop, or `LunarPanelProvider` switching it on for every shop. Rejected by the user: each shop decides on the settings page, like the other assistant settings.
- Putting the tool in the package would mean the package knows Lunar discount internals.

### D2. Approval comes from the package, on top of the SDK's tool approvals

**Flow:**
1. The model calls `create_discount` with the arguments.
2. The package calls `prepare()`:
   - a denied or invalid call throws `WriteToolRefusal` with the message for the model; the package returns it without asking for approval, and nothing executes;
   - a valid call returns the summary, built from the `DiscountDraft`.
3. The SDK pauses the run and stores the pending call on the conversation turn. The chat shows the tool label and the summary with Approve and Reject.
4. Approve: the package resumes the run in `ProcessAiMessage` and calls `executeApproved()` with the same arguments and a `ToolContext` that holds the approved summary.
5. Reject, or a new message instead of a decision: the SDK answers the call without running it.

**Why:**
- This is the flow merchants know from Shopify Sidekick: review the proposed discount, then click to create it.
- The pending call is durable in `agent_conversation_messages`. The previous plan's cache entry, confirmation UUID, same-invocation check and `Cache::lock` all go away, and so does the shared-cache requirement.
- The admin approves a summary the server built, not the model's paraphrase of it. A click on Approve is an explicit yes. The previous plan could only prove that a later message existed, not that it said yes.
- The acting staff member, the conversation and the chat message come from the package's `ToolContext`. The previous plan's `AiAssistantInvocationContext` and its `PromptingAgent` / `InvokingTool` listeners go away.

**Alternatives:**
- A cache-backed confirmation token checked against the invocation ID (the previous plan). It is more code, needs a shared persistent cache, and is weaker.
- Create the discount disabled, for the admin to enable. That leaves stray discounts and still needs a second step in another screen.
- Reply with a link to a prefilled admin create form. Then the chat cannot set availability and limitations, which live on other pages.

### D3. Parameters are flat scalars and arrays of strings

**Scalars:** `type` (`amount_off` | `buy_x_get_y`), `name`, `handle`, `starts_at`, `ends_at`, `priority`, `stop`, `coupon`, `max_uses`, `max_uses_per_user`, `percentage`, `free_shipping`, `min_qty`, `automatically_add_rewards`.

**Arrays of strings:**
- `fixed_amounts` and `min_cart_amounts`: `"10"` means the default currency, `"EUR=5"` names a currency.
- `channels`, `customer_groups`, `customers`.
- `limitations`, `exclusions`, `conditions`, `rewards`: each entry is `kind:reference`, where kind is `product`, `variant`, `collection` or `brand`. Examples: `collection:Summer`, `product:id:12`.

**Why:** `SdkToolAdapter` cannot describe nested objects. Flat strings work with every provider the settings page offers (Gemini, OpenAI, Anthropic). Four role-grouped arrays with a kind prefix keep the schema at about 23 parameters instead of about 40. The tool's refusal messages explain any malformed entry, so the model can correct it.

### D4. Validation turns parameters into an immutable `DiscountDraft`

**What:**
- `DiscountDraftFactory` validates the arguments against the spec rules (required essentials, ranges, type-specific settings, coupon and handle uniqueness, end after start, enabled currencies).
- It resolves references through `ReferenceResolver` and converts amounts to minor units with `Currency::factor`, as `EditDiscount::mutateFormDataBeforeSave()` does.
- The result is a `DiscountDraft`: resolved IDs, minor-unit amounts, absolute dates, the type class and the `data` array. A null start means "when created".
- Every failure becomes one `InvalidDiscountRequest` that lists all problems. The model can then ask the admin everything at once.
- `DiscountSummary` renders a draft as the approval text: one line per setting, defaults marked, resolved records as `name (id:n)`. It is built in the application locale from the admin discount form's labels (`lunarpanel::discount.form.*`) plus new `discount.ai_tool.*` keys.

**Fixed-amount coupon rule:** re-implemented as two checks (minimum present, minimum ≥ amount) instead of extracted from `EditDiscount`. This keeps the admin page untouched. The rule is pinned by tests on both sides.

**Date-only values:** start of day for `starts_at`, end of day for `ends_at`, in `config('app.timezone')`.

**Channels and customer groups (user decision):**
- When `channels` is left out and the shop has one channel, the factory uses it and marks it as a default.
- When the shop has several, it adds a problem that lists every channel as `name (id:n)`, so the assistant asks which ones.
- `customer_groups` works the same way.
- Named channels and groups resolve as before (D5). `DiscountCreator` enables the chosen ones and disables the rest (D7).

*Alternative:* every channel and customer group by default, as product-import's `TaxonomyCreator` does (the previous plan). Rejected by the user: in a shop with several the admin should choose, and in a shop with one there is nothing to ask.

### D5. References are resolved in one place

**`id:<n>`** loads by key through `modelClass()`.

**Otherwise:**
- **Products:** exact variant SKU, then `get_search_builder(Product::modelClass(), $term)`. This is the admin's own product search, and it uses Scout when `lunar.panel.scout_enabled` is on. Among the hits, an exact case-insensitive `attr('name')` match wins.
- **Variants:** exact SKU.
- **Collections:** the same search, then an exact translated name match.
- **Brands:** `name`.
- **Channels and customer groups:** `handle` or `name`.
- **Customers:** the first/last/company search used by `CustomerLimitationRelationManager`, or an exact user email.

**A bare number** (`product:24`) is matched both ways: as text, as above, and as an ID. Assistants often drop the `id:` prefix. Before this rule, the admin product search turned `24` into a product whose description contains "24", and nothing reported it. When the ID and the text point to different records, the reference is ambiguous.

Zero matches or more than one match fails with up to 5 candidates as `name (id:n)`.

### D6. Execution re-checks everything and is idempotent per tool call

`executeApproved()`:
1. Denies unless the context's participant is a `Staff` with the permission.
2. Looks for an `ai-assistant` entry with outcome `created` and the same tool call ID. If one exists, it returns that discount's result and writes nothing. A retried resume job therefore creates no duplicate.
3. Inside `DB::transaction`, rebuilds the draft from the approved arguments and renders its summary. If validation fails, or the summary differs from `$context->approvedSummary`, it writes nothing and returns the problems or the new summary. The assistant then calls the tool again, and the admin approves the new summary.
4. Writes the draft through `DiscountCreator` and the `created` audit entry in the same transaction.
5. Returns the discount ID, name and `DiscountResource::getUrl('edit', ['record' => $discount], panel: 'lunar')`. The panel is named because there is no current panel in the worker.

**Why compare summaries:** the data can change between the summary and the click (a coupon taken, a collection renamed). Comparing the rendered summaries makes "creates exactly what was approved" hold without storing the draft anywhere.

### D7. `DiscountCreator` writes like the admin, then dispatches `ModelChannelsUpdated`

**Inside the transaction:**
- `Discount::modelClass()::create(...)` with the type class, `created_by_ai` true (D10) and `data`, using the same keys as the admin form:
  - Advanced amount off: `percentage`, `fixed_value`, `fixed_values`, `free_shipping`;
  - Buy X Get Y: `min_qty`, `reward_qty` 1, `max_reward_qty` 1, `automatically_add_rewards`;
  - both: `min_prices`.
- `channels()->sync()`: the chosen channels with `enabled`, `starts_at` now and `ends_at` null; every other channel disabled.
- `customerGroups()->sync()`: the chosen groups with `enabled`, `visible`, `starts_at` now and `ends_at` null; every other group disabled and hidden.
- `customers()->sync()`.
- `discountables()->create()` for:
  - product and variant limitations and exclusions;
  - product, variant and collection conditions and rewards.
- `collections()` and `brands()` attach with pivot `type` `limitation` or `exclusion`.

**After commit:** `ModelChannelsUpdated::dispatch($discount)`. This is what the admin dispatches after editing a discount's channel availability. Lunar runs `sync_with_search()`, and the storefront resyncs the affected products, global or limited, in one pass once lunar-frontend's fix is in.

**Alternative:** replay the relation managers' `BeforeDiscountLimitationAttached` plus one `DiscountLimitationAttached` per item. That queues one sync per item on top of the full one. `SyncDiscountChangeToAlgolia` also throws when the event has no `discountable_type` / `discountable_id`, as with customer limitations. Not chosen.

### D8. Audit entries through spatie activitylog

**What:** `AiDiscountAuditLogger` writes one entry per tool call:

```php
activity('ai-assistant')
    ->causedBy($staff)
    ->performedOn($discount)   // created only
    ->event($step)             // prepare | execute
    ->withProperties([
        'tool' => 'create_discount',
        'outcome' => $outcome,  // requested | created | invalid | denied | failed
        'prompt' => $context->userMessage,
        'conversation_id' => $context->conversationId,
        'tool_call_id' => $context->toolCallId,
        'arguments' => $arguments,
        'result' => $resultOrSummary,
    ])
    ->log($outcome);
```

When there is no staff member, the entry has no causer and outcome `denied`. The `created` entry is written inside the creation transaction (D6).

**Rejections** are not duplicated here: the SDK stores the rejection on the conversation turn, and nothing was written.

**Causer of the model's own entries:** during the create transaction the tool sets `app(CauserResolver::class)->setCauser($staff)` and resets it to null in `finally`. The discount's `lunar` `created` entry is then attributed to the staff member, as an admin-created discount would be.

**Why:** it is the existing audit mechanism, needs no new table, and the user chose it.

### D9. The tool description is the model's operating manual

The description tells the assistant to:
- call the tool with everything the admin said, without inventing values;
- leave channels and customer groups out unless the admin names some: the tool uses a shop's only channel or customer group, and lists them when there is a choice;
- leave limitations out when the admin names no products: a discount without limitations applies to every product;
- not look for a customer group for "logged-in" or "registered" customers: Lunar has no such setting, and `max_uses_per_user` already keeps guests out, because Lunar applies such a discount only to a cart with a user;
- ask the admin for whatever a refusal reports missing or ambiguous;
- not restate or ask for confirmation of the details itself: the chat shows the summary with Approve and Reject;
- after a rejection or a change, call the tool again with the corrected arguments;
- never say a discount exists until the tool result says it was created.

The `channels` and `customer_groups` parameter descriptions say the same as the channel bullet.

Tool results and refusals are English plain text for the model. The assistant answers in the admin's language as it does today.

Unexpected exceptions return a generic "the discount was not created" message, go to `Log::error` with the exception, and are audited as `failed`.

### D10. Discounts the tool creates are marked with `created_by_ai`

**What (user decision):**
- A core migration adds a boolean `created_by_ai` column, default false, to `lunar_discounts`. `Discount` casts it to boolean.
- `DiscountCreator` sets it to true (D7). Nothing else sets it, and the admin forms neither show nor change it.
- `DiscountResource::getTableColumns()` gets a `created_by_ai` column after the name: an "AI" badge for marked discounts and nothing for the others, `sortable()` and `toggleable()` like the name and date columns.
- The column label and the badge text are `lunarpanel::discount.table.created_by_ai.*` keys in all 16 locales.

**Why a column:**
- It survives `activitylog:clean`, which can delete entries older than `activitylog.delete_records_older_than_days` (365).
- It sorts with a plain `sortable()`.
- The fork already adds columns to core tables (`published_at` on products, `display_in_header` on collection customer groups). The column and the table column are additive, so upstream merges stay simple.

**Alternatives:**
- Derive the mark from the `ai-assistant` `created` activity entries. Rejected by the user: the badge would disappear when the log is cleaned, and sorting needs a subquery.
- A key in `data`. `data` holds the discount type's settings, and sorting by it needs a JSON path.

## Risks / Trade-offs

- **[The admin approves without reading]** → The summary lists every setting, default and resolved record. The audit entry shows the request. An unwanted discount can be deleted in the admin.
- **[Data changes between the summary and the click]** → Execution re-validates and compares summaries (D6). Anything different needs a new approval.
- **[Coupling to the SDK's approval API]** → The package wraps it. This change depends only on `WriteToolInterface` and `ToolContext`, and its tests call `prepare()` and `executeApproved()` directly.
- **[Nobody turns the switch on]** → The assistant then has no create tool and stays read-only, which is safe. `docs/ai-assistant.md` describes the switch.
- **[A shop has not published the package migration]** → Saving the settings page fails on the missing column. The migration plan and `docs/ai-assistant.md` include publishing the package migrations.
- **[Full storefront resync for a global automatic discount]** → This is the same cost as enabling a channel for such a discount in the admin today.
- **[Prompt injection through record names or chat text]** → The tool writes only validated, typed fields. The permission check and the approval are enforced in code, and the summary the admin approves is built by the server.
- **[Wrong reference match]** → Exact matches win, anything else is ambiguous, and the summary shows every resolved record with its ID before anything is written.
- **[A shop with several customer groups or channels gets a question for every discount]** → One answer per discount covers it, and "all of them" works because the refusal lists every one.

## Migration Plan

1. Release laravel-ai-assistant with write tools, and deploy lunar-frontend's `fix-discount-availability-resync`.
2. Deploy and run `migrate`, which adds `created_by_ai` to `lunar_discounts`. No config to publish.
3. In each shop, publish the package migrations (`php artisan vendor:publish --tag=laravel-ai-assistant-migrations`) and run `migrate`. Where the tool is wanted, an administrator turns on "Allow the assistant to make changes" on the AI Assistant settings page.
4. Staff who should use it need `ai:chat` and `sales:manage-discounts`.

**Rollback:** turn the switch off on the settings page, or revert the release. Discounts already created stay, and can be edited or deleted in the admin. The `created_by_ai` column can stay: older code ignores it.
