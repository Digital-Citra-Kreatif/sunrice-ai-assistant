# AI assistant for customers: specification
For `sunrice/ai-assistant` (this repository) in an app that is multi-tenant with `sunrice/saas`. [PLAN.md](PLAN.md) says in what order it is built.
Line numbers of `src/…` are those of 0.1.0.

`saas:` and `admin:` are the packages `sunrice/saas` (commit 17c6517, plus the later commit with public extension points) and `sunrice/admin` 0.8.26.
"Tried" means: tried in a throwaway copy that is deleted again. "Read" means: only read in the code.

## 1. In short
- One package, two sides. The staff assistant stays as it is. A second plugin gives the customer panel an assistant of its own.
- A conversation belongs to one person and one workspace, and if they like to chosen things in it (sites, or any other entity type of the app). That scope never changes. Another scope is a new conversation.
- The boundary is in the code of `sunrice/saas`, where roles are read. It is asked again at each tool call. The prompt plays no part in it.
- The assistant only gets tools that extend `CustomerTool`. It reads first. A change needs a card that the person confirms.
- Everything is off until staff turn it on, the plan includes it, and the owner of the workspace turns it on.
- Staff see use and cost. They don't see the text.
- `sunrice/saas` has two small public additions for it that say nothing about AI: a way to narrow a call to one workspace (0.4.2), and a monthly amount in a plan (0.4.3).

## 2. What there was in 0.1.0
| Question | Answer |
|---|---|
| Which tools does it take? | All staff tools, plus those of the current panel (`src/Tools/McpRegistry.php:22`). Each asks for staff permissions, so they are of no use to customers |
| Can it end up in the customer panel by accident? | No. The panel refuses `permissions()` (`admin:src/Panel.php:1364`). Tried |
| Does it need Commerce and CMS? | Yes, in `composer.json` and in `src/AiAssistantPlugin.php:41` |
| Where is it switched on and off? | In `.env` only (`config/ai-assistant.php:12`) |
| Whom do the limits count? | Each member of staff per day, and the whole app per month (`src/Limits/UsageLimiter.php:66`). They are no exact amounts, as the README says. Customers need an amount for each owner |
| Who reads the texts? | Staff with the log permission (`src/Http/Controllers/LogController.php:28`). For customers that must be different |
| Is `CustomerTool` of saas a safe base? | Yes, for tools that use `records()` and `find()`. A tool can go around them (section 5.4) |
| Is `Customer\Reach` of saas the place to narrow a conversation? | **No.** See below |

Narrowing only in `Reach` was tried, for a person in workspaces A and B with a conversation in A:

- A tool could still **create** a record in B. Writes ask `Access::role()` and never `Reach` (`saas:src/Limits/Places.php:94`).
- "The newest 5" gave nothing, since the 5 newest were in B and were removed after the query.
- The list took 33 queries instead of 3, and chosen sites had no effect.

Three things the customer side has to do differently from the start:

- **Staff who use the panel as a customer** must not read that customer's conversations. The panel sees them as the customer (`admin:src/Users/Impersonation.php`). Section 9 says how.
- **Staff and customers share one table of users**, so conversations need to know which side they belong to.
- **Texts of customers have an end.** Old messages are deleted too (section 9).

## 3. How the customer side fits in
### 3.1 Three plugins in one package
| Plugin | Panel | Needs | What it is |
|---|---|---|---|
| `AiAssistantPlugin`, id `ai-assistant` (exists) | default | CMS, Commerce | The staff assistant. Unchanged |
| `CustomerAssistantPlugin`, id `ai-customers` (new) | customer | saas | The chat, and the switches of a workspace |
| `CustomerAssistantStaffPlugin`, id `ai-customers-staff` (new) | default | saas | Settings for customers, use and cost |

The app writes this once:

```php
return AiCustomers::staff(Saas::staff($panel->path('admin')));  // staff panel
$panel->aiAccess()->tools(ListSites::class, RenameSite::class) // customer panel, as today
    ->plugin(CustomerAssistantPlugin::make()->about('your websites and their domains'));
```

`AiCustomers::staff()` adds its plugin only in multi-tenant, as `Saas::staff()` does (`saas:src/Saas.php:45`). The assistant uses the tools the customer panel already has. A tool can be left out of the chat by name, with `->except('rename_site')`; a name that no tool has stops the app at start. `aiAccess()` also lets customers connect AI programs of their own to these tools. That exists today, and the switches here don't change it.

### 3.2 Composer
- `sunrice/cms` and `sunrice/commerce` move from `require` to `suggest` and `require-dev`, with a `conflict` for versions that are too old. `sunrice/saas` is in `suggest` too.
- A plugin whose package is missing stops with one clear sentence that names the package and the command.
- `extra.laravel.sunrice-plugins` makes the installer add the staff plugin (`admin:src/Actions/Install/AddPanelPlugins.php`). In an app without a store that would stop the app. The entry goes, and the README gives the line to add.

