<?php

namespace App\Http\Controllers;

use App\Support\ApiResponse;

class HealthController extends Controller
{
    public function show()
    {
        $started = defined('LARAVEL_START')
            ? LARAVEL_START
            : (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));

        return ApiResponse::success([
            'status' => 'ok',
            'service' => (string) config('ac.name', 'Split Services'),
            'timestamp' => now()->toISOString(),
            'uptime' => microtime(true) - $started,
        ], 'API is healthy');
    }
}
