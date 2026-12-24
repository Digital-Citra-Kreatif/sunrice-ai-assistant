<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

use Laravel\Mcp\Request;

/**
 * For a tool of the customer panel that changes something. Without this the
 * assistant doesn't offer it, as nobody could see what they confirm:
 *
 *     public function describe(Request $request): Change
 *     {
 *         $site = $this->find($request->get('id'));
 *         $values = $request->validate(self::RULES);
 *
 *         return Change::of(__('Rename this site?'), $site)->value(__('Name'), $site->name, $values['name']);
 *     }
 *
 * It says everything that run() would do with the same arguments, refuses
 * what run() would refuse, and changes nothing. It is asked twice: for the
 * card, and again when the person confirms. Is anything different then, the
 * tool doesn't run.
 *
 * @api
 */
interface DescribesChange
{
    public function describe(Request $request): Change;
}
