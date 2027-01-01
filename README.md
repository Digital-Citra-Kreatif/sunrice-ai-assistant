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
- [For customers (beta)](#for-customers-beta)
- [Development](#development)

## Requirements

- PHP 8.4, Laravel 13
- `sunrice/admin` ^0.8.31
- `sunrice/cms` ^0.8.14 and `sunrice/commerce` ^0.6.135, for the assistant of a store's staff. The package installs without them, and then adds nothing to the admin.
- For the assistant for customers (beta): `sunrice/saas` ^0.4.3 in multi-tenant, and no CMS or Commerce. It has [steps of its own](#set-it-up).
- For staff: Commerce's **Store tools for AI agents** module (`ai_tools`, on by default). The read tools reuse Commerce's MCP tools, and those refuse to run while that module is off.

## Install

This is for the staff of a store. For the customers of a multi-tenant app, go to [Set it up](#set-it-up).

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
2. Take `AiAssistantPlugin` out of `app/Providers/AdminPanelProvider.php`, and `AiCustomers::staff()` and `CustomerAssistantPlugin` out of the panels if you have them. While a provider names it, no page and no `artisan` command works without the package.
3. Run `composer remove sunrice/ai-assistant`.

The tables stay, with the chats, the log and what Undo needs: `ai_assistant_requests`, `ai_assistant_changes`, `ai_assistant_attachments`, `ai_assistant_confirmations`, `agent_conversations` and `agent_conversation_messages` (the last two belong to `laravel/ai`), and those that begin with `ai_customer_`. So do `config/ai-assistant.php`, `public/vendor/ai-assistant` and the attached files. Delete them yourself if you don't want them back.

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
| `customers` | For [customers](#for-customers-beta): `per_minute` (10), messages of one person; `at_once` (5), answers at the same time in the whole app, of which `at_once_per_person` (2) and `at_once_per_owner` (3); `max_steps` (12) and `max_tokens_per_step` (2000) of one answer; `keep_numbers_months` (24), how long the numbers of what they used are kept; `weights`, the credits for 1,000 tokens in and out by model (1 and 4); `prices`, what 1,000,000 tokens cost you by model, and `currency` (`USD`), of those prices; both shown to staff only. |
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

## For customers (beta)

**Beta.** An assistant for the customers of a multi-tenant app ([sunrice/saas](https://packagist.org/packages/sunrice/saas) ^0.4.3). It was tested with a stand-in for the AI provider, and not yet with a real one. Before you open it to customers, try it with your own model and an account of your own, compare the credits with the bill of the provider, and start with few credits a month for all customers together (step 6). How it works inside is in [SPEC.md](SPEC.md). In a store, in single tenant and without `sunrice/saas` nothing of it exists: no page, route, permission or setting, and its tables stay empty.

A customer asks about what they have in one workspace, and can have it changed after they confirm it on a card. It works with the tools of your app, and with no others. A store, the CMS and `AiAssistantPlugin` aren't needed.

**Everything is off after you install it.** A customer can use it only when all of these are true: `AI_ASSISTANT_ENABLED` isn't `false`, staff turned it on for the app (step 6), their plan has it (step 7), and the owner of the workspace turned it on there (step 8).

### Set it up

**1. SaaS first.** Follow the [README of sunrice/saas](https://packagist.org/packages/sunrice/saas) until multi-tenant is on and a customer can sign in and make a workspace. Then:

```bash
composer require sunrice/ai-assistant
php artisan migrate
php artisan vendor:publish --tag=ai-assistant-config
php artisan vendor:publish --tag=ai-assistant-assets --force   # after each update too
```

**2. Tools.** Without them it can only talk. Each is a `CustomerTool`, as in the README of SaaS, and [What a tool has to do](#what-a-tool-has-to-do) says what matters. These two are for the sites that SaaS has you make. One reads:

```php
<?php
// app/Ai/ListSites.php

namespace App\Ai;

use App\Customer\SiteResource;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;

#[IsReadOnly]
#[Description('List the sites.')]
final class ListSites extends CustomerTool
{
    protected string $name = 'list_sites';

    public static function resource(): string
    {
        return SiteResource::class;
    }

    public static function ability(): EntityAbility
    {
        return EntityAbility::View;
    }

    protected function run(Request $request): Response
    {
        return $this->json(['sites' => $this->records()->map->only('id', 'name')->all()]);
    }
}
```

The other one changes something, so it also says what it would change. This replaces the `RenameSite` of SaaS, if you made that:

```php
<?php
// app/Ai/RenameSite.php

namespace App\Ai;

use App\Customer\SiteResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\Changes\DescribesChange;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;

#[Description('Rename a site.')]
final class RenameSite extends CustomerTool implements DescribesChange
{
    private const RULES = ['name' => ['required', 'string', 'max:255']];

    protected string $name = 'rename_site';

    public static function resource(): string
    {
        return SiteResource::class;
    }

    public static function ability(): EntityAbility
    {
        return EntityAbility::Update;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required(), 'name' => $schema->string()->required()];
    }

    public function describe(Request $request): Change
    {
        $site = $this->find($request->get('id'));

        return Change::of(__('Rename this site?'), $site)->value(__('Name'), $site->name, $request->validate(self::RULES)['name']);
    }

    protected function run(Request $request): Response
    {
        $site = $this->find($request->get('id'));
        $site->update($request->validate(self::RULES));

        return $this->json(['name' => $site->name]);
    }
}
```

**3. The two panels.** Add the assistant to the ones that SaaS has you make. That of staff:

```php
<?php
// app/Providers/AdminPanelProvider.php

namespace App\Providers;

use Sunrice\Account\AccountPlugin;
use Sunrice\Account\Admin\AccountUserResource;
use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\Saas\Facades\Saas;

final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return AiCustomers::staff(Saas::staff($panel))
            ->path('admin')
            ->brand('Acme')
            ->userResource(AccountUserResource::class)
            ->plugin(AccountPlugin::make());
    }
}
```

And that of customers:

```php
<?php
// app/Providers/CustomerPanelProvider.php

namespace App\Providers;

use App\Ai\ListSites;
use App\Ai\RenameSite;
use App\Customer\SiteResource;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\CustomerAssistantPlugin;

final class CustomerPanelProvider extends \Sunrice\Saas\CustomerPanelProvider
{
    protected function configure(Panel $panel): void
    {
        $panel->path('app')->brand('Acme')->resources(SiteResource::class)
            ->aiAccess()->tools(ListSites::class, RenameSite::class)
            ->plugin(CustomerAssistantPlugin::make()->about('their websites and domains'));
    }
}
```

The texts on the card are those of your tool. For a panel in Indonesian, put them in `lang/id.json` of your app, such as `"Rename this site?": "Ganti nama situs ini?"`.

`about()` tells the model what your app is for. A panel with tools needs `aiAccess()`, which also lets customers connect AI programs of their own. To keep one of these tools from the assistant only, add `->except('rename_site')` after `about()`. It takes the names of tools that the panel has, and stops the app at any other name.

Now add the [test of your tools](#test-your-tools).

**4. A model and its key.** Put the key in `.env` and name the model in `tiers` of `config/ai-assistant.php`. Use a paid one: free models may keep what they get, and the one that is there by default is free. Think of `fallbacks` too, as those companies also get the messages. A provider can say with `company` which company is behind it. Look at `customers` in the same file: how many answers at once your server can bear, what a credit is, and your prices, to see costs. A file that you published before this version doesn't have that part, and step 1 leaves the file as it is: copy all of `customers` from `vendor/sunrice/ai-assistant/config/ai-assistant.php`, as a part of it would replace the whole.

**5. The server.** Run Laravel's scheduler, which cleans up every day. Use a cache that all servers of the app share, such as `database` or `redis`, never `array`. PHP needs more workers than `customers.at_once`. If you cache the config, run `php artisan config:cache` again.

**6. Staff turn it on.** In **Settings → AI for customers** choose the model and the most credits a month for all customers together, then turn it on. It can't be turned on without both. The permission is `ai-customers-staff.settings`, which only the super admin has until somebody gives it. AI agents of staff can't read or change this page. Set a limit at the provider as well: see [Credits](#credits).

**7. Put it in a plan**, or give it to one customer in SaaS: the feature **AI assistant** and the amount **AI credits** a month. Both are needed, and nobody has them until you say so. SaaS takes at most 1,000,000 a month, or unlimited; the limit of step 6 holds for everyone. **Give at least what one answer needs**: 9 credits with the default config, and more with many tools or long chats. The settings page of step 6 names the number for your model, and staff are told when they save a plan, or an amount for one customer, with less. The customer then reads that their plan has too few.

**8. The owner of a workspace turns it on** there, under **AI assistant** in their panel, for themselves or for its members too. After a transfer it is off until the new owner turns it on.

Try it with a customer of your own before you put it in a plan that others have. Your privacy page has to say that messages, and the records needed to answer them, go to the companies you chose.

### What a tool has to do

It is a `CustomerTool` of SaaS, as the two in [Set it up](#set-it-up). **It is your code, and the boundary between customers holds only when it finds its records with `records()` and `find()`.** One that asks the database with `DB::table()`, `count()` or `pluck()` can read everything, and nothing stops it. A record from outside that it loads with Eloquent does end the call. When it caches something, the workspace and the ids it may see have to be in the key.

One that only reads is marked `#[IsReadOnly]`. One that changes something implements `DescribesChange`: `describe()` returns what the person sees on the card, and nothing runs until they press Confirm. For something new there is `Change::new(__('Add this site?'))->with(__('Name'), $name)`.

- **`describe()` runs before anybody has confirmed anything, and more than once:** whenever the model asks, and again at the press. It says everything that `run()` would do with the same arguments, refuses what `run()` would refuse, and does nothing: no mail, no job, no call to another server. What it writes on the connection of its model is undone. If it ends that transaction, with a `commit()` or a change of a table, there is no card and nothing runs, also when it begins another one after it. What it wrote until then stays. At the press only a transaction that is really ended counts: a `DB::commit()` with a `DB::beginTransaction()` after it ends nothing there, as the one of the card is around it.
- **`run()` sends only after the commit.** It runs once, in one transaction with its card. Put mail, jobs and calls to other servers in `DB::afterCommit()`: only then is it certain that the change was saved.

Some tools are never offered, and the log says once a day which and why:

- one about accounts, members, plans, invoices, payments, chats or the activity log, also to read: any model of `sunrice/saas`, `sunrice/account`, `sunrice/admin`, this package, `laravel/ai` or `spatie/laravel-permission`, a model that extends one, and whoever can sign in. Nor a model of your own on one of their tables, on the table of sessions or on that of password resets. Other models of your app and of other packages are offered. If yours reads one of those tables in another way, such as through a view or a relation, nothing here can tell;
- one that changes something without `DescribesChange`, or that does more than create, update or put in the trash;
- one that changes something on another database connection than the table `ai_customer_confirmations`: the change and its card couldn't be saved together.

### Test your tools

Add this test, with `<env name="SUNRICE_MULTI_TENANT" value="true"/>` in `phpunit.xml`:

```php
<?php
// tests/Feature/AssistantTest.php

namespace Tests\Feature;

use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Sunrice\AiAssistant\Testing\AssistantIsolation;
use Sunrice\Saas\Workspaces\Workspace;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_tool_tells_of_another_workspace(): void
    {
        Http::fake(); // The tools run for real here.

        AssistantIsolation::check([
            'sites' => fn (Workspace $workspace, string $name) => Site::query()->forceCreate(['workspace_id' => $workspace->id, 'name' => $name]),
        ]);
    }
}
```

**It runs `run()` of every tool for real, and often:** 24 times for `RenameSite`, more with more arguments. Only the database is undone. So fake whatever else your tools reach, as `Http::fake()` does here, above all what costs money. What waits in `DB::afterCommit()` doesn't run. Two tools take about 2 seconds.

`Isolation::panel()` of SaaS tries strangers; this tries the same person in two workspaces, with a chat in one. Give each entity type something that makes one with that name. Keep `Isolation::panel()` too, with `covered: ['assistant.*']`, as the routes of the assistant are tested here.

It fails when a tool

- shows, changes or counts anything of the other workspace, or answers differently for an id of it than for one that never was;
- shows the name of the other workspace, the name or address of somebody who is only there, a chat of somebody else, or a line of the activity log;
- answers in one workspace with what it kept in the default cache for the other, or for other chosen things;
- leaves a text it was given off its card, changes another record than the one on it, or refuses what the card offered;
- sends a mail or a notification, queues a job, calls another server with Laravel's `Http`, or writes on another connection while it describes.

A tool with an argument it can't fill is named, for the second parameter. Numbers, UUIDs and ULIDs in the answer of a tool that changes something may differ each time, as those of a new record do. Any other random text in it, such as a code, makes the test fail.

**What it can't see:** a name that comes back shortened or changed; other data of people or workspaces than what is listed here, such as a phone number, a role or an invoice; tables of your app that aren't an entity type; a number or a yes or no that the card leaves out; what a tool keeps in a file, in another cache store or, unless it is a name, in the process; a call with cURL or a client of its own, a job after the response, and what `run()` sends; what a tool does only for a value that the test doesn't give; and how long an answer takes. Read your tools for these.

### What customers and staff get

- **AI assistant** in the panel of customers. Above the chat always stands which workspace and which things it can see; before the first message a person can choose them, and from then on they stay. They read which companies get their messages, and again when one is added. The menu has it for who can use it, for the owner whose plan has it and who can turn it on, and for who has chats to read.
- A chat is there only for who had it, and only while they still reach all it is about. At each call of a tool it is asked again who the person is, their role, the plan, the switches and the chosen things.
- A change needs a card with the workspace, the record, and the old and new value. Only its person can confirm it, for 30 minutes, once. At that moment all of this is asked again, and if the record isn't the same any more, nothing runs. The activity log has it with "AI assistant". When its process dies halfway, the card says that nobody knows what came of it, and it doesn't run again.
- The owner sees how many credits each person used, never what they asked.
- **Customer AI usage** for staff, behind the permission `ai-customers-staff.usage`: credits and cost, in the `currency` of your prices, for each month, customer and step. It isn't there until `php artisan migrate` has run. It shows no text of customers.
- `ai-assistant:prune` deletes what customers wrote when its time has come, in single tenant too: after the days that staff set without a message (90, or empty to keep them), and 30 days after someone lost the workspace or a chosen thing, or since the row of their account or workspace is missing. So a cleanup in the middle of a restore deletes nothing that you still need. Of an account that is anonymized, or deleted through its model, it goes at once.

### Answers at once

Each answer keeps a PHP worker busy, so there are `customers.at_once` (5) places in the whole app. One person has at most 2 of them (`at_once_per_person`), and all workspaces of one owner together 3 (`at_once_per_owner`). Both stay below `at_once`, whatever you set. So one customer can't keep the others out, but several together can still fill it: **with these numbers two accounts are enough**, and one person can have both. Don't put AI credits in a plan that is free for everybody without raising `at_once`, and the workers of PHP with it. With `at_once` 2 or 3 one member can also take all the places of their owner. With `at_once` 1 there is one answer at a time for everybody, whoever comes first: enough to try it, not for real use.

Whoever has to wait reads why, and it costs them no credits, no place and none of their messages a minute (`per_minute`, 10). For each message a minute the server looks at six tries, so 60; after that it refuses before it reads anything of the chat. Such a request still costs what any small page of the panel does, so keep the limit for requests that your web server has.

An answer that ends gives its places back at once. When its process is killed, by a restart or a deploy, they are free again after the `timeout` of the config plus a minute: 150 seconds. A long answer renews them before each step and while words come in. If one tool takes longer than that, the answer ends after it, and says so. This works with the cache stores of Laravel, such as `database`, `redis` and `memcached`. With a store of your own whose locks can't be renewed, a killed answer keeps its places for 750 seconds.

### Credits

A credit is 1,000 tokens in, or 250 out, unless you give a model another weight. Before each step the most it can cost is held, and what is held and used together never passes the amount of the plan or the limit for all customers.

**The bill of the provider can be higher than what is counted.** When a customer closes the page or presses stop halfway, what was sent and what came until then counts, as nobody tells what the model still wrote. That can be the rest of the step: at most `max_tokens_per_step` (2,000 tokens, or 8 credits) for each answer that is closed. A step counts for at least 1 credit, so in the worst case, with nothing but closed answers, the provider bills 9 times what is counted. Lower `max_tokens_per_step` to lower that, and set a monthly limit at the provider: only that one is certain.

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

Every text on a screen needs an Indonesian one in `lang/id.json`; a test names the missing ones. Write what a good Indonesian product would say there, not the English word by word: short, active, "Anda" only where needed. One word for one thing: Conversation = Percakapan in the request log, Running = Berjalan while a tool runs, Undo = Urungkan, trash = tempat sampah, draft = draf, live = tayang, published = terbit, log = log, usage = pemakaian, limit = batas, on/off = aktif/nonaktif, AI provider = layanan AI.
