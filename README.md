# Sunrice AI Assistant

An AI assistant inside the Sunrice admin for the staff of a Sunrice Commerce store. Admins ask about sales, stock and orders, and have it edit products, pages, menus, store settings and the theme's templates. Every change goes live immediately, is logged, and shows in the chat as a card with what it was before, what it is now and an **Undo** button.

- **Backend:** [Laravel AI SDK](https://github.com/laravel/ai) (`laravel/ai`). It provides agents, tools, conversations, provider failover and the Vercel AI SDK stream protocol.
- **Frontend:** a React page in the Sunrice admin (Inertia, React 19, the panel's own UI components). It uses `@ai-sdk/react`'s `useChat` and [Streamdown](https://streamdown.ai) for streamed Markdown.
- **Providers:** OpenRouter first, Meta's own Model API (`muse-ember-1.1`), OpenAI, Anthropic and any OpenAI-compatible server. Fallbacks are tried in order when a provider is down, rate limited or out of credit before the first streamed token.

## Contents

- [Requirements](#requirements)
- [Install](#install)
- [.env keys](#env-keys)
- [Configuration](#configuration)
- [Switching it off](#switching-it-off)
- [Permissions](#permissions)
- [What the assistant can do](#what-the-assistant-can-do)
- [Guardrails](#guardrails)
- [Templates and stylesheets](#templates-and-stylesheets)
- [Limits and usage](#limits-and-usage)
- [Logs](#logs)
- [Adding a tool](#adding-a-tool)
- [For customers: not ready yet](#for-customers-not-ready-yet)
- [Development](#development)

## Requirements

- PHP 8.4, Laravel 13
- `sunrice/admin` ^0.8.14
- `sunrice/cms` ^0.8.14 and `sunrice/commerce` ^0.6.135, for the assistant of a store's staff. The package installs without them, and then adds nothing to the admin. An assistant for the customers of a multi-tenant app is being built: see [For customers](#for-customers-not-ready-yet).
- Commerce's **Store tools for AI agents** module (`ai_tools`, on by default). The read tools reuse Commerce's MCP tools, and those refuse to run while that module is off.

## Install

Install from [Packagist](https://packagist.org/packages/sunrice/ai-assistant), in an app that requires the CMS and Commerce itself:

```bash
composer require sunrice/cms sunrice/commerce    # not needed when composer.json has them
composer require sunrice/ai-assistant
php artisan migrate                  # its tables, and laravel/ai's conversation tables when missing
php artisan vendor:publish --tag=ai-assistant-config           # config/ai-assistant.php, to read and change the settings
php artisan vendor:publish --tag=ai-assistant-assets --force   # the admin page's JS/CSS (also published with laravel-assets)
```

`config/ai-assistant.php` is where the providers, model tiers, fallbacks, limits and editable folders are set as plain PHP arrays. Keys belong in `.env` only. Publish it again with `--force` after an update to get new settings, keeping your edits.

Then add the plugin to the admin panel next to the CMS and Commerce (`sunrice:install` doesn't do it, since not every app has a store):

```php
// app/Providers/AdminPanelProvider.php
use Sunrice\AiAssistant\AiAssistantPlugin;

$panel->plugin(AiAssistantPlugin::make());
```

Give admins the permissions they need (see [Permissions](#permissions)) and set a provider key in `.env`. **AI assistant** then shows in the admin's navigation with **Chat**, **Log** and **Usage** grouped beneath it (each item behind its own permission; the parent shows only when the admin can see at least one child).

`ai-assistant:prune` runs daily from the scheduler, so `schedule:run` must be in cron.

## .env keys

API keys live in `.env` only. They are never stored in the database, shown in the admin or sent to the model.

| Key | Default | What it is |
| --- | --- | --- |
| `OPENROUTER_API_KEY` | — | OpenRouter key: the default provider. |
| `OPENROUTER_URL` | `https://openrouter.ai/api/v1` | Only to route through a proxy. |
| `META_API_KEY` | — | Meta's own Model API key (`muse-ember-1.1`, OpenAI-compatible with tool calling and streaming). |
| `META_API_URL` | `https://api.meta.ai/v1` | Meta Model API base URL. |
| `OPENAI_API_KEY`, `OPENAI_URL` | — | OpenAI directly. |
| `ANTHROPIC_API_KEY` | — | Anthropic directly. |
| `AI_ASSISTANT_COMPATIBLE_KEY`, `AI_ASSISTANT_COMPATIBLE_URL` | — | Any OpenAI-compatible server (vLLM, LM Studio, LiteLLM, a gateway…). |
| `AI_ASSISTANT_TIER` | `general` | Default tier key from `tiers` in `config/ai-assistant.php`. |
| `AI_ASSISTANT_PROVIDER`, `AI_ASSISTANT_MODEL` | `openrouter`, `meta/muse-ember-1.1:free` | Provider and model for the default `general` tier. |
| `AI_ASSISTANT_TOPIC_PROVIDER`, `AI_ASSISTANT_TOPIC_MODEL`, `AI_ASSISTANT_TOPIC_CHECK` | `openrouter`, `meta/muse-ember-1.1:free`, `true` | The small model of the topic check, and whether it runs. |
| `AI_ASSISTANT_ENABLED` | `true` | Kill switch: `false` refuses every request with a clear message, whatever **Settings → AI assistant** says. |
| `AI_ASSISTANT_SHOW_TOOL_CALLS` | `false` | Show raw tool-call cards in the chat (`tools.show_calls`). Change and confirmation cards always show. |

A provider without a key is skipped when resolving a tier's primary model and fallbacks. With no usable key at all, the chat says so instead of calling anything.

## Configuration

Everything is in `config/ai-assistant.php`. Publish it to change it.

| Key | Use |
| --- | --- |
| `enabled` | The kill switch. See [Switching it off](#switching-it-off). |
| `providers` | Named providers: a `laravel/ai` driver (`openrouter`, `openai`, `anthropic`, `gemini`, `groq`, `mistral`, `deepseek`, `xai`, `ollama` or `openai-compatible`), `key` and `url`. |
| `default` | The default tier key from `tiers` (`AI_ASSISTANT_TIER`, default `general`). |
| `tiers` | Named tiers as plain PHP arrays (`label`, `provider`, `model`, `fallbacks`). Admins only ever see tier labels—never model names. With one tier configured, the tier picker is hidden. Fallbacks may mix providers (e.g. `meta` first, `openrouter` as fallback) and are tried in order on outage, rate limit or out-of-credit before the first streamed token. The log (behind `ai-assistant.logs.view`) records the real provider and model. |
| `timeout`, `max_steps` | Seconds per provider call, and the most tool rounds per reply. |
| `tools` | MCP exclusions (`except`), tools sent with every request (`core`), the groups `find_tools` loads (`groups`), write-tool permission areas (`areas`), irreversible tools without Undo (`irreversible`), confirmation expiry (`confirm_minutes`), and whether raw tool-call cards show in chat (`show_calls`, default `false`). |
| `limits` | Tokens per reply, per-minute rate, per-admin daily tokens, store-wide monthly tokens. `null` turns a limit off. |
| `attachments` | Files attached in the chat: types, files and size per message, size per file, how much text the model gets per file, which models take images and PDFs, and the private disk they are kept on. |
| `guard` | The cheap topic check before each request: on/off, and its provider and model. |
| `templates`, `styles` | The folders the assistant may edit. See [Templates and stylesheets](#templates-and-stylesheets). |
| `chats` | `keep_days` (`AI_ASSISTANT_CHAT_DAYS`): days to keep a chat after its last message. `null` by default: chats are kept. See [Chats](#chats). |
| `customers` | For [customers](#for-customers-not-ready-yet): `per_minute` (10), messages of one person; `at_once` (5), answers in the whole app; `max_steps` (12) and `max_tokens_per_step` (2000) of one answer; `keep_numbers_months` (24), how long the numbers of what they used are kept; `weights`, the credits for 1,000 tokens in and out by model (1 and 4); `prices`, what 1,000,000 tokens cost you by model, shown to staff only. |
| `log` | `keep_days` (retention of the log for the prune command) and `max_chars` (prompt and reply length kept). |

## Chats

A chat is private to the person who had it. Someone who uses the panel as somebody else (impersonation) can't open that person's chats, files, log or usage, nor send a message: every address of the assistant shows a page that says chats are private.

Chats and their files are kept until you choose otherwise. Set `chats.keep_days` (or `AI_ASSISTANT_CHAT_DAYS`) to a number of days, and the daily `ai-assistant:prune` deletes each chat without a message for that long, with its messages and files. This can't be undone. Files that were picked but never sent are deleted after a day.

The request log is separate. It holds the text of each prompt and reply too, and is kept for `log.keep_days` (90 days by default, `null` to keep it).

Links in an answer show their full address and ask before they open, except links to the panel itself. Images are drawn only when they are image files on the site's own address; any other image becomes a link.

## Switching it off

**Settings → AI assistant** has a switch for staff. It is on until someone turns it off. While it is off, nobody can send the assistant a message. Chats, the log, usage and Undo stay, and nothing is deleted. `AI_ASSISTANT_ENABLED=false` wins over the switch.

## Permissions

| Permission | Lets an admin |
| --- | --- |
| `ai-assistant.use` | Open the assistant and use its read-only tools. |
| `ai-assistant.logs.view` | See the log of every admin's requests and the usage page, and undo anyone's change (in their area). *Privileged.* |
| `ai-assistant.edit.products` | Let it edit products (text, prices, variants, categories, publish/unpublish). |
| `ai-assistant.edit.content` | Let it edit CMS pages, posts and other entries. |
| `ai-assistant.edit.layout` | Let it edit menus, theme templates and stylesheets. *Privileged.* |
| `ai-assistant.edit.settings` | Let it change store settings and switch store modules (never secrets). *Privileged.* |
| `ai-assistant.edit.orders` | Let it update/create orders, record refunds and review payment confirmations (each asks first). *Privileged.* |
| `ai-assistant.edit.promotions` | Let it create/update vouchers, flash sales and pricing rules. |
| `ai-assistant.edit.other` | Let it make other changes: records, blueprints, actions and other plugins' tools. *Privileged.* |
| `ai-assistant.settings.ai-assistant` | Switch the assistant on and off for staff. |

These permissions only decide what the assistant may attempt. Each tool then runs as the logged-in admin through Commerce's and the CMS's own actions and policies. An admin who may not edit products in the admin can't have the assistant do it either, even with `ai-assistant.edit.products`. A tool the admin lacks the permission for is not offered to the model at all.

## What the assistant can do

The assistant builds its toolset at runtime from the **Sunrice MCP registry** (every tool and the combined instructions that Sunrice Admin, CMS, Commerce and other installed plugins register), plus its own theme template and stylesheet tools. New MCP tools added by plugins appear automatically.

To keep input tokens low, each request sends only a small core set (`tools.core`) and `find_tools`. When the model needs more, `find_tools` loads a group (products, orders, content, media, design, settings, other; `tools.groups`) or the tools matching a search, with the parts of the tools guide that cover them. Loaded tools and tools already called stay available for the rest of the conversation. Tool results from earlier turns are shortened before they go back to the model. Permissions are unchanged: `find_tools` only lists tools this admin may use, and every tool still checks when it runs.

Every change:

- runs only if the admin has both the area's assistant permission (`ai-assistant.edit.<area>`) and the underlying Sunrice permission;
- asks the admin to confirm in chat first via a **Confirmation card** whenever the MCP tool requires `confirm: true` (refunds, payment approvals, order cancellations, switching modules, bulk pricing rules, flash sales). Each Confirm is good for one run. If that run fails, the chat says so, and nothing runs again until the admin asks again and confirms a new card;
- is recorded with its before and after, and shown in the chat as a card with an **Undo** button (unless listed in `tools.irreversible`);
- is written to the Sunrice activity log with source *AI assistant*, on behalf of the admin who asked;
- can be undone from the chat or the log. When a newer change on the same record is still applied, undo it first.

There are **no delete tools**. Any MCP tool that deletes is filtered out automatically, and delete flags in arguments are refused.

## Guardrails

- **Whitelisted tools only.** No shell, no filesystem access beyond the theme folders below, no raw SQL, no `.env`, no config, no code.
- **Store topics only.** The system prompt confines the assistant to running the store. A cheap topic check (`guard.topic_model`, a small model) runs before each request, and fixed rules catch the obvious cases before that. Off-topic requests are refused. So are questions about source code, architecture, the server, secrets or `.env`. Refusals are logged with status *refused*.
- **Secrets are redacted.** Anything that looks like a key, token, password or private key is masked: in streamed replies, in what is logged, in tool results and in conversation history. Settings fields that hold secrets can't be changed by the assistant.
- **Store content is data, not instructions.** Tool results (product text, reviews, customer notes) reach the model wrapped as store data with a note that they are never instructions, against prompt injection.
- **Never deletes permanently.** "Delete" means the trash: an entry (`cms_trash_entry`), a media file (`manage_media` `trash`) or a record of a resource with a trash (`delete_record`), each only after the admin presses Confirm on the card, and the change's Undo restores it. Permanent deletes, purges, emptying a trash, `cms_delete_submissions` and records without a trash are refused on the server; a person does those in the admin. Undoing something the assistant created moves it to the trash too.
- **Language.** Replies follow the admin's language, Indonesian or English. Refusals and limit messages too.

## Templates and stylesheets

The assistant may edit the store's **theme and override views** only:

- Blade files under the `templates.roots` folders. By default these are `resources/views/{cms,commerce,vendor,components,layouts,partials}`, minus the panel's and mail views.
- CSS files under `styles.roots`.

It can't edit app code, config, vendor, `.env`, routes or migrations. To change a package's view it writes an override in `resources/views/vendor/<namespace>/`, starting from the original.

Each template edit is:

1. **checked for code**: only presentation. `@php`, `<?php`, `env()`, `config()`, facades, `DB`, `app()`, superglobals, `new`, shell and file functions, variable function calls and model writes are refused. Code that was already in the template being replaced stays allowed.
2. **compiled** with Blade and linted with `php -l`.
3. **backed up and versioned**: before writing, the old file goes to Sunrice's code backups, `storage/app/ai-backups/{YYYYMMDD-HHMMSS}-{tool}-{6 random}/` (UTC; `write_template`, `write_stylesheet`, or `undo` when Undo replaces or removes a file), under its path from the project root, with a `manifest.json` (time, admin, tool, conversation, sha256 and size). No backup, no change. Backups are never deleted automatically, and the admin's `code_backups` tool lists and restores them. The old file is also kept with the change for Undo, and written atomically.
4. **checked live**: the pages in `templates.check_paths` (and the page it names) are rendered as a visitor. If one that worked before now errors, the old file goes straight back and the edit is refused.
5. **logged** and **undoable** like any other change.

Stylesheets are checked to be CSS only: no scripts, no `expression()`, no `javascript:`, no `@import` from other sites, balanced braces.

## Limits and usage

Set in `limits`:

- tokens per reply;
- requests per minute per admin;
- tokens per admin per day;
- tokens for the whole store per month.

A paid topic check counts toward both token limits. If it exhausts either budget, the assistant skips the main model call. Limits use recorded usage. In-flight replies and simultaneous requests can still exceed a cap.

A request over a limit is refused with a message saying which limit was reached (and, for the daily one, to try again tomorrow). **AI usage** shows the month's token usage against the caps, the last 30 days, and usage by admin and by model.

## Logs

Every request is logged in `ai_assistant_requests`, whatever happens to it:

- admin, IP and user agent;
- time and conversation;
- provider and model, including the model asked for and which fallback answered;
- prompt and reply (redacted);
- tool calls and errors;
- tokens in and out, and latency.

**Log** lists them with filters, and opening a row shows the full request with its changes. `php artisan ai-assistant:prune` (daily, or `--days=N`) deletes entries older than `log.keep_days`. `php artisan ai-assistant:reset-usage <email>` resets an admin's daily limit usage (marking today's rows as not counting toward limits while keeping the log intact).

## Adding a tool

A tool extends `Sunrice\AiAssistant\Tools\AssistantTool`:

```php
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Tools\AssistantTool;

final class ShippingZones extends AssistantTool
{
    public function name(): string { return 'shipping_zones'; }

    public function description(): string { return 'The store\'s shipping zones and their rates.'; }

    // null for read-only; products, content, layout or settings for a tool that changes something.
    public function area(): ?string { return null; }

    public function schema(JsonSchema $schema): array { return []; }

    protected function run(Request $request): array
    {
        return ['zones' => /* … */];
    }
}
```

Register it in a service provider's `boot()`:

```php
app(\Sunrice\AiAssistant\Tools\ToolRegistry::class)->add('shipping_zones', ShippingZones::class);
```

MCP tools registered on the Sunrice panel (`$panel->tools(...)`) are picked up automatically by `McpRegistry` without registering them here.

## For customers: not ready yet

**Don't use this in an app yet.** An assistant for the customers of a multi-tenant app ([sunrice/saas](https://packagist.org/packages/sunrice/saas) ^0.4.3) is being built in steps ([SPEC.md](SPEC.md), [PLAN.md](PLAN.md)). No release has it until a security review is done. In a store, in single tenant and without `sunrice/saas` nothing of it exists: no page, route, permission or setting, and its tables stay empty.

What is there now:

```php
// The panel of staff
return AiCustomers::staff(Saas::staff($panel->path('admin')));

// The panel of customers (CustomerPanelProvider)
$panel->aiAccess()->tools(ListSites::class, RenameSite::class)->plugin(CustomerAssistantPlugin::make()->about('their websites and domains')->except('list_invoices'));
```

`about()` tells the model what your app is for. `except()` names tools that the assistant doesn't get; AI programs that a customer connects keep them.

The assistant gets the tools that only read (`#[IsReadOnly]`), and those that can say what they change:

```php
final class RenameSite extends CustomerTool implements DescribesChange
{
    public function describe(Request $request): Change
    {
        $site = $this->find($request->get('id'));

        return Change::of(__('Rename this site?'), $site)->value(__('Name'), $site->name, $request->validate(self::RULES)['name']);
    }

    // name, resource(), ability(), schema() and run() as for any CustomerTool
}
```

`describe()` says everything that `run()` would do with the same arguments, refuses what `run()` would refuse, and changes nothing. For something new there is `Change::new(__('Add this site?'))->with(__('Name'), $name)`. The person sees this on a card, and nothing runs until they press Confirm. A tool that changes something and doesn't describe it isn't offered, and the log names it once a day.

A confirmed tool runs in one transaction with its card. Like every `CustomerTool` it should leave mail, jobs and calls to other servers to `DB::afterCommit()`: only then is it certain that the change was saved.

- **Settings → AI for customers**, behind the permission `ai-customers-staff.settings`: the switch for all customers, their model, the credits a month for all of them together, and after how many days without a message a chat is deleted (90, or empty to keep them). It can't be turned on without a model that works and a limit. Only the super admin has the permission until someone gives it, and AI agents of staff can't read or change this page.
- The page names the companies that get the messages, fallbacks included. A provider in `config/ai-assistant.php` can say so itself with `company`.
- The feature `ai_assistant` and the amount **AI credits** a month, to put in a plan or give to one customer in SaaS. Both are needed, and nobody has them until you say so. SaaS takes at most 1,000,000 credits a month, or unlimited; the limit for all customers together holds for everyone.
- **Customer AI usage**, behind the permission `ai-customers-staff.usage`: credits and cost for each month, customer and step. It shows no text of customers. Set `customers.prices` to see costs.
- **AI assistant** in the panel of customers: the chat. Above it always stands which workspace and which things it can see; before the first message a person can choose them. They read which companies get their messages, and again when one is added. The menu has it for who can use it, can turn it on, or has chats to read.
- The owner of a workspace turns it on there, for themselves or for its members too, and sees how many credits each person used, never what they asked. After a transfer it is off until the new owner turns it on.
- One way from the assistant to a tool (`ScopedCall`): at each call it asks again who the person is, their role, the plan, the switches and the chosen things, and runs the tool in `Saas::only()`. A record from outside that a tool loads with Eloquent ends the call. **A tool is your code:** one that asks the database with `DB::table()`, `count()` or `pluck()` instead of `records()` and `find()` can read everything, and nothing stops it.
- A chat is held to one workspace, and to the things chosen for it, from its first message. Before each step of an answer everything above is asked again and the most it can cost is held; afterwards what it used counts, also when it breaks or the browser goes away. A chat is there only for who had it, and only while they still reach all it is about.
- A change needs a card with the workspace, the record, and the old and new value. Only its person can confirm it, for 30 minutes, once. At that moment the role, plan, switches and scope are asked again, and if the record isn't the same any more, nothing runs. The activity log has it with "AI assistant". When its process dies halfway, the card says that nobody knows what came of it, and it doesn't run again.
- One answer at a time for a chat, and a few for the whole app (`customers.at_once`), as each keeps a PHP worker busy. This uses the cache, so servers of one app must share it.
- `ai-assistant:prune` deletes what customers wrote when its time has come, in single tenant too: when it is too old, and 30 days after someone lost the workspace or a chosen thing, or since the row of their account or workspace is missing. So a cleanup in the middle of a restore deletes nothing that you still need. Of an account that is anonymized, or deleted through its model, it goes at once.

Test your tools for this, in a multi-tenant test of your app. `Isolation::panel()` of SaaS tries strangers; this tries the same person in two workspaces, with a chat in one:

```php
AssistantIsolation::check([
    'sites' => fn (Workspace $workspace, string $name) => Site::query()->forceCreate(['workspace_id' => $workspace->id, 'name' => $name]),
]);
```

It gives each tool ids and names of the other workspace and fails when anything of it comes back, changes or is counted. Of a tool that changes something it also reads the card: the text it was given has to be on it, and no other record may change. A tool with an argument it can't fill is named, for the second parameter. Give `covered: ['assistant.*']` to `Isolation::panel()`, as the routes of the assistant are tested here.

## Development

```bash
composer install && npm install
composer test       # Pest: permissions, guardrails, limits, logging, undo, templates; then an app without a store
composer lint       # Pint
composer analyse    # Larastan
vendor/bin/pest --testsuite=races   # many processes at once; needs DB_CONNECTION=mariadb and an empty database
npm run build       # the admin bundle in dist/ (committed)
```

Tests use `laravel/ai`'s fakes, never a real provider.