### 3.3 Existing stores
- Same plugin, tables, routes, permissions, config keys and settings. The new tables stay empty. Without `sunrice/saas`, nothing of the customer side is registered.
- **One exception, for the release notes.** A store that never required Commerce or CMS itself, and has them only through this package, would lose them. So this comes out as 0.2.0. A store on `^0.1` doesn't get it by itself, and the first line of the upgrade notes is `composer require sunrice/cms sunrice/commerce`. For all others there is no step.

### 3.4 Other ways, and why not
| Way | Why not |
|---|---|
| One plugin for both panels | The customer panel refuses its permissions, and the staff tools are always in it |
| Let staff tools serve customers | They ask for staff permissions and know no workspace. One mistake opens everything |
| A separate package for customers | The chat, streaming, providers and files would be copied, or need a third package. It can still be split later |
| Build it into `sunrice/saas` | Every multi-tenant app would carry it. The owner wants it optional |
| Filter the answers of tools afterwards | Text in a record can hide anything. Writes have happened by then |
| Tell the model its boundary | A prompt is no boundary |
| A global scope on the models | It changes the whole app, and `DB::table` ignores it |

## 4. Who may do what
"Owner" is the owner of the workspace. "Admin" and "member" are the other roles in it (`saas:src/Workspaces/Role.php`).

| | Staff with the settings permission | Staff with the use permission | Owner | Admin, member | Removed, stranger |
|---|---|---|---|---|---|
| Turn it on for the app, choose models, set the ceiling | yes | no | no | no | no |
| Put it in a plan, or give it to one customer | with the saas permissions for that | no | no | no | no |
| Turn it on for a workspace | no | no | yes | no | no |
| Let others in the workspace use it | no | no | yes | no | no |
| Chat | no | no | when on | when on for others too | no |
| Read a conversation | no | no | only their own | only their own | no |
| See a record through it | no | no | what their role sees | what their role sees | no |
| Confirm a change | no | no | their own card | their own card, if their role may do it | no |
| Delete a conversation | no | no | their own | their own | no |
| See use and cost | no | everyone's, in numbers | their workspaces, and per person | their own | no |
| Read text, as staff signed in as the customer | no | no | – | – | – |

Whether someone may chat now, all of these have to be yes, asked at each message and before each step of an answer:

1. `AI_ASSISTANT_ENABLED` isn't false.
2. The staff switch for customers is on, and a model is chosen.
3. The owner's plan has the feature `ai_assistant`.
4. The switch of the workspace is on, and was turned on by its owner of now.
5. The person is the owner, or the switch for others is on.
6. The person has a role in the workspace, and it is active.
7. All chosen things are there and visible to them.
8. Nobody is using the panel as someone else.

They are asked in another order: first whose conversation it is, then 8, 1, 2, 6, 7, 3, 4 and 5. So somebody who was removed doesn't hear what the plan of the owner has, or which switch is off. Nothing is kept from one time to the next, not even the settings that a request remembers: the class `EightQuestions` reads them again.

## 5. The boundary
### 5.1 The rule
What a tool reaches = what the person may do **now** ∩ the workspace of the conversation ∩ the things chosen for it.

- With no things chosen, it is the whole workspace, as far as the role goes.
- With sites chosen, only those sites are there. Other entity types are not there at all. Nothing can be created, since a new thing was not chosen.
- What isn't in the scope is "Not found.", as for a stranger. So the answer doesn't give away that it exists.

### 5.2 The one place
A public method in `sunrice/saas`, since 0.4.2 (its SPEC 8.10):

```php
Saas::only($workspace, ['sites' => [12, 15]], fn () => app(ListSites::class)->handle($request));
```

It can only narrow, never widen. One inside another gives what both allow. It ends when the closure ends, also after an error. It knows nothing of AI, and could later serve an access token for one workspace, which saas SPEC 14 left out.

It is enforced in **`saas:src/Workspaces/Access.php`**, in `workspaces()` (line 62) and `role()` (line 134). All reads pass the first and all writes the second:

```
tool → records(), find() → CustomerResource::query()  → accessibleTo() → Access::workspaces()  ← narrowed
     → can()             → Reach                      → accessibleTo() → Access::workspaces()  ← narrowed
     → create, update    → Places                     → Access::lock() → Access::role()        ← narrowed
```

What was built refuses more than was designed here:

| | In a scope |
|---|---|
| Moving a thing, out of the workspace or into it | Refused, for the owner of both too |
| Creating, copying, restoring or switching on, with things chosen | Refused. Also restoring one that was chosen: it isn't told apart from a new one |
| A new workspace, accepting an invitation; plan, invoices and usage | Refused, or not there |
| People, invitations and name of the workspace, with things chosen | Not there |
| A resource whose `scope()` asks for no workspace | An error that says so |
| An empty list of things, or a type without ids | An error, never "all" |
| A generator, lazy collection, closure or streamed answer that comes out of it | An error: it would work later, without the boundary |

