<?php

declare(strict_types=1);

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\ObjectSchema;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\AiAssistant\Tools\Write\UpdateProduct;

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
    foreach (app(ToolRegistry::class)->all() as $name => $class) {
        $schema = (new ObjectSchema(app($class)->schema(new JsonSchemaTypeFactory)))->toSchema();
        foreach ($schema['properties'] ?? [] as $parameter => $definition) {
            expect(closedEmptyObject($definition))->toBeFalse("{$name}.{$parameter} is a free-form object the model can't fill");
        }
    }
});

it('sends field maps as JSON text and keeps them required where they were', function () {
    $schema = (new ObjectSchema(app(UpdateProduct::class)->schema(new JsonSchemaTypeFactory)))->toSchema();

    expect($schema['properties']['data']['type'])->toBe('string')
        ->and($schema['properties']['data']['description'])->toContain('JSON text')
        ->and($schema['required'])->toContain('id')
        ->and(app(UpdateProduct::class)->jsonParameters())->toContain('data');
});

it('changes a product from a JSON-text field map, and refuses text that isn\'t JSON', function () {
    superAdmin();
    $product = product('Sofa Senja', 4500000);

    $result = runTool(UpdateProduct::class, ['id' => $product->entry_id, 'data' => '{"excerpt": "Washable linen covers."}']);
    expect($result['changed'])->toBeTrue()->and($product->fresh()->data['excerpt'] ?? null)->toBe('Washable linen covers.');

    expect(runTool(UpdateProduct::class, ['id' => $product->entry_id, 'data' => 'excerpt = nice'])['error'])->toContain('must be JSON text');
});

it('stops a tool called over and over with the same input in one reply', function () {
    superAdmin();
    $product = product('Sofa Loop', 4500000);
    $call = fn () => runTool(UpdateProduct::class, ['id' => $product->entry_id, 'data' => '{}']);

    foreach (range(1, AssistantTool::MAX_SAME_CALLS) as $ignored) {
        expect($call()['note'])->toContain('Nothing changed');
    }
    expect($call()['error'])->toContain('Stop repeating it');
});
