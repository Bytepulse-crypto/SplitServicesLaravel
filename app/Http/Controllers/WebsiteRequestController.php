<?php

namespace App\Http\Controllers;

use App\Services\WebsiteRequestService;
use App\Support\ApiResponse;
use App\Support\RequestUser;
use Illuminate\Http\Request;

class WebsiteRequestController extends Controller
{
    public function index(Request $request, WebsiteRequestService $requests)
    {
        return ApiResponse::success(
            $requests->list(RequestUser::get($request), $request),
            'Website requests fetched'
        );
    }

    public function lookup(Request $request, WebsiteRequestService $requests)
    {
        return ApiResponse::success(
            $requests->lookup(RequestUser::get($request), $request),
            'Website request fetched'
        );
    }

    public function show(Request $request, mixed $id, WebsiteRequestService $requests)
    {
        return ApiResponse::success(
            $requests->show(RequestUser::get($request), $id),
            'Website request fetched'
        );
    }

    public function updateStatus(Request $request, mixed $id, WebsiteRequestService $requests)
    {
        return ApiResponse::success(
            $requests->updateStatus($request, $id),
            'Website request updated'
        );
    }
}
