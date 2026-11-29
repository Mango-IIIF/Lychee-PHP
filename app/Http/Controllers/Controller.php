<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Account\Account;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The logged-in user, on a route behind the `auth` middleware. The user always comes from the
     * session, never from the request body.
     */
    protected static function account(Request $request): Account
    {
        $account = $request->user();

        return $account instanceof Account ? $account : abort(401);
    }
}
