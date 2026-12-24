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
 * what run() would refuse, and changes nothing. It is asked as often as the
 * model likes, before anybody has confirmed anything, and once more when the
 * person confirms: is anything different then, the tool doesn't run. So it
 * sends no mail, queues no job and calls no server. What it writes on the
 * connection of its model is undone, and nothing else is.
 *
 * @api
 */
interface DescribesChange
{
    public function describe(Request $request): Change;
}
