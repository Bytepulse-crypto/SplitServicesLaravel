<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Throwable;

class AuthenticateJwt
{
    public function handle(Request $request, Closure $next): mixed
    {
        $header = $request->header('Authorization');

        if (! is_string($header) || ! str_starts_with($header, 'Bearer ')) {
            throw new ApiException('Authentication required', 401);
        }

        $token = trim(substr($header, 7));
        if ($token === '') {
            throw new ApiException('Invalid or expired token', 401);
        }

        try {
            $payload = JWTAuth::setToken($token)->getPayload();
        } catch (Throwable) {
            throw new ApiException('Invalid or expired token', 401);
        }

        $user = User::query()->find($payload->get('sub'));
        if (! $user) {
            throw new ApiException('User not found', 401);
        }

        if (! $user->is_active) {
            throw new ApiException('Account is deactivated', 403);
        }

        $request->attributes->set('authUser', $user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
