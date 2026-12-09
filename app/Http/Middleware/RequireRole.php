<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Support\RequestUser;
use Closure;
use Illuminate\Http\Request;

class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        $user = RequestUser::get($request);

        if (! in_array($user->role, $roles, true)) {
            throw new ApiException('Insufficient permissions', 403);
        }

        return $next($request);
    }
}
