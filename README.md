# Sunrice AI Assistant

An AI assistant inside the Sunrice admin for a Sunrice Commerce store. Admins ask about sales, stock and orders, and have it edit products, pages, menus, store settings and the theme's templates. Every change goes live immediately, is logged, and shows in the chat as a card with what it was before, what it is now and an **Undo** button.

- **Backend:** [Laravel AI SDK](https://github.com/laravel/ai) (`laravel/ai`). It provides agents, tools, conversations, provider failover and the Vercel AI SDK stream protocol.
- **Frontend:** a React page in the Sunrice admin (Inertia, React 19, the panel's own UI components). It uses `@ai-sdk/react`'s `useChat` and [Streamdown](https://streamdown.ai) for streamed Markdown.
- **Providers:** OpenRouter first, plus OpenAI, Anthropic and any OpenAI-compatible server. Fallbacks are tried in order when a provider is down, rate limited or out of credit.

## Contents

- [Requirements](#requirements)
- [Install](#install)
- [.env keys](#env-keys)
- [Configuration](#configuration)
- [Permissions](#permissions)
- [What the assistant can do](#what-the-assistant-can-do)
- [Guardrails](#guardrails)
- [Templates and stylesheets](#templates-and-stylesheets)
- [Limits and spend](#limits-and-spend)
- [Logs](#logs)
- [Adding a tool](#adding-a-tool)
- [Development](#development)

## Requirements

- PHP 8.4, Laravel 12 or 13
- `sunrice/admin` and `sunrice/cms` ^0.8.12, `sunrice/commerce` ^0.6.135
- Commerce's **Store tools for AI agents** module (`ai_tools`, on by default). The read tools reuse Commerce's MCP tools, and those refuse to run while that module is off.

## Install

The package is installed from its Git repository, like the starter themes:

```json
// composer.json
"repositories": [
    { "type": "vcs", "url": "git@github.com:Digital-Citra-Kreatif/sunrice-ai-assistant.git", "no-api": true }
]
```

```bash
composer require sunrice/ai-assistant:dev-main
php artisan migrate                  # its tables, and laravel/ai's conversation tables when missing
php artisan vendor:publish --tag=ai-assistant-config           # config/ai-assistant.php, to read and change the settings
php artisan vendor:publish --tag=ai-assistant-assets --force   # the admin page's JS/CSS (also published with laravel-assets)
```

`config/ai-assistant.php` is where the provider, the default model, the fallback list, the limits and the editable folders are set. Most of them read a `.env` key (below), so a store usually changes `.env` and leaves the file as published. Publish it again with `--force` after an update to get new settings, keeping your edits.

Then add the plugin to the admin panel next to the CMS and Commerce:

```php
// app/Providers/AdminPanelProvider.php
use Sunrice\AiAssistant\AiAssistantPlugin;

$panel->plugin(AiAssistantPlugin::make());
```

Give admins the permissions they need (see [Permissions](#permissions)) and set a provider key in `.env`. **AI assistant** then shows in the admin's navigation. **AI assistant log** and **AI usage** show under *Administration* for admins with the log permission.

`ai-assistant:prune` runs daily from the scheduler, so `schedule:run` must be in cron.

## .env keys

API keys live in `.env` only. They are never stored in the database, shown in the admin or sent to the model.

| Key | Default | What it is |
| --- | --- | --- |
| `OPENROUTER_API_KEY` | — | OpenRouter key: the default provider. |
| `OPENROUTER_URL` | `https://openrouter.ai/api/v1` | Only to route through a proxy. |
| `OPENAI_API_KEY`, `OPENAI_URL` | — | OpenAI directly. |
| `ANTHROPIC_API_KEY` | — | Anthropic directly. |
| `AI_ASSISTANT_COMPATIBLE_KEY`, `AI_ASSISTANT_COMPATIBLE_URL` | — | Any OpenAI-compatible server (vLLM, LM Studio, LiteLLM, a gateway…). |
| `AI_ASSISTANT_PROVIDER`, `AI_ASSISTANT_MODEL` | `openrouter`, `anthropic/claude-sonnet-5.5` | The default model: a provider name from `providers` and its model id, e.g. `meta/muse-ember-1.1:free` (free on OpenRouter, with tool calling). |
| `AI_ASSISTANT_FALLBACKS` | `openrouter:openai/gpt-6.2-sol,openrouter:google/gemini-4-hydrogen` | Models tried in order when the chosen one fails: comma-separated `provider:model` (a model alone uses the default provider). Empty: no fallbacks. |
| `AI_ASSISTANT_TOPIC_MODEL`, `AI_ASSISTANT_TOPIC_CHECK` | `anthropic/claude-haiku-5.5`, `true` | The small model of the topic check (on the default provider), and whether it runs. |
| `AI_ASSISTANT_ENABLED` | `true` | Kill switch: `false` refuses every request with a clear message. |

A provider without a key is skipped: it doesn't show as usable in the model picker and isn't used as a fallback. With no key at all, the chat says so instead of calling anything.

## Configuration

Everything is in `config/ai-assistant.php`. Publish it to change it.

| Key | Use |
| --- | --- |
| `enabled` | The kill switch. |
| `providers` | Named providers: a `laravel/ai` driver (`openrouter`, `openai`, `anthropic`, `gemini`, `groq`, `mistral`, `deepseek`, `xai`, `ollama` or `openai-compatible`), `key` and `url`. |
| `default` | The provider and model used unless the admin picks another (`AI_ASSISTANT_PROVIDER`, `AI_ASSISTANT_MODEL`). |
| `fallbacks` | Ordered `[provider, model]` pairs (`AI_ASSISTANT_FALLBACKS`), tried when the chosen one fails with an error worth retrying (outage, rate limit, no credit). The log records which one answered. |
| `models` | What the model picker offers, `label => [provider, model]`. Admins can only pick from this list. |
| `timeout`, `max_steps` | Seconds per provider call, and the most tool rounds per reply. |
| `tools` | The tool names the assistant may use. Remove one to switch it off for everyone. |
| `limits` | Tokens per reply, per-minute rate, per-admin daily tokens and cost, store-wide monthly tokens and cost, attachment size and types. `null` turns a limit off. |
| `pricing` | USD per million input/output tokens per model, for the cost estimate. `*` is the fallback price. |
| `guard` | The cheap topic check before each request: on/off, and its provider and model. |
| `templates`, `styles` | The folders the assistant may edit. See [Templates and stylesheets](#templates-and-stylesheets). |
| `log` | `keep_days` (retention for the prune command) and `max_chars` (prompt and reply length kept). |

## Permissions

| Permission | Lets an admin |
| --- | --- |
| `ai-assistant.use` | Open the assistant and use its read-only tools. |
| `ai-assistant.logs.view` | See the log of every admin's requests and the usage page, and undo anyone's change (in their area). *Privileged.* |
| `ai-assistant.edit.products` | Let it edit products (text, prices, variants, categories, publish/unpublish). |
| `ai-assistant.edit.content` | Let it edit CMS pages, posts and other entries. |
| `ai-assistant.edit.layout` | Let it edit menus, theme templates and stylesheets. *Privileged.* |
| `ai-assistant.edit.settings` | Let it change store settings (never secrets). *Privileged.* |

These permissions only decide what the assistant may attempt. Each tool then runs as the logged-in admin through Commerce's and the CMS's own actions and policies. An admin who may not edit products in the admin can't have the assistant do it either, even with `ai-assistant.edit.products`. A tool the admin lacks the permission for is not offered to the model at all.

## What the assistant can do

**Read:**

- store overview
- sales summary
- low stock
- find orders and get an order
- search products and get a product
- list and read content
- store settings
- menus
- list and read templates and stylesheets

**Change:**

- update a product
- update content
- save a menu
- update store settings
- write a template
- write a stylesheet

Every change:

- goes live immediately, with no approval step;
- is recorded with its before and after, and shown in the chat as a card with an **Undo** button;
- is written to the Sunrice activity log with source *AI assistant*, on behalf of the admin who asked;
- can be undone from the chat or the log. Undo restores the exact previous state: an entry's draft and live version, the menu tree, the settings values, or the file. When a newer change on the same thing is still applied, undo it first.

There are **no delete tools**. The assistant can't delete products, orders, entries, files or anything else.

## Guardrails

- **Whitelisted tools only.** No shell, no filesystem access beyond the theme folders below, no raw SQL, no `.env`, no config, no code.
- **Store topics only.** The system prompt confines the assistant to running the store. A cheap topic check (`guard.topic_model`, a small model) runs before each request, and fixed rules catch the obvious cases before that. Off-topic requests are refused. So are questions about source code, architecture, the server, secrets or `.env`. Refusals are logged with status *refused*.
- **Secrets are redacted.** Anything that looks like a key, token, password or private key is masked: in streamed replies, in what is logged, in tool results and in conversation history. Settings fields that hold secrets can't be changed by the assistant.
- **Store content is data, not instructions.** Tool results (product text, reviews, customer notes) reach the model wrapped as store data with a note that they are never instructions, against prompt injection.
- **Language.** Replies follow the admin's language, Indonesian or English. Refusals and limit messages too.

## Templates and stylesheets

The assistant may edit the store's **theme and override views** only:

- Blade files under the `templates.roots` folders. By default these are `resources/views/{cms,commerce,vendor,components,layouts,partials}`, minus the panel's and mail views.
- CSS files under `styles.roots`.

It can't edit app code, config, vendor, `.env`, routes or migrations. To change a package's view it writes an override in `resources/views/vendor/<namespace>/`, starting from the original.

Each template edit is:

1. **checked for code**: only presentation. `@php`, `<?php`, `env()`, `config()`, facades, `DB`, `app()`, superglobals, `new`, shell and file functions, variable function calls and model writes are refused. Code that was already in the template being replaced stays allowed.
2. **compiled** with Blade and linted with `php -l`.
3. **versioned** (the old file, or its absence, is kept with the change) and written atomically.
4. **checked live**: the pages in `templates.check_paths` (and the page it names) are rendered as a visitor. If one that worked before now errors, the old file goes straight back and the edit is refused.
5. **logged** and **undoable** like any other change.

Stylesheets are checked to be CSS only: no scripts, no `expression()`, no `javascript:`, no `@import` from other sites, balanced braces.

## Limits and spend

Set in `limits`:

- tokens per reply;
- requests per minute per admin;
- tokens and cost per admin per day;
- tokens and cost for the whole store per month.

A request over a limit is refused with a message saying which limit was reached (and, for the daily ones, to try again tomorrow). Cost is estimated from `pricing`. **AI usage** shows the month's spend against the caps, the last 30 days, and spend by admin and by model.

## Logs

Every request is logged in `ai_assistant_requests`, whatever happens to it:

- admin, IP and user agent;
- time and conversation;
- provider and model, including the model asked for and which fallback answered;
- prompt and reply (redacted);
- tool calls and errors;
- tokens in and out, estimated cost and latency.

**AI assistant log** lists them with filters, and opening a row shows the full request with its changes. `php artisan ai-assistant:prune` (daily, or `--days=N`) deletes entries older than `log.keep_days`.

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

Register it in a service provider's `boot()` and add its name to `tools` in the config:

```php
app(\Sunrice\AiAssistant\Tools\ToolRegistry::class)->add(ShippingZones::class);
```

`AssistantTool::handle()` takes care of the rest:

- checks the admin's permissions;
- wraps read results as store data and redacts them;
- turns validation and authorization errors into messages the model can read;
- logs the call.

A tool that changes something must:

- go through the app's own actions, which run its policies;
- record the change with `app(ChangeRecorder::class)->record(...)`, with a snapshot that `Changes\Undo` knows how to restore (or add a case there);
- return the change card (`'change' => $change->card()`) so the chat shows it with its Undo button.

To reuse a Commerce or CMS MCP tool, extend `Tools\Read\BridgedReadTool` or call it through `Tools\McpBridge`.

## Development

```bash
composer install && npm install
composer test       # Pest: permissions, guardrails, limits, logging, undo, templates
composer lint       # Pint
composer analyse    # Larastan
npm run build       # the admin bundle in dist/ (committed)
```

Tests use `laravel/ai`'s fakes, never a real provider.
