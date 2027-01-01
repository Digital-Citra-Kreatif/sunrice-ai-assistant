# Changelog

## Unreleased

**To update:** an app that requires `^0.2` stays on 0.2, so run `composer require sunrice/ai-assistant:^0.3 -W`.

**After you update:** this version needs `sunrice/admin` 0.8.31 or later. Run `php artisan migrate` (five tables that stay empty in a store) and publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`.

- An assistant for the customers of a multi-tenant app is being built and is **not ready to use** ([README](README.md#for-customers-not-ready-yet)). So far: a settings page for staff, a switch for owners of a workspace, the cleanup, credits a month in a plan, a page for staff with use and cost, the one way to a tool, a chat that reads, changes that a person confirms on a card, credits per person for the owner of a workspace, and `AssistantIsolation::check()` to test an app's tools. The model knows which day it is in the time zone of the panel, and costs are shown in the currency of your prices (`customers.currency`). Staff are told when a plan has too few credits for one answer, and so is the customer. The page of the assistant asks for all workspaces at once, and the usage page finds a month by an index. One person or owner can't take all places for answers (`customers.at_once_per_person`, `at_once_per_owner`). All of it is off until staff turn it on, put it in a plan, and the owner of a workspace turns it on there. A store sees nothing of it.
- Between the update and `php artisan migrate`, the page with the use of a plan opens, and an account can be deleted or anonymized.
- Someone who was removed from a workspace while a chat was open reads that the chat can't be used any more, also when they press **Confirm change**. It said that the connection was lost, or showed a page that wasn't found.
- A customer keeps the question and the words of an answer that broke halfway, and one line says why an answer isn't whole.

## 0.2.7 (2026-12-31)

**After you update:** No migration or asset update is needed.

- In Indonesian, the request log now says **Percakapan**, screen readers announce **Berjalan** while a tool runs, and errors without a message say **Terjadi kesalahan.**

## 0.2.6 (2026-12-31)

**After you update:** this version needs `sunrice/admin` 0.8.31 or later. There is nothing to migrate. Publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`.

- The log is a list like the others in the panel: the total, the page size, and the admin, the model and the dates under **Filters**. It says whether there is nothing yet or nothing that matches.
- Each request in the log has its own page, with an address to reload or share. Who may see it is the same as before.
- The log says in a sentence why a request got no answer. The error itself, the provider, the model and the tool calls are under **For developers**, closed at first.
- The card that asks before a change names it on its button, such as **Move to trash** or **Record refund**, instead of **Confirm**. For the trash the button is red, and the card says the change can be restored.
- The card is in the language of the panel, also for a refund, an order, a payment, a module, a pricing rule and a flash sale.
- A change card names its fields in words, and keeps the folder of the backup under **For developers**.
- Without an AI provider, the chat says who can fix it, and has the key to set under **For developers**.
- Statuses have the colors of the rest of the panel, and dates and times its format.

## 0.2.5 (2026-12-30)

**After you update:** there is nothing to migrate. Publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`.

- On a phone, staff reach their earlier chats, the search and a new chat with **Your chats** and **New chat** above the chat, and the field to write in is on the screen at once.
- The assistant no longer says that every change can be undone. The card that asks before a change that can't be (a tool in `tools.irreversible`, such as a refund) says so above **Confirm**.
- A question that got no answer has a **Try again** button, also after a reload.
- Staff can give a chat another name, in the menu of the chat.
- In the table of the log, the question of a request opens it. It works with the keyboard too; the rest of the row no longer opens anything.
- For screen readers, the button on a change card that opens the site names the page it opens.

## 0.2.4 (2026-12-25)

**After you update:** there is nothing to migrate. Publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`.

- The whole assistant for staff is in Indonesian when the panel is: the chat, the cards, Undo, the log, the usage page, the menu and the permissions. Dates and numbers follow the language of the panel too.
- "Today" is the day in the time zone of the panel (`sunrice-admin.timezone`), for the assistant, the daily and monthly token limits, the usage page, the dates in the log and `ai-assistant:reset-usage`. It was the day in the app's time zone.
- On a phone the log is a list that shows the question, the status and the tokens, and the usage page and the change cards fit the screen. The pages have the same space under their title as the rest of the panel.
- The README says how to update from 0.1 without losing Commerce, how to remove the package, and that `--force` replaces your `config/ai-assistant.php`.

## 0.2.3 (2026-12-25)