**What it can't hold:** code that asks nobody (`Site::find()`, `DB::table()`, `$workspace->members`), a job, mail or `DB::afterCommit()` that runs later, what other packages show about a person, and what staff do by permission. Limits count all that the owner has, inside it too. A listener, or a job that runs at once, runs inside it.

The assistant calls a tool in one place only, the class `ScopedCall`. It gets the id of a conversation, the name of a tool and its arguments. It loads the conversation, asks the eight questions of section 4, and runs the tool in `Saas::only()` with the guard of 5.4 around it. It runs in the panel of customers only. A tool that isn't marked as read-only runs only when the caller says that the person confirmed exactly this call. No other class for customers may call `handle()`, and a test over the source checks that.

### 5.3 During an answer
An answer can take a minute. The role is not kept from its start: each call asks anew, because `Reach` remembers only in GET requests and the chat is a POST.

**Tried:** a member was removed halfway through a streamed answer. The first call gave the site. The same call after the removal gave an empty list. The panel was still the customer panel.

What was read before the removal may already be on the screen or at the provider. That can't be taken back.

### 5.4 What a tool of an app can do wrong
| Mistake | What stops it |
|---|---|
| Extends `Tool` and not `CustomerTool` | Refused at start (exists, `saas:src/Customer/CustomerPlugin.php:104`) |
| Deletes for good | Refused at start (exists) |
| Says "read only" and writes | Its transaction is undone (exists, `saas:src/CustomerTool.php:102`) |
| Starts from the model: `Site::find($id)` | Nothing at start. The guard (`ScopeGuard`): during a call, a record of an entity type that Eloquent loads from outside the scope ends the call, also when the tool catches the error. When the workspace wasn't loaded with it, the guard looks it up. A record without its id counts as outside |
| `count()`, `pluck()`, `toBase()`, `DB::table()` | The guard **doesn't see these. Tried.** Only the isolation test finds them, if it covers that argument |
| An `exists` or `unique` rule without the workspace | Gives away that a name or id exists. Only the isolation test |
| A model with customer data that isn't an entity | The guard doesn't know it. Its resource must use `within()` (`saas:src/CustomerResource.php:174`). Isolation test |
| Starts a job, a mail or a web request while it only reads | Not undone. Documentation, and `DB::afterCommit()` |
| Does so while it describes a change | Not undone, and nobody has confirmed anything. The isolation test finds it |
| Ends the transaction while it describes: `commit()`, or a change of a table in MySQL | What it wrote stays, but there is no card and nothing runs, also when it began another transaction since. The log says so |
| Keeps something in the cache under a key for all workspaces | Nothing at run time. The isolation test, for the default cache |
| Answers with too much, such as a secret column | Only what `run()` returns goes out. An answer of more than 16,000 characters is clipped, and the model is told so. Review |
| Puts text of a customer in an error | The log gets the class of an error, its file and line, and the name of the tool, never its message. The model gets "That did not work." |

The guard gives no false alarm with tools that use `records()` and `find()`. It is a net, not the boundary.

**So this stays true and has to be written in the docs:** a tool is code of the app, and code that asks the database directly can read everything. The boundary holds for tools that use `records()`, `find()` and `workspaces()`. For the rest there is the test.

### 5.5 The test for apps
`Isolation::panel()` tries strangers, over the HTTP address of the tools (`saas:src/Testing/PanelIsolation.php:599`). It doesn't try the case that matters here: **the same person in two workspaces, with the conversation in one.** This package adds `AssistantIsolation::check()`, one line in a test of the app. It calls each tool of the chat with ids and names from B, in each argument, and fails when anything of B comes back or changes, or when the answer differs from that for an id that never was. Then B gets more records, and every tool that reads must still answer the same: that finds a count. A tool that changes something also has to describe it: with the text it was given on the card, no other record changed, and nothing that it refuses once somebody confirms. While it describes it may not send a mail or notification, queue a job, call another server or write on another connection.

No answer and no card may have in it the name of B, the name or address of somebody who is only there, a word of their chat, or a line of the activity log. All of these are long and random, so that no other word looks like them. What a tool was given it may say back. And each tool that reads is asked in A and then in B, in one process: its answer has to be the same as without the first. The cache of the app is replaced for the test, so nothing older is in it.

`run()` runs for real, 24 times for a tool that renames, and only the database is undone. So the app fakes in its test what else a tool reaches. Numbers, UUIDs and ULIDs in the answer of a tool that changes something don't count as a difference.

What it can't see is in the README, for whoever writes the test. An argument that it can't fill must be named, as `Isolation::panel()` does.

The routes of the chat have tests in this package. Until saas knows that, the app gives `covered: ['assistant.*']` to `Isolation::panel()`.

