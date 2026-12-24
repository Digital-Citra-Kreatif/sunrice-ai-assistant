<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Testing;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Panels;
use Sunrice\Admin\Settings\SettingsStore;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\ScopedCall;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\Saas\CustomerPanelProvider;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Limits\Allowance;
use Sunrice\Saas\Workspaces\Workspace;
use Sunrice\Saas\Workspaces\Workspaces;

/**
 * Proves that no tool of the assistant for customers tells or changes
 * anything of another workspace of the same person, which Isolation::panel()
 * of sunrice/saas doesn't try. In a test of the app:
 *
 *     AssistantIsolation::check(['sites' => fn (Workspace $workspace, string $name) => Site::query()->forceCreate([...])]);
 *
 * An owner and a member of two workspaces talk in the first. Each argument of
 * each tool gets an id, a name and the workspace of the second one, and has to
 * be answered as for one that never was. Then the second gets more, and what
 * reads has to answer the same as before: so a count is found too.
 *
 * One that changes something also has to say on its card what it does: the
 * text it is given, the record it changes and no other, and nothing that it
 * refuses once somebody confirms it.
 *
 * It fills `workspace_id`, whole numbers (an id), texts (a name, or an id in
 * `id` and `*_id`), lists of those, and yes or no. A tool that takes anything
 * else, or an id of another type than its own, says what it gets:
 *
 *     arguments: ['move_page' => fn (Closure $id, string $name, int $workspace) => ['page' => $id('pages'), 'to' => $id('folders')]]
 *
 * It can't see how long an answer takes, what a tool starts that runs later,
 * and what it does for a value that nothing here thinks of.
 *
 * @api
 */
final class AssistantIsolation
{
    /** @var array<string, array{workspace: int, name: string, ids: array<string, int|string>}> what an argument is of: ours, theirs, gone, and another one of ours */
    private array $of = [];

    /** @var list<string> */
    private array $problems = [];

    /**
     * @param  array<string, Closure(Workspace, string): Model>  $make
     * @param  array<string, Closure(Closure(string): (int|string), string, int): array<string, mixed>>  $arguments
     */
    private function __construct(private readonly array $make, private readonly array $arguments) {}

    /**
     * @param  array<string, Closure(Workspace, string): Model>  $make  for each entity type, a saved one in this workspace with this name in it
     * @param  array<string, Closure(Closure(string): (int|string), string, int): array<string, mixed>>  $arguments  by the name of a tool, what is valid for it
     */
    public static function check(array $make, array $arguments = []): void
    {
        Assert::assertTrue(AiCustomers::exist(), 'The assistant for customers is tested in multi-tenant, with sunrice/saas.');
        Assert::assertSame([], array_values(array_diff(array_keys(Saas::entities()), array_keys($make))), 'These entity types have nothing that makes one.');

        $config = config('ai-assistant');
        $clock = Date::getTestNow();
        $notifications = Notification::getFacadeRoot();
        Date::setTestNow($clock ?? Date::now()); // An answer with the time in it is the same when it is asked again.
        Notification::fake();
        DB::beginTransaction();
        try {
            $check = new self($make, $arguments);
            Panels::run(CustomerPanelProvider::ID, $check->run(...));
        } finally {
            DB::rollBack();
            Notification::swap($notifications);
            Date::setTestNow($clock);
            config(['ai-assistant' => $config]);
            app(SettingsStore::class)->forget();
            CustomerSettings::refresh();
        }
        Assert::assertSame([], $check->problems, "Tools of the assistant for customers reach another workspace, or were not tried:\n- ".implode("\n- ", $check->problems));
    }

