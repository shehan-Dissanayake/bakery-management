<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountAccess
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && in_array($user->role, $roles, true), 403);
        abort_unless(AccountAccess::allows($user, $user->role), 403, 'This account no longer has access.');

        return $next($request);
    }
}