## 6. On and off
| Switch | Who | Where | Default |
|---|---|---|---|
| `AI_ASSISTANT_ENABLED` | who deploys | `.env` | on. Off beats all others |
| Assistant for customers | staff | Settings → AI for customers | off |
| Model customers get: one of the tiers in the config, with its fallbacks | staff | same page | none. Without one the switch stays off, and when it is taken out of the config it is off again: no other one takes its place |
| Days a chat is kept after its last message | staff | same page | 90 is filled in, and can be emptied to keep them |
| Ceiling for the app per month | staff | same page | must be filled in. There is no "unlimited" |
| Feature `ai_assistant` and the monthly amount | staff | Plans and Access, in saas | not included, 0 |
| Assistant in this workspace | owner | page of the workspace | off |
| Others may use it | owner | same | off |
| Staff assistant | staff | Settings → AI assistant | on |

- **Off stops new use at once** and takes nothing away. Conversations can still be read, as in saas SPEC 10.
- The settings are a page without open fields, so an AI agent of staff can't change them (`admin:src/Panel.php:855`).
- The staff switch of the staff assistant is simple: one setting that starts as "on". If the config says off, it is off. So nothing changes in an existing store.
- The switch of a workspace keeps **who** turned it on. After a transfer that isn't the owner any more, so it counts as off until the new owner agrees. No event of saas is needed. The daily cleanup removes the old switch, so it is also off when the workspace goes back later. When it goes back on the same day, the first owner's own yes counts again.
- Its permission is one that only the super admin has at first, as with the settings of saas.
- Turning a workspace on asks for the staff switch and the plan. Turning it off asks for nothing.
- The models are chosen by label. The page names the companies behind each, fallbacks included. A fallback can be another company than the first (`config/ai-assistant.php:66`).
- The model of the default config is a free one. Free models may keep what they get. It is never chosen for customers by itself, and the page says so.

## 7. Plan and monthly amount
### 7.1 What a plan says
- The feature `ai_assistant`, with `Saas::feature()`. This exists.
- An amount `ai_credits`: so many credits a month, with `Saas::amount('ai_credits', 'AI credits', used: …)`, since saas 0.4.3. An amount that nobody set is 0. "Unlimited" has to be chosen, and the ceiling of the app holds for it too.
- **saas only shows and compares an amount.** It keeps what somebody may have, asks this package how much is used, and refuses nothing. So this package writes the owner down with each step, and refuses what is too much under its own lock (7.2).
- "Used" is what was used plus what is held, so what saas shows as left is what a next step can have.
- A month has to have at least what one step can cost, or no answer ever starts: `Credits::forAnAnswer()`, 9 with the default config. A plan with less can be saved, and staff are told at once; the customer reads that the plan has too few, not to wait for the next month.
- A form of saas takes at most 1,000,000 a month. Whoever needs more chooses "unlimited", or gives a credit more weight in the config.

**A credit** is a fixed weight of tokens for each model, set in the config (`customers.weights`): by default 1 credit for 1,000 tokens in, and 4 for 1,000 out, rounded up for each step. A customer never sees tokens. The costs in money are for staff only, from a price per model in the config (`customers.prices`, in `customers.currency`). Without a price the cost isn't known, and the page of staff says for how many steps that is so.

**A month** is a calendar month in the time zone of the business, as saas counts it. A step belongs to the month of its hold, also when it ends in the next one. It is charged to who owns the workspace when a step starts. After a transfer the new owner pays for new use, and what was used stays with the old one. When a plan gets smaller, the new amount counts at once, and what was used stays used.

### 7.2 Two requests at once
Before each step of an answer the most it can cost is **held**: the estimated tokens in, plus the maximum out. Afterwards the hold becomes what was really used, however the step ended:

| The step | What counts |
|---|---|
| Ended, and the provider says what it used | That |
| Ended without a word about its use | What was sent and what came, estimated |
| Broke halfway, or the browser went away | What was sent and what came until then, estimated. Thoughts that the provider didn't send aren't seen |
| Was refused before the first word: too many requests, no credit, overloaded | Nothing |
| Taken over by a fallback | Each attempt for itself |
| Never ended, as its process was killed | The whole hold, after 15 minutes |

PHP notices that a browser is gone only when it writes. So while the model thinks, or its first words are held back, a sign of life goes out each second. While PHP waits for the first byte of a provider it can't notice anything; the step after it doesn't start. A hold takes a short transaction that locks two rows, always first that of the owner and then that of the app. Both rows are made beforehand, in a statement of their own. Nothing is read without a lock between the two, as MariaDB can then refuse the second one as out of date. No lock is kept while the provider answers.

**Tried** on MariaDB before it was built, 24 processes at once, five times, an amount of 1,000 and a ceiling of 5,000:

| | Highest for one owner | Highest for the app |
|---|---|---|
| Check, then write | 1,200 to 1,900 | – |
| Hold, then settle | 990 | 4,950 |

