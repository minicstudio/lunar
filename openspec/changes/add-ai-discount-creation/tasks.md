# Tasks

Prerequisites: laravel-ai-assistant's `add-approval-gated-write-tools` is implemented in `../laravel-ai-assistant` (this repo loads it as a path repository), and lunar-frontend's `fix-discount-availability-resync` is implemented for the end-to-end check in 5.3.

Run tests with `php -d memory_limit=-1 vendor/bin/pest <path>`. The new tests live in `tests/admin/Feature/Filament/AiAssistant/`. They use that folder's `TestCase`, which loads the assistant package migrations. Code goes under `packages/admin/src/Support/AiAssistant/` (see design D1). Run `vendor/bin/pint --dirty --format agent` after each group.

## 1. Tool registration and availability

- [x] 1.1 Run `composer update minic/laravel-ai-assistant` so the path repository brings in `WriteToolInterface`. Verify `php artisan tinker --execute 'var_dump(interface_exists(\Minic\LaravelAiAssistant\Contracts\WriteToolInterface::class));'` prints `true`.
- [x] 1.2 Add a `CreateDiscountTool` skeleton implementing `WriteToolInterface`:
  - `name()` is `create_discount`;
  - `label()` is `__('lunarpanel::discount.ai_tool.label')`;
  - `requiresLunar()` returns `false`;
  - `settings()` returns `[]`;
  - `parameters()` lists every parameter from design D3 with descriptions;
  - `description()` is the operating manual from design D9;
  - `availableFor()` allows only a `Staff` with `sales:manage-discounts` (`Gate::forUser()`; admins pass).

  Register the tool in `LunarPanelProvider::boot()` with `AiAssistant::registerTool()`, guarded by `interface_exists(WriteToolInterface::class)`. Add the `ai_tool.label` key to `packages/admin/resources/lang/*/discount.php` in all 16 locales.

  Verify:
  - a test that, with `write_tools_enabled` on in `AiAssistantSettings`, `app(ToolRegistry::class)->writeToolsFor($staff, $settings)` contains `create_discount` for staff with the permission and for an admin, and not for staff without it;
  - a test that, with the default settings, `writeToolsFor()` is empty even for an admin;
  - a test that `all()` does not contain it and the AI Assistant settings page does not list it among the tools to enable;
  - `php .claude/skills/lunar-pr-review/scripts/missing-translations.php` reports nothing missing for `discount.php`.

- [x] 1.3 Add the `write_tools_enabled` toggle to the Tools section of `packages/admin/src/Filament/Pages/AiAssistantSettingsPage.php` (design D1), visible when `ToolRegistry::hasWriteTools()`, with the package page's label and helper text. Verify with a Livewire test that the toggle shows, saves to `AiAssistantSettings`, and that `create_discount` is not among the `enabled_tools` options.

## 2. Validation, reference resolution and the approval summary

- [x] 2.1 Add `ReferenceResolver` (design D5):
  - `id:<n>` for every kind;
  - product by exact variant SKU, then `get_search_builder()` with an exact name preferred;
  - variant by SKU;
  - collection by search with an exact translated name;
  - brand by name;
  - channel and customer group by handle or name;
  - customer by first/last/company name or user email;
  - a bare number also by ID.

  It returns one model, or fails with up to 5 `name (id:n)` candidates. Verify with `ReferenceResolverTest`, which covers each kind with factories:
  - unique match;
  - `id:` match;
  - a bare-number ID match, and a bare number that is ambiguous because another product's text contains it;
  - an unknown reference;
  - an ambiguous reference that lists its candidates;
  - SKU winning over a name.
- [x] 2.2 Add `DiscountDraft` (immutable) and `DiscountDraftFactory` (design D4). The factory covers:
  - the required essentials per type;
  - the defaults: every channel, every customer group, start when created, no end, priority 1, stop off, min qty 1, automatic rewards off;
  - a unique slug handle with a `-2`, `-3` suffix when defaulted;
  - a taken explicit handle and a taken coupon (case-insensitive, stored in upper case);
  - end after start, and date-only start/end of day in the app timezone;
  - priority 1–100 and positive usage limits;
  - percentage 0–100 xor fixed amounts;
  - free shipping only for amount off;
  - Buy X Get Y needing conditions and rewards, with reward and max reward quantity fixed to 1;
  - limitations and exclusions only for amount off, conditions and rewards only for Buy X Get Y;
  - `CODE=amount` parsing for enabled currencies and major-to-minor conversion;
  - the fixed-amount coupon minimum-cart rule.

  It collects all problems into one `InvalidDiscountRequest`. Verify with `DiscountDraftFactoryTest`: one case per scenario under the spec's "Missing essentials", "Defaults", "Common discount settings", "Common settings are validated", "Advanced amount off", "fixed-amount coupon" and "Buy X Get Y" requirements.
