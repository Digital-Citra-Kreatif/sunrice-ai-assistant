<?php

declare(strict_types=1);

namespace Workbench\App\Customers;

use Illuminate\Database\Eloquent\SoftDeletes;
use Workbench\App\Models\User;

/** The user model of an app that keeps deleted accounts in the trash. */
final class PutAway extends User
{
    use SoftDeletes;

    protected $table = 'users';
}