There were no deadlocks. A first version that made the row inside the locking transaction had hundreds, so that detail matters. The class `CreditLedger` has the same test (`tests/Races`), with one owner, with three under one ceiling, and with a process that is killed.

| Exact | Not exact |
|---|---|
| Used + held never passes the amount or the ceiling at the moment of a hold | Tokens in are estimated. A step can cost more than its hold, by the error of that estimate |
| Two requests never get the same last credits | The provider counts. Its bill can differ |
| An answer stops before a step that no longer fits. What was written until then stays | If the connection breaks, the use never arrives, and an estimate counts. What arrives after the 15 minutes changes nothing any more |

When a step did cost more, the difference is written as used and shown to staff, and it lowers what is left. So it can go over by a little, but not unnoticed. The staff page shows how often that happened.

**The ceiling can be passed by closed answers.** When somebody closes the page or presses stop, the provider may write on, and it tells nobody how much. What was sent and what came until then counts, and the rest of that step doesn't: at most `max_tokens_per_step`, by default 2,000 tokens or 8 credits for each closed answer. A step counts for at least 1 credit, so the bill can be at most 9 times what is counted, and only if every answer is closed right after it began. In general that is 1 + `max_tokens_per_step` / 1,000 × the weight of tokens out. What bounds it is the number of messages a minute and the amount, which goes on being used up. Whether providers do write on, and whether to count the whole hold instead, is decided after the trial with a real one (PLAN A5). Until then: a limit at the provider too.

### 7.3 Answers at once
No step starts more than ten minutes after its answer did. Each answer keeps one PHP worker busy, and nobody may take all of them. So an answer needs all of these, in this order:

| Place | How many | Who has to wait reads |
|---|---|---|
| Of the conversation | 1 | An answer is still being written in this chat |
| Of the person | 2 (`at_once_per_person`) | Their answers in other chats are still being written |
| Of the messages of a minute | 10 (`per_minute`) | They are sending too fast |
| Of the owner of the workspace, in all their workspaces | 3 (`at_once_per_owner`) | Others on the plan are getting answers |
| Of the app | 5 (`at_once`) | It is busy |

- Those of a person and an owner are always fewer than those of the app, whatever the config says, so one customer can't take the last place. Several together still can. With `at_once` 1 whoever comes first has the only one.
- When one of them isn't free, those already taken are given back, the message of the minute too. The place of the app comes last, so whoever is refused never holds one that others need.
- A place lasts for one step: the `timeout` plus a minute, so 150 seconds. Before each step, before each tool, and at most every 15 seconds while words come in, all of them are renewed together. So a killed process gives them back after that time, and a long answer keeps them. An answer that finds one gone, after a tool that took longer, stops before the next step and says so. It never takes a place back that somebody else has now.
- The locks of all stores of Laravel can be renewed with `refresh()`. Read in its source: only by their owner, and only while they last. MySQL says no to a second time in the same second, as nothing changes, so that isn't asked. A store of somebody else whose locks can't do it gets them for a whole answer, 750 seconds.
- All of them are locks in the cache of the app, so its servers must share one. A message keeps its place for a minute: a counter can lose messages that come together, as `RateLimiter::hit()` of Laravel does.
- **A refused try** starts no answer, holds nothing and calls no provider. It costs about 23 small queries, of which 12 are those of any request to the panel: about 10 ms of one worker, measured on SQLite. What bounds it is a counter of six tries for each message a minute, so 60. After that only the 12 are left. This one may lose a try. What still comes then is as any other request, and is for the limit of the web server.

## 8. Changes
1. The model asks for a change. **Nothing runs.** The server writes a card in the table `ai_customer_confirmations` and ends the answer. Another card that waits in this chat is cancelled, so there is never a doubt about which one is meant.
2. The card has the person, conversation, workspace, chosen things, tool, exact values, a fingerprint (all columns of the record, and the values shown) and 30 minutes to live. Its id is random.
3. The text of the card comes from the server: the question of the tool, the record, the workspace, and old → new for each value. The words of the model stay outside the card. It is kept with the card, as the old value isn't known any more later.
4. The person presses Confirm. The browser sends the id of the card and nothing else. One update takes the card from "waiting" to "running" and is saved before anything else, so a double click runs once, and nothing brings the card back to "waiting".
5. The **server** runs the kept values. The model isn't asked again and can't change them. In one transaction it locks the people, the workspace and the record, in this order, as `sunrice/saas` does. Nothing is read before that. Then the eight questions, the scope and the role are asked again, and the tool describes its change again.
6. If the record or a value isn't as the card showed it, nothing happens and the card says so. The record is locked by then, so nobody can change it between this look and the write.
7. The change, its line in the activity log and "done" on the card are saved together, or none of them. The log says who, what and "AI assistant", not the text of the chat.
8. With the next message the model hears what came of the card, as data and without the values. What it or the customer says about it changes nothing: each change needs a card of its own.