- [x] 2.3 Add `DiscountSummary` (design D4) and the remaining `discount.ai_tool.*` summary keys in all 16 locales. Implement `prepare()`:
  - throw `WriteToolRefusal` with "denied" when the context has no participant, it is not a `Staff`, or it lacks the permission;
  - build the draft; an `InvalidDiscountRequest` becomes a `WriteToolRefusal` with the problem list;
  - return the summary of every setting and resolved record with IDs;
  - an unexpected exception becomes a refusal with a generic message and is logged.

  Verify with `CreateDiscountToolPrepareTest`:
  - a valid request returns a summary that names the defaults and resolved IDs, and writes no discount;
  - staff without the permission and a missing participant are refused as denied;
  - invalid input is refused with the listed problems;
  - the missing-translations script still reports nothing missing.
- [x] 2.4 Ask for channels and customer groups only when there is a choice (design D4, D9):
  - `DiscountDraftFactory` defaults a left-out `channels` or `customer_groups` to the shop's only channel or customer group, marked as a default;
  - with several and none named, it adds a problem that lists every one as `name (id:n)`;
  - the tool description and the `channels` / `customer_groups` parameter descriptions follow D9, including the bullets on limitations and logged-in customers.

  Verify with `DiscountDraftFactoryTest` and `CreateDiscountToolPrepareTest`:
  - one channel and one customer group: both used, marked as defaults in the summary, no problem;
  - several customer groups, none named: refused, with every group and its ID listed; the same for several channels;
  - several customer groups, some named: only the named ones, not marked as defaults;
  - the existing "fills in the defaults of a minimal request" case, which adds a second customer group and expects both, now expects the refusal.

## 3. Creation

- [x] 3.1 Add `DiscountCreator` (design D7). Inside `DB::transaction` it writes:
  - the discount (type class, `data` keys as in the admin form, coupon, limits, dates);
  - the channel pivots with `enabled`, `starts_at` now and `ends_at` null;
  - the customer group pivots with `enabled`, `visible`, `starts_at` now and `ends_at` null;
  - the customer restriction;
  - discountables for product and variant limitations and exclusions, and for product, variant and collection conditions and rewards;
  - the collection and brand pivots typed `limitation` or `exclusion`.

  After commit it dispatches `ModelChannelsUpdated` for the discount. Verify with `DiscountCreatorTest`:
  - the stored rows equal what the admin pages store for the same settings;
  - a failure while writing a related record leaves no rows (all-or-nothing);
  - `ModelChannelsUpdated` is dispatched once, after commit (`Event::fake`);
  - a created automatic 10% discount limited to a collection takes 10% off a matching cart line and nothing off another line (cart calculate).
- [x] 3.2 Implement `executeApproved()` (design D6):
  - deny unless the participant is a `Staff` with the permission;
  - return the existing discount when a `created` audit entry has the same tool call ID;
  - inside the transaction, rebuild the draft, compare its summary with `$context->approvedSummary`, create through `DiscountCreator`;
  - return the ID, name and `DiscountResource::getUrl('edit', ['record' => $discount], panel: 'lunar')`.

  Verify with `CreateDiscountToolExecuteTest`, which calls `prepare()` and then `executeApproved()` with a `ToolContext` carrying the prepared summary, and covers:
  - approved → created exactly as summarized;
  - a coupon taken between prepare and execute fails without writing anything;
  - a summary that changed (a renamed collection) fails and returns the new summary;
  - the same tool call ID executed twice creates one discount;
  - staff who lost the permission are denied.
