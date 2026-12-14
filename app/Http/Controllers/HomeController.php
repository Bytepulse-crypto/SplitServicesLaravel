<?php

namespace App\Http\Controllers;

use App\Services\HomeService;
use App\Support\ApiResponse;
use App\Support\RequestUser;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function show(Request $request, HomeService $home)
    {
        return ApiResponse::success(
            $home->home(RequestUser::get($request)),
            'Home data'
        );
    }

    public function history(Request $request, HomeService $home)
    {
        return ApiResponse::success(
            $home->history(RequestUser::get($request), $request),
            'History fetched'
        );
    }
}
