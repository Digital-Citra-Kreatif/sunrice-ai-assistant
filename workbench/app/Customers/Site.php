<?php

declare(strict_types=1);

namespace Workbench\App\Customers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Sunrice\Saas\BelongsToWorkspace;

/** What customers keep in their workspaces, in the tests. */
class Site extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    protected $guarded = [];
}