- [x] 3.3 Mark the discounts the tool creates (design D10):
  - a core migration adds `created_by_ai` (boolean, default false) to `lunar_discounts`, and `Discount` casts it;
  - `DiscountCreator` sets it to true;
  - `DiscountResource::getTableColumns()` adds the badge column after the name, `sortable()` and `toggleable()`, with `discount.table.created_by_ai.label` and `.badge` in all 16 locales.

  Verify:
  - `DiscountCreatorTest`: a created discount has `created_by_ai` true, and a factory-made discount false;
  - `ListDiscountsTest`: the badge shows for a marked discount and not for another, and sorting the column descending lists the marked one first;
  - the missing-translations script reports nothing missing for `discount.php`.

## 4. Audit logging

- [x] 4.1 Add `AiDiscountAuditLogger` (design D8) and call it once per `prepare()` or `executeApproved()`. The entry uses log name `ai-assistant`, has the staff member as causer, the discount as subject when one was created, the step as event, the outcome as description and the properties from D8. Write the `created` entry inside the creation transaction. While `DiscountCreator` runs, set `CauserResolver::setCauser($staff)` and reset it in `finally`.

  Verify with `CreateDiscountToolAuditTest`. Each outcome writes one entry with the expected outcome, causer, prompt, conversation ID, tool call ID and arguments: requested, created, invalid, denied (with and without a staff member) and failed. A failed creation leaves no `created` entry. The discount's own `lunar` `created` entry has the staff member as causer, and the causer resolver is null afterwards.

## 5. Documentation and integration check

- [x] 5.1 Update the docs (first written before 2.4 and 3.3; bring them in line):
  - in `docs/ai-assistant.md`, describe the Create discount tool: that an administrator allows it with the "Allow the assistant to make changes" switch on the AI Assistant settings page, after the shop published the package migrations; the required permissions, the Approve/Reject flow, the defaults, when it asks about channels and customer groups, the `ai-assistant` activity log entries and the AI badge in the discount list;
  - in `docs/system/CODE_MAP.md`, add the `packages/admin/src/Support/AiAssistant/` entry;
  - keep the branch's entry in `docs/changelog/2026-12-14.md` per `docs/changelog/CHANGELOG.md`, covering the channel and customer group questions and the AI badge.

  Verify the docs name only classes, keys and permissions that exist after groups 1–4.
- [x] 5.2 Run the full AI Assistant and discount test folders:

  ```
  php -d memory_limit=-1 vendor/bin/pest tests/admin/Feature/Filament/AiAssistant tests/admin/Feature/Filament/Resources/DiscountResource
  ```

  Run `vendor/bin/pint --test` on the changed paths and `vendor/bin/phpstan analyse --memory-limit=-1 --no-progress`. Verify the tests are green, Pint is clean, and PHPStan has no new errors beyond the known pre-existing ones.
- [ ] 5.3 End-to-end check on `webshop-demo.test`, which loads the local monorepo, laravel-ai-assistant and lunar-frontend:
  1. Publish the package migrations and run `migrate` on webshop-demo (lerd `exec`), and turn the switch on: on the settings page, or with tinker `AiAssistantSettings::instance()->update(['write_tools_enabled' => true])`. Then, in the chat, ask for "15% off the <existing collection> until the end of next month, coupon TEST15".
  2. Drive the worker with lerd `exec` artisan `queue:work --stop-when-empty`.
  3. Click Approve on the summary, and drive the worker again.
  4. Ask for a second discount and click Reject.
  5. Ask for "15% off, coupon LOGIN15, for logged-in customers, once per customer and once in total".

  Verify:
  - the summary lists defaults and resolved IDs;
  - while webshop-demo has one channel and one customer group, the assistant asks about neither, nor about limitations in step 5, whose summary has max uses 1 and max uses per user 1;
  - the first discount appears in the admin with that collection limitation, the Webstore channel and the Retail group, and the storefront resync jobs were queued;
  - the discount list shows the AI badge for it, and sorting by that column puts it first;
  - the rejected request created nothing;
  - the `ai-assistant` activity entries exist for both requests and the creation.

  The staff login needs the user, see the webshop-demo memory.

## Workflow follow-up

- Land laravel-ai-assistant's `add-approval-gated-write-tools` and lunar-frontend's `fix-discount-availability-resync` first, and tag the laravel-ai-assistant release before deploying.
- In each shop, publish the package migrations and run `migrate`; an administrator turns the switch on where the tool is wanted.
- Archive the change after review, which syncs `discounts/ai-discount-creation` into `openspec/specs/`.
