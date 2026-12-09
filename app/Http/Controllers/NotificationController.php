<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Support\ApiResponse;
use App\Support\RequestUser;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $notifications)
    {
        return ApiResponse::success(
            $notifications->list(RequestUser::get($request), $request),
            'Notifications fetched'
        );
    }

    public function markRead(Request $request, mixed $id, NotificationService $notifications)
    {
        $notifications->markRead(RequestUser::get($request), $id);

        return ApiResponse::success(null, 'Notification marked as read');
    }

    public function markAllRead(Request $request, NotificationService $notifications)
    {
        $updated = $notifications->markAllRead(RequestUser::get($request));

        return ApiResponse::success(['updated' => $updated], 'All notifications marked as read');
    }
}
