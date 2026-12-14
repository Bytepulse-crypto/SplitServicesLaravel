<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Presenters;
use App\Support\RequestUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $email = $request->input('email');
        $password = $request->input('password');

        $normalized = is_string($email) ? strtolower(trim($email)) : '';
        if ($normalized === '' || ! is_string($password) || $password === '') {
            throw new ApiException('email and password are required', 400);
        }

        $user = User::query()->where('email', $normalized)->first();
        if (! $user || ! Hash::check($password, $user->password)) {
            throw new ApiException('Invalid email or password', 401);
        }

        if (! $user->is_active) {
            throw new ApiException('Account is deactivated. Contact admin.', 403);
        }

        $token = JWTAuth::fromUser($user);

        return ApiResponse::success([
            'appName' => (string) config('ac.name', 'Split Services'),
            'token' => $token,
            'tokenType' => 'Bearer',
            'expiresIn' => (string) config('ac.jwt_expires_in', '7d'),
            'user' => Presenters::loginUser($user),
        ], 'Login successful');
    }

    public function me(Request $request)
    {
        return ApiResponse::success([
            'appName' => (string) config('ac.name', 'Split Services'),
            'user' => Presenters::currentUser(RequestUser::get($request)),
        ], 'Current user');
    }
}