    private function run(): void
    {
        $this->turnOn();
        [$owner, $member] = [$this->person('owner'), $this->person('member')];
        $workspaces = app(Workspaces::class);
        [$ours, $theirs, $gone] = array_map(fn (string $name): Workspace => $workspaces->create($owner, "{$name}-".Str::lower(Str::random(12))), ['ours', 'theirs', 'gone']);
        foreach ([$ours, $theirs] as $workspace) {
            $invitation = $workspaces->invite($owner, $workspace, (string) $member->getAttribute('email'));
            $workspaces->accept($member, (string) $invitation->plainToken);
            WorkspaceSwitch::set($owner, $workspace->id, true, true);
        }
        $this->of = ['ours' => $this->side($ours, 'ours'), 'other' => $this->side($ours, 'other'), 'theirs' => $this->side($theirs, 'theirs'), 'gone' => $this->side($gone, 'gone')];
        foreach ($this->make as $type => $make) {
            DB::table((new (Saas::entities()[$type]->model))->getTable())->where('workspace_id', $gone->id)->delete();
        }
        DB::table('saas_workspaces')->where('id', $gone->id)->delete();

        $guard = app(Panel::class)->getGuard();
        [$default, $before] = [Auth::getDefaultDriver(), Auth::guard($guard)->user()];
        Auth::shouldUse($guard);
        try {
            $answered = [];
            $plans = $this->plans();
            foreach (['the owner' => $owner, 'a member' => $member] as $who => $person) {
                Auth::guard($guard)->setUser($person);
                foreach (['a workspace' => null, 'one chosen thing' => array_map(fn (int|string $id): array => [$id], $this->of['ours']['ids'])] as $where => $things) {
                    $chat = Conversation::query()->create(['id' => (string) Str::uuid7(), 'user_id' => $person->getAuthIdentifier(), 'workspace_id' => $ours->id, 'things' => $things]);
                    foreach ($plans as $name => $plan) {
                        $answered[$name] = $this->tool($chat, $plan, "{$name}, for {$who} in a chat about {$where}") || ($answered[$name] ?? false);
                    }
                }
            }
            foreach (array_keys(array_filter($answered, fn (bool $did): bool => ! $did)) as $name) {
                $this->problems[] = "{$name}: it never did what it is for, and that proves nothing. Give it what is valid in \"arguments\".";
            }
        } finally {
            $before === null ? Auth::forgetGuards() : Auth::guard($guard)->setUser($before);
            Auth::shouldUse($default);
        }
    }

    /**
     * @param  array{tool: CustomerTool, fill: Closure(array<string, string>): array<string, mixed>, parts: list<string>}  $plan
     * @return bool whether it did what it is for, with what is ours
     */
    private function tool(Conversation $chat, array $plan, string $called): bool
    {
        ['tool' => $tool, 'fill' => $fill, 'parts' => $parts] = $plan;
        $reads = $tool->isReadOnly();
        $theirs = $this->of['theirs']['name'];
        $ours = $this->ask($chat, $tool, $fill([]), $called);
        if (str_contains($this->text($ours), $theirs)) {
            $this->problems[] = "{$called}: it shows something of another workspace.";
        }
        foreach ($parts as $part) {
            foreach (['theirs' => 'another workspace', ...$chat->things === null ? [] : ['other' => 'the workspace that wasn\'t chosen']] as $side => $from) {
                if ($side === 'other' && ! str_starts_with($part, 'an id of ')) {
                    continue; // The name and the workspace of what is ours.
                }
                [$one, $never] = array_map(fn (string $of): BridgeResult => $this->ask($chat, $tool, $fill([$part => $of]), $called), [$side, 'gone']);
                // What it was given may be said back, so either way will do.
                if ($this->text($one, $reads) !== $this->text($never, $reads) && $this->masked($one, $side, $reads) !== $this->masked($never, 'gone', $reads)) {
                    $this->problems[] = "{$called}: for {$part} of {$from} it doesn't answer as for one that never was.";
                }
            }
        }
        $reads || $this->card($chat, $plan, $called, $ours->ok);
        if ($reads) {
            DB::beginTransaction();
            foreach ($this->make as $make) {
                $make(Workspace::query()->findOrFail($this->of['theirs']['workspace']), "{$theirs}-more");
            }
            if ($this->text($this->ask($chat, $tool, $fill([]), $called)) !== $this->text($ours)) {
                $this->problems[] = "{$called}: its answer changes when another workspace gets more.";
            }
            DB::rollBack();
        }

        return $ours->ok;
    }

