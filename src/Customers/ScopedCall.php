<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Mcp\Request;
use LogicException;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\Tables\ActionFailed;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\Changes\DescribesChange;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\Saas\CustomerPanelProvider;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\EntityAbility;
use Throwable;

/**
 * The only way from the assistant of customers to a tool. What a call reaches
 * is what the person may do now, in the workspace of the conversation, and of
 * the things chosen for it. None of that comes from the model or the browser:
 * it is read again here, for every call.
 */
final class ScopedCall
{
    private const PLATFORM = ['Sunrice\\Saas\\', 'Sunrice\\Account\\', 'Sunrice\\Admin\\', 'Sunrice\\AiAssistant\\', 'Laravel\\Ai\\', 'Spatie\\Permission\\', 'Illuminate\\Notifications\\'];

    /** What the tables of our packages begin with. */
    private const PREFIXES = ['saas_', 'sunrice_', 'ai_customer_', 'ai_assistant_'];

    /** Those of sunrice/account, as an app can well have an "account_entries" of its own, and those of Laravel that no config names. */
    private const TABLES = ['account_profiles', 'account_social_accounts', 'account_login_codes', 'notifications', 'personal_access_tokens'];

    public function __construct(private readonly EightQuestions $questions) {}

    /**
     * @param  string  $conversation  its id
     * @param  array<string, mixed>  $arguments  as the model gave them
     * @param  bool  $confirmed  whether the person confirmed exactly this. Without it only tools run that read
     *
     * @throws Refused when the assistant may not be used here now
     */
    public function run(string $conversation, string $tool, array $arguments, bool $confirmed = false): BridgeResult
    {
        [$scope, $instance] = $this->ask($conversation, $tool);
        if ($instance === null) {
            return BridgeResult::failed("There is no tool \"{$tool}\".");
        }
        if (! $confirmed && ! $instance->isReadOnly()) {
            return BridgeResult::failed('This changes something, so the person has to confirm it first.');
        }

        return $this->within($scope, $instance, fn (): BridgeResult => BridgeResult::of(
            app(ActivityLog::class)->withSource('ai', McpBridge::VIA, fn () => $instance->handle(new Request($arguments))),
        ));
    }

    /**
     * What a tool would change with these arguments, by its own word. Nothing
     * runs, and what it might write is undone.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws Refused when the assistant may not be used here now
     */
    public function describe(string $conversation, string $tool, array $arguments): Change|BridgeResult
    {
        [$scope, $instance] = $this->ask($conversation, $tool);
        if (! $instance instanceof DescribesChange || $instance->isReadOnly()) {
            return BridgeResult::failed("There is no tool \"{$tool}\" that changes something.");
        }
        $known = array_keys((new ObjectType($instance->schema(new JsonSchemaTypeFactory)))->toArray()['properties'] ?? []);
        $unknown = array_diff(array_keys($arguments), $known);
        if ($unknown !== []) { // The tool could use one that its description leaves out.
            return BridgeResult::failed('It takes only: '.implode(', ', $known).'.');
        }

        return $this->within($scope, $instance, function () use ($instance, $arguments): Change|BridgeResult {
            $resource = $instance::resource();
            $connection = (new ($resource::model()))->getConnection();
            $connection->beginTransaction();
            $level = $connection->transactionLevel();
            $mark = 'describe_'.Str::lower(Str::random(16));
            $connection->getPdo()->exec($connection->getQueryGrammar()->compileSavepoint($mark));
            try {
                $change = $instance->describe(new Request($arguments));
            } catch (ModelNotFoundException) {
                return BridgeResult::failed(__('Not found.'));
            } catch (AuthorizationException) {
                return BridgeResult::failed(__('You may not do this.'));
            } catch (ValidationException $e) {
                return BridgeResult::failed(implode(' ', array_filter($e->validator->errors()->all(), is_string(...))));
            } catch (ActionFailed $e) {
                return BridgeResult::failed($e->getMessage());
            } finally {
                self::undo($connection, $level, $mark, $instance);
            }
            $record = $change->record;
            if ($record !== null && (! $record instanceof ($resource::model()) || ! $record->exists)) {
                throw new LogicException("The tool {$instance->name()} describes a change of something that isn't of its resource.");
            }
            if (! self::isWithCards($record ?? new ($resource::model()))) {
                throw new LogicException("The tool {$instance->name()} describes a change on another database connection than the cards.");
            }
            $user = Auth::user();

            return $user instanceof Authorizable && $resource::can($user, $instance::ability()->value, $record) ? $change : BridgeResult::failed(__('You may not do this.'));
        });
    }

    /** What a tool works with, to lock one before anything is read. */
    public static function modelOf(string $tool): ?Model
    {
        $instance = self::tools()[$tool] ?? null;

        return $instance === null ? null : new ($instance::resource()::model());
    }

