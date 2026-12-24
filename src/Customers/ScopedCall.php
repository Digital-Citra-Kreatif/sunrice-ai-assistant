<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use LogicException;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\Tables\ActionFailed;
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
                $connection->rollBack();
            }
            $record = $change->record;
            if ($record !== null && (! $record instanceof ($resource::model()) || ! $record->exists)) {
                throw new LogicException("The tool {$instance->name()} describes a change of something that isn't of its resource.");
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

    /** Whether the assistant gets it: it only reads, or it can say what it changes, and that isn't who has or pays for what. */
    public static function isOffered(CustomerTool $tool): bool
    {
        $model = $tool::resource()::model();

        return $tool->isReadOnly() || $tool instanceof DescribesChange
            && in_array($tool::ability(), [EntityAbility::Create, EntityAbility::Update, EntityAbility::Delete], true)
            && preg_match('/^\\\\?Sunrice\\\\(Saas|AiAssistant|Account)\\\\/', $model) !== 1 && ! is_a($model, app(Panel::class)->getUserModel(), true);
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