**After you update:** there is nothing to migrate. Publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`.

- Before the assistant puts code on the site that runs for visitors, the admin confirms it on a card that shows all of it: a new value of a Code field in the settings (such as Site code), and a template or stylesheet that gets a `<script>`, an `<iframe>`, an inline event handler or an address outside the site. What the current version already has doesn't count. All other changes still go live at once. An approved change is saved as the card showed it.

## 0.2.2 (2026-12-25)

**After you update:** there is nothing to migrate. Publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`.

- A chat and its question are kept before the answer starts. After Stop, a closed page or an error, the chat goes on: what was written, the changes with their Undo and the files are still there after a reload. Changes that were missing from older chats show again.
- Stopped and failed answers count toward the token limits: each step as soon as it ends, and one that was cut off with an estimate. The log has a new status for them, **Stopped**, and they no longer stay on Pending.
- Once the browser is gone, no tool runs and no next step starts.
- An answer that is empty, was cut off at the token limit or broke off says so in one line.

## 0.2.1 (2026-12-25)

There is nothing to migrate or to publish again.

- Undo asks for the right to make the change, and not only for the assistant's own permissions: the permission of the tool that made it, and the right to change each record in it. To undo something new, an admin needs the right to delete it. Settings ask for the permission of their own section, so admins without the super admin role can undo those too.
- Undo never deletes for good. Something new without a trash (a user, a role, a menu, a language of an entry, a flash sale) has no Undo any more: delete it in the admin. A new entry goes to the trash with its text and versions, so restoring it gives all of it back.
- A change of another admin is not found (404) for those who may not see the log.
- The Undo button only shows for admins who can use it.
- Undoing the trash or restore of a product takes the assistant's permission for products, as the change itself does. It asked for the one for content.
- Undoing the first publish of a product takes it off the site and keeps its product data, so it can be published again with its price and stock. A product that lost them when 0.2.0 or older undid its first publish can be published again with another SKU.
- Signing an account out everywhere or locking it has no Undo, also when an older version made the change. Unlock an account in the admin.
- An admin's own email address can't be put back with Undo. They change it on their own screen, with their password.

## 0.2.0 (2026-12-25)

**Before you update from 0.1:** if your `composer.json` doesn't name the CMS and Commerce, run `composer require sunrice/cms sunrice/commerce` first. This package no longer brings them, and Composer would remove them. For all other stores, chats, log, usage, files, Undo, permissions and settings stay as they are.

**After you update:** run `php artisan migrate` (one new, small table, needed before a confirmed action can run) and publish the assets again with `php artisan vendor:publish --tag=ai-assistant-assets --force`. A card that was waiting for a Confirm during the update asks once more.

- The CMS and Commerce are no longer required, so an app without a store can install the package. `AiAssistantPlugin` still needs both, and says which one is missing and how to install it.
- **Settings → AI assistant** switches the assistant on and off for staff. It is on by default, and has a permission of its own. `AI_ASSISTANT_ENABLED=false` still wins.
- When the assistant is off, the chat says so without the name of a setting in `.env`, and links to Settings for those who may turn it on.
- `sunrice:install` no longer adds the plugin by itself: add `->plugin(AiAssistantPlugin::make())` as the README says.
- Chats are private to the person who had them. Someone who uses the panel as somebody else gets a page that says so on every page and action of the assistant.
- Links in answers show their full address and ask before they open, except links to the panel itself. Images are drawn only from the site itself; others become a link.
- Chats and their files are kept unless you set the new `chats.keep_days` (`AI_ASSISTANT_CHAT_DAYS`). Files in chats now follow that setting instead of the log's, so they are no longer deleted after 90 days by default. `ai-assistant:prune --days` is about the log only.
- Each Confirm runs its action once, with any cache store. When a confirmed action fails, the chat says so, and asking again shows a new card.
- [SPEC.md](SPEC.md) and [PLAN.md](PLAN.md) describe an assistant for the customers of a multi-tenant app. It isn't built yet.

## 0.1.0 (2026-12-19)

- Introduce the Sunrice Commerce admin assistant with streaming replies, provider fallbacks, permission checks, change history and Undo for supported edits.
- Record topic-check usage before starting the main reply. Skip that reply if the check exhausts the admin's daily or the store's monthly token allowance. Concurrent or in-flight requests may still exceed those limits.
- Verify that an interrupted Undo can be retried after backup storage recovers and that a repeated Undo leaves later edits intact.

Follow the [installation guide](README.md#install) for migrations, provider configuration and admin assets.