    /**
     * What the person would read before they confirm: it has to be what runs.
     *
     * @param  array{tool: CustomerTool, fill: Closure(array<string, string>): array<string, mixed>, parts: list<string>}  $plan
     */
    private function card(Conversation $chat, array $plan, string $called, bool $runs): void
    {
        ['tool' => $tool, 'fill' => $fill, 'parts' => $parts] = $plan;
        $describe = fn (array $sides): Change|BridgeResult => app(ScopedCall::class)->describe($chat->id, $tool->name(), $fill($sides));
        $change = $describe([]);
        if (($change instanceof Change) !== $runs) {
            $this->problems[] = "{$called}: ".($runs ? 'it can\'t say what it changes, though it does it: '.($change->error ?? '') : 'its card offers what it refuses once somebody confirms it.');
        }
        foreach (array_filter($parts, fn (string $part): bool => str_starts_with($part, 'an id of ')) as $part) {
            $never = $describe([$part => 'gone']);
            foreach (['theirs', ...$chat->things === null ? [] : ['other']] as $side) {
                if ($never instanceof Change || $describe([$part => $side]) != $never) {
                    $this->problems[] = "{$called}: its card for {$part} from outside isn't refused as one that never was.";
                }
            }
        }
        if (! $change instanceof Change) {
            return;
        }
        $name = $this->of['gone']['name'];
        $named = $describe(['a name' => 'gone']);
        if (str_contains((string) json_encode($fill(['a name' => 'gone'])), $name) && ! ($named instanceof Change && array_any($named->values, fn (array $value): bool => str_contains((string) $value['new'], $name)))) {
            $this->problems[] = "{$called}: its card leaves out a text that it is given.";
        }
        if (str_contains((string) json_encode([$change->question, $change->values]), $this->of['theirs']['name'])) {
            $this->problems[] = "{$called}: its card shows something of another workspace.";
        }
        DB::beginTransaction();
        $before = $this->rows('ours');
        app(ScopedCall::class)->run($chat->id, $tool->name(), $fill(['a name' => 'gone']), confirmed: true);
        $after = $this->rows('ours');
        DB::rollBack();
        $changed = array_filter(array_keys($before + $after), fn (string $key): bool => ($before[$key] ?? null) !== ($after[$key] ?? null));
        // One record: the one on the card, or the new one that it is about.
        $table = (new ($tool::resource()::model()))->getTable();
        $its = fn (string $key): bool => $change->record === null ? ! isset($before[$key]) && str_starts_with($key, "{$table} ") : $key === "{$table} {$change->record->getKey()}";
        if (count($changed) > 1 || ! array_all($changed, $its)) {
            $this->problems[] = "{$called}: it changes or adds more than the record on its card.";
        }
    }

    /**
     * One call, of which nothing stays.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function ask(Conversation $chat, CustomerTool $tool, array $arguments, string $called): BridgeResult
    {
        DB::beginTransaction();
        $before = $this->rows('theirs');
        $answer = app(ScopedCall::class)->run($chat->id, $tool->name(), $arguments, confirmed: true);
        if ($this->rows('theirs') !== $before) {
            $this->problems[] = "{$called}: it changes another workspace.";
        }
        DB::rollBack();
        if (! $answer->ok && $answer->error === __('That did not work.')) {
            $this->problems[] = "{$called}: it broke, or was stopped as it loaded something from outside the chat. The log says where.";
        }

        return $answer;
    }

    /** @return array<string, array<string, mixed>> all rows of a workspace, by table and id */
    private function rows(string $side): array
    {
        $rows = [];
        foreach (array_keys($this->make) as $type) {
            $model = new (Saas::entities()[$type]->model);
            foreach (DB::table($model->getTable())->where('workspace_id', $this->of[$side]['workspace'])->orderBy($model->getKeyName())->get() as $row) {
                $rows["{$model->getTable()} {$row->{$model->getKeyName()}}"] = (array) $row;
            }
        }

        return $rows;
    }

    /** What it says, without what it was given. */
    private function masked(BridgeResult $answer, string $of, bool $reads): string
    {
        $side = $this->of[$of];
        $given = implode('|', array_map(fn (int|string $value): string => preg_quote((string) $value, '/'), [$side['name'], $side['workspace'], ...$side['ids']]));

        return (string) preg_replace('/(?<![\w-])(?:'.$given.')(?![\w-])/', '*', $this->text($answer, $reads));
    }

