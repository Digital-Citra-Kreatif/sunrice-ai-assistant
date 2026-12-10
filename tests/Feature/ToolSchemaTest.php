<?php

declare(strict_types=1);

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\ObjectSchema;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\McpTool;
use Sunrice\AiAssistant\Tools\ToolRegistry;

/** Whether a JSON schema still has an object nothing can be put in (no properties, closed). */
function closedEmptyObject(array $node): bool
{
    if (($node['type'] ?? null) === 'object' && empty($node['properties']) && ($node['additionalProperties'] ?? null) === false) {
        return true;
    }
    foreach ([...array_values($node['properties'] ?? []), $node['items'] ?? null, ...array_values($node['anyOf'] ?? [])] as $child) {
        if (is_array($child) && closedEmptyObject($child)) {
            return true;
        }
    }

    return false;
}

it('sends no object a model could only leave empty, as laravel/ai closes every object', function () {
    foreach (app(ToolRegistry::class)->all() as $name => $tool) {
        $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();
        foreach ($schema['properties'] ?? [] as $parameter => $definition) {
            expect(closedEmptyObject($definition))->toBeFalse("{$name}.{$parameter} is a free-form object the model can't fill");
        }
    }
});

it('sends field maps as JSON text and keeps them required where they were', function () {
    $tool = app(ToolRegistry::class)->all()['cms_save_entry'];
    $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();

    expect($schema['properties']['data']['type'])->toBe('string')
        ->and($schema['properties']['data']['description'])->toContain('JSON text')
        ->and($tool->jsonParameters())->toContain('data');
});

it('changes a product from a JSON-text field map, and refuses text that isn\'t JSON', function () {
    superAdmin();
    $product = product('Sofa Senja', 4500000);

    $result = useConfirmedTool('cms_save_entry', ['id' => $product->entry_id, 'data' => '{"excerpt": "Washable linen covers."}', 'publish' => true]);
    expect($result['changed'])->toBeTrue()->and($product->fresh()->data['excerpt'] ?? null)->toBe('Washable linen covers.');

    expect(useTool('cms_save_entry', ['id' => $product->entry_id, 'data' => 'excerpt = nice'])['error'])->toContain('must be JSON text');
});

it('stops a tool called over and over with the same input in one reply', function () {
    superAdmin();
    $product = product('Sofa Loop', 4500000);
    $call = fn () => useTool('cms_save_entry', ['id' => $product->entry_id, 'data' => '{}']);

    foreach (range(1, AssistantTool::MAX_SAME_CALLS) as $ignored) {
        expect($call()['changed'])->toBeFalse();
    }
    expect($call()['error'])->toContain('Stop repeating it');
});

it('compacts verbose MCP tool descriptions and parameter schemas to keep token burn low', function () {
    foreach (app(ToolRegistry::class)->all() as $name => $tool) {
        if ($tool instanceof McpTool) {
            expect(mb_strlen($tool->description()))->toBeLessThanOrEqual(141, "{$name} description should be compacted");
        }
        $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();
        foreach ($schema['properties'] ?? [] as $param => $def) {
            if (in_array($param, $tool->jsonParameters(), true)) {
                expect($def['description'] ?? '')->not->toContain('"description":');
            }
        }
    }
});
