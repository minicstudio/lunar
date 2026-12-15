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

## Permissions

Created idempotently by `EnsureAiAssistantPermissions` (a Lunar migration state), shown
in **Settings → Staff** grouped under `ai`:

| Permission | Grants access to |
| --- | --- |
| `ai:manage-settings` | The AI Assistant **Settings** page |
| `ai:chat` | The AI Assistant **Chat** page and the floating **chat bubble** |

Administrators always pass (Lunar's `Gate::after`). The chat page and bubble additionally depend on
the corresponding toggles in the AI Assistant settings. The [Create discount](#create-discount-tool)
tool also needs `sales:manage-discounts`.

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