| On the card | When | Was anything saved? |
|---|---|---|
| waiting | Nobody decided yet | no |
| running | Somebody pressed Confirm | not known yet |
| done | It was saved, together with this word | yes |
| cancelled | By the person, or a newer card took its place | no |
| changed | The record or a value is different now | no |
| refused | One of the questions was answered with no, or the tool said no or broke. The card says why | no |
| expired | 30 minutes went by | no |
| unknown | It still says "running" after two minutes: its process was killed, or the connection to the database broke | Not in the database of the app, as far as anyone can tell. What the tool did elsewhere, nobody knows. It never runs again |

This was tried first, on MariaDB with up to 20 processes: twelve presses at once, a process that is killed halfway, and presses among other writes in the same workspace. With the locks in this order nothing locked itself out. With the record first, it did. Two things came out better than designed: the moment between the look and the write is gone, and a killed process leaves nothing half done. When the record of a tool is in another database than the cards, "done" and the change can't be saved together. So such a tool isn't offered, and a card that waits for one is refused.

The confirmation of the staff assistant (`src/Tools/ConfirmationGate.php`) isn't used for this. It knows no workspace, and after it the model repeats the call.

- A tool that changes something is offered only when it can describe its change (`DescribesChange`, a small interface of this package). Without that it isn't in the chat, and the log says so and why, once a day. What a tool writes while it describes is undone, and its word counts only if its transaction is still as it was. A savepoint with a random name shows that: it is gone with the transaction, also when the tool began another one. It describes without a person who confirmed anything, and more than once, so it may do nothing else; `run()` sends after the commit. A value that isn't in its schema is refused, as the card couldn't show it.
- **Nothing is deleted for good.** Such tools are refused at start. Moving to the trash is possible where a type has a trash, with a card. Restoring is done on the page of the thing.
- **No undo in the first version.** The undo of the staff assistant asks for staff permissions and knows no workspace, so it must not be offered. The customer can change the value back.
- Never in the chat, also not to read: members, transfer, plans, invoices, payments, accounts, chats, the activity log, the switches of the assistant. That is a rule and not a list: a tool isn't offered when its model, or one that it extends, is of `sunrice/saas`, `sunrice/account`, `sunrice/admin`, this package, `laravel/ai`, `spatie/laravel-permission` or the notifications of Laravel, or when it is somebody who can sign in. The table counts too, in whatever schema, alias or case the model writes it: those that begin with `saas_`, `sunrice_`, `ai_customer_` or `ai_assistant_`, those that the config of the others names, and those of `sunrice/account` by name, as an app may have an `account_entries` of its own. A test compares these with the migrations of that package. What an app has, or another package makes for customers, is offered. A package that keeps something for staff only, such as notes on a ticket, must not make a `CustomerTool` of it: nothing here can tell.

## 9. Conversations, files and logs
New tables: `ai_customer_conversations` (person, workspace, chosen things), `ai_customer_requests` (numbers only), `ai_customer_confirmations`, `ai_customer_usage`, `ai_customer_workspaces` (switches). The messages stay in the tables of `laravel/ai`, with a kind of participant of its own, so staff and customer chats never mix.

| | Who sees it |
|---|---|
| Conversation, its cards and files | Only who wrote it, while they have access to the workspace and all chosen things |
| Use of the workspace | Its owner: credits, per person and month. No titles, no text |
| Request log | Staff: when, owner, workspace, model, credits, cost, how it ended. No text, IP address or browser |
| Activity log | Staff, as for any change by a customer |

Staff who use the panel as a customer get a page that says conversations are private. All routes of the assistant refuse them. Someone who can read the database can read the text: that isn't prevented, and we don't claim it.

| What happens | Conversations | New use |
|---|---|---|
| Removed from the workspace, or leaves | Gone from the next request, for them and all others. The text is deleted after 30 days; until then it returns if they do | none |
| A chosen thing is deleted, moved or no longer visible | The same | none |
| Role changes | Stay. Calls follow the new role | as the role |
| Transfer | Everyone keeps their own | off until the new owner agrees |
| Workspace deleted | Gone at once for everybody. Text and files are deleted after 30 days, as the cleanup only sees that a row is missing | none |
| Workspace inactive | Can be read | none |
| Plan over, amount used up, any switch off | Can be read and deleted | none |
| Account locked | Can't sign in. Kept | none |
| Account anonymized, or deleted through its model | Text, files and cards deleted at once. Numbers stay, without the person | none |
| Row of an account missing: deleted past the model, or in single tenant, where nothing listens | Text and files deleted after 30 days. Numbers stay as they are, with an id that belongs to nobody | none |
| Account put in the trash | Kept | none |
| Back to single tenant | Nothing is registered. Data stays, and the daily cleanup goes on | none |
| 90 days without a message (setting) | Text and files deleted. Numbers stay 24 months, for invoices | – |

