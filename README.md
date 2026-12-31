# Sunrice AI Assistant

An AI assistant inside the Sunrice admin for the staff of a Sunrice Commerce store. Admins ask about sales, stock and orders, and have it edit products, pages, menus, store settings and the theme's templates. Changes go live immediately, are logged, and show in the chat as a card with what it was before, what it is now and, where it can be undone, an **Undo** button.

- **Backend:** [Laravel AI SDK](https://github.com/laravel/ai) (`laravel/ai`). It provides agents, tools, conversations, provider failover and the Vercel AI SDK stream protocol.
- **Frontend:** a React page in the Sunrice admin (Inertia, React 19, the panel's own UI components). It uses `@ai-sdk/react`'s `useChat` and [Streamdown](https://streamdown.ai) for streamed Markdown.
- **Providers:** OpenRouter first, Meta's own Model API (`muse-ember-1.1`), OpenAI, Anthropic and any OpenAI-compatible server. Fallbacks are tried in order when a provider is down, rate limited or out of credit before the first streamed token.

## Contents

- [Requirements](#requirements)
- [Install](#install)
- [Updating from 0.1](#updating-from-01)
- [Removing it](#removing-it)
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
- [Development](#development)

## Requirements

- PHP 8.4, Laravel 13
- `sunrice/admin` ^0.8.31
- `sunrice/cms` ^0.8.14 and `sunrice/commerce` ^0.6.135, for the assistant of a store's staff. The package installs without them, and then adds nothing to the admin. An assistant for the customers of a multi-tenant app is planned: see [SPEC.md](SPEC.md) and [PLAN.md](PLAN.md).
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

`config/ai-assistant.php` is where the providers, model tiers, fallbacks, limits and editable folders are set as plain PHP arrays. Keys belong in `.env` only. After an update, new settings work with their defaults without publishing it again. `--force` replaces the file, and your edits with it.

Then add the plugin to the admin panel next to the CMS and Commerce (`sunrice:install` doesn't do it, since not every app has a store):

```php
// app/Providers/AdminPanelProvider.php
use Sunrice\AiAssistant\AiAssistantPlugin;

$panel->plugin(AiAssistantPlugin::make());
```

Give admins the permissions they need (see [Permissions](#permissions)) and set a provider key in `.env`. **AI assistant** then shows in the admin's navigation with **Chat**, **Log** and **Usage** grouped beneath it (each item behind its own permission; the parent shows only when the admin can see at least one child).

`ai-assistant:prune` runs daily from the scheduler, so `schedule:run` must be in cron.

## Updating from 0.1

Since 0.2 this package no longer requires the CMS and Commerce. If your `composer.json` doesn't name them, Composer removes them, and the whole site stops working until they are back. So require them in the same command:

```bash
composer require sunrice/cms sunrice/commerce sunrice/ai-assistant:^0.2 -W
php artisan migrate
php artisan vendor:publish --tag=ai-assistant-assets --force
```

## Removing it

1. Make sure `composer.json` names `sunrice/cms` and `sunrice/commerce`, if the store stays.
2. Take `AiAssistantPlugin` out of `app/Providers/AdminPanelProvider.php`. While a provider names it, no page and no `artisan` command works without the package.
3. Run `composer remove sunrice/ai-assistant`.

The tables stay, with the chats, the log and what Undo needs: `ai_assistant_requests`, `ai_assistant_changes`, `ai_assistant_attachments`, `ai_assistant_confirmations`, `agent_conversations` and `agent_conversation_messages` (the last two belong to `laravel/ai`). So do `config/ai-assistant.php`, `public/vendor/ai-assistant` and the attached files. Delete them yourself if you don't want them back.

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
| `tools` | MCP exclusions (`except`), tools sent with every request (`core`), the groups `find_tools` loads (`groups`), write-tool permission areas (`areas`), irreversible tools without Undo, whose card says so above its button (`irreversible`), confirmation expiry (`confirm_minutes`), and whether raw tool-call cards show in chat (`show_calls`, default `false`). |
| `limits` | Tokens per reply, per-minute rate, per-admin daily tokens, store-wide monthly tokens. `null` turns a limit off. |
| `attachments` | Files attached in the chat: types, files and size per message, size per file, how much text the model gets per file, which models take images and PDFs, and the private disk they are kept on. |
| `guard` | The cheap topic check before each request: on/off, and its provider and model. |
| `templates`, `styles` | The folders the assistant may edit. See [Templates and stylesheets](#templates-and-stylesheets). |
| `chats` | `keep_days` (`AI_ASSISTANT_CHAT_DAYS`): days to keep a chat after its last message. `null` by default: chats are kept. See [Chats](#chats). |
| `log` | `keep_days` (retention of the log for the prune command) and `max_chars` (prompt and reply length kept). |

## Chats

A chat is private to the person who had it. Someone who uses the panel as somebody else (impersonation) can't open that person's chats, files, log or usage, nor send a message: every address of the assistant shows a page that says chats are private.

Chats and their files are kept until you choose otherwise. Set `chats.keep_days` (or `AI_ASSISTANT_CHAT_DAYS`) to a number of days, and the daily `ai-assistant:prune` deletes each chat without a message for that long, with its messages and files. This can't be undone. Files that were picked but never sent are deleted after a day.

The request log is separate. It holds the text of each prompt and reply too, and is kept for `log.keep_days` (90 days by default, `null` to keep it).

A chat and its question are kept before the answer starts. When an answer ends early (Stop, a closed page, an error), what was written, the changes with their Undo and the files stay in the chat, and one line says that the answer isn't whole. Once the browser is gone, no tool runs and no next step starts.

Links in an answer show their full address and ask before they open, except links to the panel itself. Images are drawn only when they are image files on the site's own address; any other image becomes a link.

## Switching it off

**Settings → AI assistant** has a switch for staff. It is on until someone turns it off. While it is off, nobody can send the assistant a message. Chats, the log, usage and Undo stay, and nothing is deleted. `AI_ASSISTANT_ENABLED=false` wins over the switch.

## Permissions

| Permission | Lets an admin |
| --- | --- |
| `ai-assistant.use` | Open the assistant and use its read-only tools. |
| `ai-assistant.logs.view` | See the log of every admin's requests and the usage page, and undo a change of any admin, if they could make it themselves. *Privileged.* |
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
- asks the admin to confirm in chat first via a **Confirmation card** whenever the MCP tool requires `confirm: true` (refunds, payment approvals, order cancellations, switching modules, bulk pricing rules, flash sales). The card is in the language of the panel and its button names the change (**Record refund**, **Move to trash**). Each confirmation is good for one run. If that run fails, the chat says so, and nothing runs again until the admin asks again and confirms a new card;
- asks first, too, before **code that runs for visitors** goes on the site. The card shows all of it, and what is confirmed is exactly what is saved. It asks for a new value of a Code field in the settings (such as Site code), and when a template or stylesheet gets a `<script>`, an `<iframe>`, an inline event handler or an address outside the site that the current version doesn't have. Where that is hard to tell, such as a tag name that Blade fills in, it asks as well. All other changes to templates and styles go live at once;
- is recorded with its before and after, and shown in the chat as a card with an **Undo** button. Links between records are not: a change of only a user's roles, a role's permissions or an entry's terms is in the activity log, but has no card and no Undo. Nor has signing an account out or locking it;
- is written to the Sunrice activity log with source *AI assistant*, on behalf of the admin who asked;
- can be undone by an admin who has the right to make it: the assistant's permission for the area, the tool's own permission, and the right to change each record in it (to undo something new, the right to delete it). The button is only there when that is so, and never for a tool in `tools.irreversible`. When a newer change on the same record is still applied, undo it first. On a screen of your own, Undo asks for the right to change the record (`update`, or `delete` for its trash), also when an action or a field there asks for another right.

There are **no delete tools**. Any MCP tool that deletes is filtered out automatically, and delete flags in arguments are refused.

## Guardrails

- **Whitelisted tools only.** No shell, no filesystem access beyond the theme folders below, no raw SQL, no `.env`, no config, no code.
- **Store topics only.** The system prompt confines the assistant to running the store. A cheap topic check (`guard.topic_model`, a small model) runs before each request, and fixed rules catch the obvious cases before that. Off-topic requests are refused. So are questions about source code, architecture, the server, secrets or `.env`. Refusals are logged with status *refused*.
- **Secrets are redacted.** Anything that looks like a key, token, password or private key is masked: in streamed replies, in what is logged, in tool results and in conversation history. Settings fields that hold secrets can't be changed by the assistant.
- **Store content is data, not instructions.** Tool results (product text, reviews, customer notes) reach the model wrapped as store data with a note that they are never instructions, against prompt injection.
- **Never deletes permanently.** "Delete" means the trash: an entry (`cms_trash_entry`), a media file (`manage_media` `trash`) or a record of a resource with a trash (`delete_record`), each only after the admin presses **Move to trash** on the card, and the change's Undo restores it. Permanent deletes, purges, emptying a trash, `cms_delete_submissions` and records without a trash are refused on the server; a person does those in the admin. Undoing something the assistant created moves it to the trash too, with everything in it. What has no trash (a user, a role, a menu, a language of an entry, a flash sale) can't be undone from the chat; a person deletes it in the admin.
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

The day and the month begin at midnight in the time zone of the panel (`SUNRICE_TIMEZONE`, else `COMMERCE_TIMEZONE`, else the app's). The assistant's "today", the usage page and the dates in the log use the same zone.

A paid topic check counts toward both token limits. If it exhausts either budget, the assistant skips the main model call. Limits use recorded usage: each step of an answer is recorded as soon as it ends, however the answer ends. A step that was cut off counts with an estimate, as the provider doesn't say what it used. In-flight replies and simultaneous requests can still exceed a cap.

A request over a limit is refused with a message saying which limit was reached (and, for the daily one, to try again tomorrow). **AI usage** shows the month's token usage against the caps, the last 30 days, and usage by admin and by model.

## Logs

Every request is logged in `ai_assistant_requests`, whatever happens to it:

- admin, IP and user agent;
- time and conversation;
- provider and model, including the model asked for and which fallback answered;
- prompt and reply (redacted);
- how it ended (answered, stopped, an error, refused or blocked), tool calls and errors;
- tokens in and out, and latency.

**Log** lists them with filters. Each request has its own page, with an address to share with others who may see the log: the prompt, the answer, its changes, and the error, model and tool calls under **For developers**. `php artisan ai-assistant:prune` (daily, or `--days=N`) deletes entries older than `log.keep_days`. `php artisan ai-assistant:reset-usage <email>` resets an admin's daily limit usage (marking today's rows as not counting toward limits while keeping the log intact).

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

## Development

```bash
composer install && npm install
composer test       # Pest: permissions, guardrails, limits, logging, undo, templates; then an app without a store
composer lint       # Pint
composer analyse    # Larastan
npm run build       # the admin bundle in dist/ (committed)
```

Tests use `laravel/ai`'s fakes, never a real provider.

Every text on a screen needs an Indonesian one in `lang/id.json`; a test names the missing ones. Write what a good Indonesian product would say there, not the English word by word: short, active, "Anda" only where needed. One word for one thing: Conversation = Percakapan in the request log, Running = Berjalan while a tool runs, Undo = Urungkan, trash = tempat sampah, draft = draf, live = tayang, published = terbit, log = log, usage = pemakaian, limit = batas, on/off = aktif/nonaktif, AI provider = layanan AI.