    /**
     * Undoes what a tool wrote while it described. The mark is a savepoint
     * with a name that nobody knows. It is gone when the tool ended the
     * transaction, also when it began another one since. Then what it wrote
     * is saved, and its description counts for nothing.
     */
    private static function undo(Connection $connection, int $level, string $mark, CustomerTool $tool): void
    {
        $isThere = self::rollBackTo($connection, $mark);
        $isIntact = $isThere && $connection->transactionLevel() === $level;
        if (! $isThere && ($level === 1 || ! self::rollBackTo($connection, "trans{$level}"))) {
            // Nothing is left of the ones around it either. Whatever is open now is the tool's.
            try {
                $pdo = $connection->getPdo();
                $pdo->inTransaction() && $pdo->rollBack();
                $connection->setPdo($pdo); // Laravel counts from here again.
            } catch (Throwable) {
                $connection->disconnect();
            }
        }
        while ($connection->transactionLevel() < $level) { // For whoever began the ones around it, to end them.
            $connection->beginTransaction();
        }
        $connection->rollBack($level - 1);
        $isIntact || throw new LogicException("The tool {$tool->name()} ended the transaction in which it describes its change, so what it wrote can't be undone. Leave out commit() and changes of tables.");
    }

    private static function rollBackTo(Connection $connection, string $savepoint): bool
    {
        try {
            return $connection->getPdo()->exec($connection->getQueryGrammar()->compileSavepointRollBack($savepoint)) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** Whether the assistant gets it. */
    public static function isOffered(CustomerTool $tool): bool
    {
        return self::whyNot($tool) === null;
    }

    /** Why the assistant doesn't get it, for the developer of the app. Null when it does. */
    public static function whyNot(CustomerTool $tool): ?string
    {
        $model = new ($tool::resource()::model());

        return match (true) {
            self::isOfThePlatform($model) => 'it is about accounts, members, plans, invoices, chats or the log, which never go to an AI company',
            $tool->isReadOnly() => null,
            ! $tool instanceof DescribesChange => 'it changes something and can\'t say what: let it implement '.DescribesChange::class,
            ! in_array($tool::ability(), [EntityAbility::Create, EntityAbility::Update, EntityAbility::Delete], true) => 'it does more than create, update or trash',
            ! self::isWithCards($model) => 'its model is on another database connection than the cards, so a change and its card can\'t be saved together',
            default => null,
        };
    }

    /**
     * Whoever can sign in, and what the packages below an app keep of people,
     * money, chats and the log, also when the app extends their model or has
     * one of its own on their table. What an app or another package has for
     * its customers isn't.
     */
    private static function isOfThePlatform(Model $model): bool
    {
        if ($model instanceof Authenticatable || array_any([$model::class, ...class_parents($model)], fn (string $class): bool => Str::startsWith($class, self::PLATFORM))) {
            return true;
        }
        $table = self::tableOf($model); // Once: getTable() is code of the app.

        return Str::startsWith($table, self::PREFIXES) || in_array($table, [
            self::tableOf(new (app(Panel::class)->getUserModel())), self::tableOf(new LaravelConversation), self::tableOf(new ConversationMessage), ...self::TABLES,
            ...array_values((array) config('permission.table_names')), config('session.table'), ...array_column((array) config('auth.passwords'), 'table'),
        ], true);
    }

    /** Its bare name, however it is written: without a schema, an alias, quotes or capitals. */
    private static function tableOf(Model $model): string
    {
        return trim(Str::afterLast(Str::before(Str::lower(trim($model->getTable())).' ', ' '), '.'), '"`[]');
    }

    /** Only what is on the connection of the cards is saved together with them. */
    private static function isWithCards(Model $model): bool
    {
        return ($model->getConnectionName() ?? DB::getDefaultConnection()) === ((new Card)->getConnectionName() ?? DB::getDefaultConnection());
    }

    /**
     * @return array{Conversation, CustomerTool|null}
     *
     * @throws Refused
     */
    private function ask(string $conversation, string $tool): array
    {
        $scope = Conversation::query()->find($conversation);
        if ($scope === null || app(Panel::class)->getId() !== CustomerPanelProvider::ID) {
            throw new Refused(Refusal::NotFound);
        }
        $why = $this->questions->ask(Auth::user(), $scope);
        $why === null || throw new Refused($why);

        return [$scope, self::tools()[$tool] ?? null];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T|BridgeResult
     */
    private function within(Conversation $scope, CustomerTool $tool, Closure $do): mixed
    {
        try {
            return Saas::only($scope->workspace_id, $scope->things, fn (): mixed => ScopeGuard::during($scope, $do));
        } catch (Throwable $e) {
            // Its class and place, never its message: that can have text of a customer in it.
            Log::error("The tool {$tool->name()} of the assistant for customers was stopped: ".$e::class.' at '.basename($e->getFile()).':'.$e->getLine());

            return BridgeResult::failed(__('That did not work.'));
        }
    }

    /**
     * The tools of the customer panel, without those the app left out
     * and those that aren't offered.
     *
     * @return array<string, CustomerTool> by name, new ones for each call: a tool keeps what it found
     */
    public static function tools(): array
    {
        $panel = app(Panel::class);
        $plugin = $panel->hasPlugin(CustomerAssistantPlugin::ID) ? $panel->getPlugin(CustomerAssistantPlugin::ID) : null;
        if (! $plugin instanceof CustomerAssistantPlugin) {
            return [];
        }
        $tools = [];
        foreach ($panel->getTools() as $class) {
            $tool = app($class);
            if ($tool instanceof CustomerTool && ! in_array($tool->name(), $plugin->left(), true) && self::isOffered($tool)) {
                $tools[$tool->name()] = $tool;
            }
        }

        return $tools;
    }
}