A customer can delete a conversation at any time. This is really deleted, as it is their own text and no record of the app. The cleanup runs in every mode.

**A missing row is no proof.** A restore or an import can be halfway when the cleanup runs, and what it deletes doesn't come back. So:
- A conversation whose person or workspace is missing only gets `unreachable_since`, in every mode, and is deleted after 30 days. The mark goes when they are back. In single tenant the chosen things can't be looked up, so they don't count there.
- At once goes only what a row or an event says: a profile that is anonymized, the event `Anonymized`, and a user model that was deleted and not put in the trash.
- Numbers lose their person only then. A card goes with its conversation, which shows what came of it. The switch of a workspace goes only when the workspace says that somebody else owns it.
- When no settings are saved, nothing is deleted for its age: the default of 90 days could be less than what staff chose.

**Files** come in a later step. They are private, per person and workspace, on a private disk. Pictures are drawn again and a PDF is only ever a download (`saas:src/Support/PrivateFiles.php`). They open only while the conversation does.

## 10. Hostile text
Everything in a record, file or name can be an order to the model, written by another member or a visitor of a site. We take it as given that the model will sometimes obey. What it can then do:

| It tries to | What happens |
|---|---|
| Read another workspace, or a site that wasn't chosen | Not found. The scope isn't in its hands |
| Change something | A card, which shows the real values |
| Make the card look harmless | The card is made by the server. Names and values are plain text on one line. What is too long is clipped with "…", and a button shows all of it. A character that can't be seen, or turns the direction, is shown by its number (`[U+202E]`), as it is part of what would be saved |
| Send data out through a picture | Pictures from other addresses aren't drawn, whatever the security headers say |
| Send data out through a link | A link shows its full address and asks before it opens |
| Use up the amount | At most 12 steps for each answer, the hold, and the amount |
| Carry an order into a later chat | Within the conversation it can. It never reaches another one |

**What remains:** a hostile text can make the assistant say something false, or show a wrong link. The chat says that answers can be wrong.

The check of the subject for the staff isn't used: it is made for a store. The instructions for customers are short, and the app gives the subject.

## 11. What leaves the app
| Sent to the AI provider | Not sent |
|---|---|
| The message and the last 20 of the conversation, as text only. What a tool found earlier isn't sent again: it is looked up again, as it can have changed or be out of reach | Name, email, phone and IP address of the person, unless they are in a message or record |
| What tools return: names and details of records | Records nobody asked for |
| Text or pictures of files added to the chat | Passwords and keys: tools must not return them |
| Name of the workspace, names of tools | Members, plan, invoices |

The owner reads this before turning it on. Each person reads a short form before their first message. Both name the companies from the chosen model and its fallbacks. When staff choose another company, the notice comes again: with each message the browser says which companies its person was told of, and the server refuses a message when one is missing. What they were told is kept in the browser and in no table, so on another device it is asked again.

Text for the privacy page of the app is in the docs. Whether an agreement with the provider is needed, and in which country it works, the operator has to decide. The software can't.

## 12. Screens
The same chat as staff have: same components, look, dark mode. What changes:

- In the menu for who can use it, for an owner who has it in their plan and can turn it on, and for who has chats to read.
- Above the messages: the workspace, and "Everything in it" or the names of the chosen things. A tap shows them in full. Before the first message a tap changes them; a new chat starts with the first workspace and everything in it, so nobody has to answer a question first.
- On a phone: the list of chats is behind a button, the field stays above the keyboard, cards are as wide as the screen with two large buttons.
- When nothing was answered, the text goes back into the field. That holds without credits, without internet and after "stop" too.
- An answer that broke off halfway stays, with its question. One line says why an answer isn't whole (stopped, cut off at the limit of a step, an error) or that none came, also after a reload.
- Texts that the chat of staff also has are new ones here, so an Indonesian store sees no change.
- Routes come from the panel. Two places have fixed names of the default panel today (`ConversationController.php:58`, `src/Attachments/Attachment.php:77`).
- All text goes through translation. The Indonesian texts are in `lang/id.json`.

