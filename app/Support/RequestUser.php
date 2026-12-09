<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Http\Request;

class RequestUser
{
    public static function get(Request $request): User
    {
        $user = $request->attributes->get('authUser');

        if (! $user instanceof User) {
            throw new ApiException('Authentication required', 401);
        }

        return $user;
    }
}
