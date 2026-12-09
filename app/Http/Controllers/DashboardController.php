<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Support\ApiResponse;

class DashboardController extends Controller
{
    public function show(DashboardService $dashboard)
    {
        return ApiResponse::success($dashboard->show(), 'Dashboard data');
    }
}