| English | Indonesian |
|---|---|
| What would you like to know? | Apa yang ingin Anda ketahui? |
| This chat can only see: Acme, Shop | Chat ini hanya bisa melihat: Acme, Shop |
| Need something else? Start a new chat. | Perlu yang lain? Mulai chat baru. |
| Rename this site? | Ganti nama situs ini? |
| Nothing has changed yet. | Belum ada yang berubah. |
| Confirm change · Cancel | Konfirmasi · Batal |
| Old value · New value | Semula · Menjadi |
| Read all of it | Baca lengkap |
| Done. Your change is saved. | Berhasil disimpan. |
| Cancelled. Nothing has changed. | Dibatalkan. Tidak ada yang berubah. |
| This was changed in the meantime. Ask again. | Datanya baru saja berubah. Coba minta lagi. |
| This took too long to confirm. Ask again if you still want it. | Batas waktu konfirmasi sudah lewat. Minta lagi jika masih perlu. |
| We can't tell whether this was saved. Look it up before you ask again. | Kami tidak bisa memastikan perubahan ini tersimpan. Cek dulu sebelum meminta lagi. |
| The connection was lost. Checking whether this was saved… | Koneksi terputus. Mengecek apakah perubahan tersimpan… |
| That did not arrive. | Permintaan belum terkirim. |
| There are not enough AI credits left this month. New ones come on 1 January. | Kredit AI bulan ini tidak cukup lagi. Kredit baru tersedia 1 Januari. |
| This answer needs more AI credits than the plan of this workspace has in a month. | Jawaban ini butuh lebih banyak kredit AI daripada jatah sebulan di paket workspace ini. |
| Your answers in other chats are still being written. Wait until one is done. | Jawaban di chat Anda yang lain masih ditulis. Tunggu sampai salah satunya selesai. |
| Others on the plan of this workspace are getting answers right now. Try again in a minute. | Pengguna lain di paket workspace ini sedang menerima jawaban. Coba lagi sebentar lagi. |
| It is busy right now. Try again in a minute. | Asisten sedang ramai dipakai. Coba lagi sebentar lagi. |
| This took longer than expected, so the answer ends here. Ask again. | Prosesnya lebih lama dari biasanya, jadi jawaban dihentikan di sini. Coba tanyakan lagi. |
| 120 of 500 credits used | 120 dari 500 kredit terpakai |
| You are offline. What you write stays here until you send it. | Koneksi internet terputus. Tulisan Anda tetap tersimpan di sini. |
| The assistant is off in this workspace. Ask the owner. | Asisten nonaktif di workspace ini. Hubungi pemiliknya. |
| The assistant is off for now. You can still read your chats. | Asisten sedang nonaktif. Chat lama tetap bisa dibaca. |
| Your messages and the data needed to answer go to :companies. Don't share passwords. | Pesan Anda dan data untuk menjawabnya dikirim ke :companies. Jangan bagikan kata sandi. |
| The assistant looks things up for you. It changes nothing until you confirm it. Only you can read this chat. | Asisten mencarikan informasi untuk Anda. Perubahan baru disimpan setelah Anda konfirmasi. Hanya Anda yang bisa membaca chat ini. |
| Answers can be wrong. Check what matters. | Jawaban AI bisa keliru. Cek lagi hal yang penting. |
| Let members use the assistant | Izinkan anggota memakai asisten |

"Only you can read this chat" is about the app. The privacy page says that whoever runs the database could.

## 13. What exists, what is missing, the smallest change
| Need | Exists | Missing | Smallest change |
|---|---|---|---|
| Rights at each call | `saas:src/CustomerTool.php:84` | – | – |
| One workspace, chosen things | `Saas::only()`, saas 0.4.2 | – | – |
| Tools that go around it | start check, `Isolation::panel()` | same person in two workspaces | Guard and `AssistantIsolation::check()` (both built) |
| Yes or no in a plan | `saas:src/Saas.php:80` | – | – |
| Monthly amount | `Saas::amount()`, saas 0.4.3 | – | – |
| Limits | `src/Limits/UsageLimiter.php:20` | per owner, exact | `CreditLedger` (built). The old one stays for staff |
| Chat and streaming | `ChatController.php`, `src/Agent/FailoverStream.php` | parts without a store | `AnswerController` (built). Shares the stream and the models |
| Instructions | `src/Agent/Instructions.php:11` (store) | for customers | `CustomerAgent` (built), short |
| Settings page | `admin:src/Panel.php:809`, `:855` | – | Use it |
| Confirmation | `src/Tools/ConfirmationGate.php` (staff) | workspace, conversation, one run | `Cards` and `DescribesChange` (built) |
| Clean up at anonymizing and deleting | event `Anonymized` of Sunrice Account, the `deleted` event of the user model | listeners | Two listeners |
| Start without a store | – | CMS and Commerce are required | `composer.json`, a clear error |
| Indonesian | – | language file | `lang/id.json` |

## 14. Not in the first version
Files, undo, voice, chats shared in a workspace, staff reading a chat with consent, buying extra credits, own keys of customers, scheduled tasks, several workspaces in one chat.

## 15. Not proven
- `DescribesChange` was tried with the three tools of the example app, not with those of a real one. `AssistantIsolation::check()` finds a card that leaves out a text or a record, and not one that leaves out a number or a yes or no.
- Changes were tried on MariaDB and SQLite, not on MySQL.
- The hold is tried inside whole answers of `laravel/ai` with a made-up provider, also with many at once, and with a real server and a browser that goes away. PHP-FPM behind nginx wasn't tried.
- How far the estimate of tokens is off, for Indonesian too, is not measured. That needs a real provider.
- Nothing was sent to a real provider.