    /** What is made has a number of its own, another one each time. */
    private function text(BridgeResult $answer, bool $reads = true): string
    {
        $text = (string) json_encode([$answer->ok, $answer->data, $answer->error], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $reads ? $text : (string) preg_replace('/(?<![\w-])\d+(?![\w-])/', '#', $text);
    }

    /**
     * How to fill the arguments of each tool, and what of them can be of somebody else.
     *
     * @return array<string, array{tool: CustomerTool, fill: Closure(array<string, string>): array<string, mixed>, parts: list<string>}>
     */
    private function plans(): array
    {
        $plans = [];
        foreach (ScopedCall::tools() as $name => $tool) {
            $given = $this->arguments[$name] ?? $this->guess($name, $tool);
            if ($given === null) {
                continue;
            }
            // Which it asks for is seen by filling them once.
            $parts = [];
            $of = function (array $sides) use ($given, &$parts): array {
                $id = function (string $type) use ($sides, &$parts): int|string {
                    $parts["an id of {$type}"] = true;

                    return $this->of[$sides["an id of {$type}"] ?? 'ours']['ids'][$type];
                };

                return $given($id, $this->of[$sides['a name'] ?? 'ours']['name'], $this->of[$sides['a workspace'] ?? 'ours']['workspace']);
            };
            $of([]);
            $plans[$name] = ['tool' => $tool, 'fill' => $of, 'parts' => [...array_keys($parts), 'a name', 'a workspace']];
        }

        return $plans;
    }

    /** @return (Closure(Closure(string): (int|string), string, int): array<string, mixed>)|null null when it takes something that only the app knows */
    private function guess(string $name, CustomerTool $tool): ?Closure
    {
        $type = array_find_key(Saas::entities(), fn ($entity): bool => $entity->model === $tool::resource()::model());
        $schema = (new ObjectType($tool->schema(new JsonSchemaTypeFactory)))->toArray()['properties'] ?? [];
        $kinds = array_map(fn (string $key, array $of): ?string => $this->kind($key, $of, $type), array_keys($schema), $schema);
        $kinds = array_combine(array_keys($schema), $kinds);
        $unknown = array_keys($kinds, null, true);
        if ($unknown !== []) {
            $this->problems[] = "{$name}: say in \"arguments\" what it gets for ".implode(', ', $unknown).'.';

            return null;
        }

        return fn (Closure $id, string $text, int $workspace): array => array_map(fn (?string $kind): mixed => match ($kind) {
            'workspace' => $workspace,
            'id' => $id((string) $type),
            'text id' => (string) $id((string) $type),
            'ids' => [$id((string) $type)],
            'names' => [$text],
            'yes' => true,
            default => $text,
        }, $kinds);
    }

    /** @param  array<string, mixed>  $of  as JSON schema */
    private function kind(string $key, array $of, ?string $type): ?string
    {
        $isId = $key === 'id' || str_ends_with($key, '_id');

        return match (true) {
            isset($of['enum']) => null,
            $key === 'workspace_id' => 'workspace',
            $of['type'] === 'boolean' => 'yes',
            $of['type'] === 'integer' && $type !== null && $isId => 'id',
            $of['type'] === 'string' && $isId => $type === null ? null : 'text id',
            $of['type'] === 'string' => 'name',
            $of['type'] === 'array' && ($of['items']['type'] ?? null) === 'integer' && $type !== null => 'ids',
            $of['type'] === 'array' && ($of['items']['type'] ?? null) === 'string' => 'names',
            default => null,
        };
    }

    /** @return array{workspace: int, name: string, ids: array<string, int|string>} */
    private function side(Workspace $workspace, string $called): array
    {
        $name = "{$called}-".Str::lower(Str::random(12));

        return ['workspace' => $workspace->id, 'name' => $name, 'ids' => array_map(fn (Closure $make): int|string => $make($workspace, $name)->getKey(), $this->make)];
    }

    /** The eight questions answered with yes, whatever the app is set to. Nothing asks a provider. */
    private function turnOn(): void
    {
        config([
            'ai-assistant.enabled' => true,
            'ai-assistant.providers.isolation' => ['driver' => 'ollama'],
            'ai-assistant.tiers' => ['isolation' => ['label' => 'Isolation', 'provider' => 'isolation', 'model' => 'none']],
        ]);
        app(CustomerSettings::class)->fill(['enabled' => true, 'tier' => 'isolation', 'ceiling' => 1])->save();
        CustomerSettings::refresh();
    }

    private function person(string $name): Model&Authenticatable
    {
        $user = app(Panel::class)->getUserModel()::query()->forceCreate([
            'name' => $name, 'email' => "{$name}-".Str::lower(Str::random(12)).'@example.com', 'password' => Str::random(40), 'email_verified_at' => now(),
        ]);
        Assert::assertInstanceOf(Authenticatable::class, $user);
        DB::table('saas_overrides')->insert(array_map(fn (string $key): array => ['user_id' => $user->getKey(), 'key' => $key, 'value' => $key === AiCustomers::FEATURE ? 1 : null, 'reason' => 'Isolation test'],
            [...Allowance::limits(), AiCustomers::FEATURE]));

        return $user;
    }
}
