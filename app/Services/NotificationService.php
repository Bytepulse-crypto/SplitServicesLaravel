<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Notification;
use App\Models\User;
use App\Support\Ids;
use App\Support\Pagination;
use App\Support\Presenters;
use App\Support\QueryParams;
use Illuminate\Http\Request;

class NotificationService
{
    public function notify(int $userId, string $title, string $message, string $type, int $complaintId): void
    {
        Notification::query()->create([
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'complaint_id' => $complaintId,
            'is_read' => false,
        ]);
    }

    public function notifyActiveAdmins(string $title, string $message, string $type, int $complaintId): void
    {
        $admins = User::query()
            ->where('role', 'ADMIN')
            ->where('is_active', true)
            ->get();

        foreach ($admins as $admin) {
            $this->notify($admin->id, $title, $message, $type, $complaintId);
        }
    }

    public function list(User $user, Request $request): array
    {
        [$page, $limit] = QueryParams::pageLimit($request, 20, null);

        $query = Notification::query()->where('user_id', $user->id);

        if ($request->query('unreadOnly') === 'true') {
            $query->where('is_read', false);
        }

        $total = (clone $query)->count();
        $items = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $limit)
            ->get()
            ->map(fn (Notification $notification) => Presenters::notification($notification))
            ->values()
            ->all();

        $unreadCount = Notification::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        return [
            'items' => $items,
            'pagination' => Pagination::make($page, $limit, $total),
            'unreadCount' => $unreadCount,
        ];
    }

    public function markRead(User $user, mixed $id): void
    {
        $notificationId = Ids::positive($id);
        $notification = $notificationId === null
            ? null
            : Notification::query()
                ->where('id', $notificationId)
                ->where('user_id', $user->id)
                ->first();

        if (! $notification) {
            throw new ApiException('Notification not found', 404);
        }

        $notification->is_read = true;
        $notification->save();
    }

    public function markAllRead(User $user): int
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }
}
