<?php

namespace App\Support;

use App\Models\Complaint;
use App\Models\JobHistory;
use App\Models\JobPhoto;
use App\Models\Notification;
use App\Models\ServiceRequest;
use App\Models\User;
use DateTimeInterface;

class Presenters
{
    public static function loginUser(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'role' => $user->role,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'isActive' => (bool) $user->is_active,
            'createdAt' => self::dt($user->created_at),
        ];
    }

    public static function currentUser(User $user): array
    {
        return array_merge(self::loginUser($user), [
            'updatedAt' => self::dt($user->updated_at),
        ]);
    }

    public static function technicianList(User $user): array
    {
        $count = $user->relationLoaded('openJobs')
            ? $user->openJobs->count()
            : (int) ($user->open_jobs_count ?? 0);

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'isActive' => (bool) $user->is_active,
            'createdAt' => self::dt($user->created_at),
            'updatedAt' => self::dt($user->updated_at),
            'openJobsCount' => $count,
        ];
    }

    public static function technicianDetail(User $user): array
    {
        $jobs = $user->relationLoaded('openJobs') ? $user->openJobs : collect();

        return array_merge(self::technicianList($user), [
            'openJobs' => $jobs->map(fn (Complaint $job) => self::openJob($job))->values()->all(),
        ]);
    }

    public static function openJob(Complaint $job): array
    {
        return [
            'id' => (int) $job->id,
            'jobNumber' => $job->job_number,
            'customerName' => $job->customer_name,
            'customerPhone' => $job->customer_phone,
            'status' => $job->status,
            'assignedAt' => self::dt($job->assigned_at),
            'createdAt' => self::dt($job->created_at),
        ];
    }

    public static function complaintList(Complaint $complaint): array
    {
        return [
            'id' => (int) $complaint->id,
            'jobNumber' => $complaint->job_number,
            'customerName' => $complaint->customer_name,
            'customerPhone' => $complaint->customer_phone,
            'customerAddress' => $complaint->customer_address,
            'complaintNo' => $complaint->job_number,
            'description' => $complaint->description,
            'notes' => $complaint->notes,
            'units' => (int) ($complaint->units ?? 1),
            'summary' => self::summary($complaint),
            'status' => $complaint->status,
            'source' => $complaint->source ?: 'app',
            'completionNote' => $complaint->completion_note,
            'receivedAt' => self::dt($complaint->received_at),
            'assignedAt' => self::dt($complaint->assigned_at),
            'startedAt' => self::dt($complaint->started_at),
            'completedAt' => self::dt($complaint->completed_at),
            'createdAt' => self::dt($complaint->created_at),
            'updatedAt' => self::dt($complaint->updated_at),
            'technician' => ($complaint->technician_id && $complaint->technician) ? [
                'id' => (int) $complaint->technician->id,
                'name' => $complaint->technician->name,
                'phone' => $complaint->technician->phone,
                'email' => $complaint->technician->email,
            ] : null,
            'createdBy' => ($complaint->created_by && $complaint->creator) ? [
                'id' => (int) $complaint->creator->id,
                'name' => $complaint->creator->name,
            ] : null,
        ];
    }

    public static function complaintDetail(Complaint $complaint): array
    {
        return array_merge(self::complaintList($complaint), [
            'photos' => $complaint->photos
                ->map(fn (JobPhoto $photo) => self::photo($photo))
                ->values()
                ->all(),
            'history' => $complaint->history
                ->map(fn (JobHistory $entry) => self::history($entry))
                ->values()
                ->all(),
        ]);
    }

    public static function photo(JobPhoto $photo): array
    {
        return [
            'id' => (int) $photo->id,
            'complaintId' => (int) $photo->complaint_id,
            'technicianId' => $photo->technician_id === null ? null : (int) $photo->technician_id,
            'technicianName' => $photo->technician?->name,
            'fileName' => $photo->file_name,
            'originalName' => $photo->original_name,
            'mimeType' => $photo->mime_type,
            'fileSize' => $photo->file_size === null ? null : (int) $photo->file_size,
            'url' => $photo->url_path,
            'uploadedAt' => self::dt($photo->uploaded_at),
            'uploadedBy' => ($photo->uploaded_by && $photo->uploader) ? [
                'id' => (int) $photo->uploader->id,
                'name' => $photo->uploader->name,
                'role' => $photo->uploader->role,
            ] : null,
        ];
    }

    public static function summary(Complaint $complaint): array
    {
        return [
            'description' => $complaint->description,
            'remarks' => $complaint->notes,
            'completionNote' => $complaint->completion_note,
            'closedOn' => self::dt($complaint->completed_at),
        ];
    }

    public static function serviceRequest(ServiceRequest $request): array
    {
        return [
            'id' => (int) $request->id,
            'requestNumber' => $request->request_number,
            'complaintId' => $request->complaint_id === null ? null : (int) $request->complaint_id,
            'complaintNo' => $request->request_number,
            'name' => $request->name,
            'phone' => $request->phone,
            'service' => $request->service,
            'area' => $request->area,
            'message' => $request->message,
            'status' => $request->status,
            'createdAt' => self::dt($request->created_at),
            'updatedAt' => self::dt($request->updated_at),
        ];
    }

    public static function history(JobHistory $entry): array
    {
        return [
            'id' => (int) $entry->id,
            'complaintId' => (int) $entry->complaint_id,
            'oldStatus' => $entry->old_status,
            'newStatus' => $entry->new_status,
            'note' => $entry->note,
            'createdAt' => self::dt($entry->created_at),
            'changedBy' => ($entry->changed_by && $entry->changedBy) ? [
                'id' => (int) $entry->changedBy->id,
                'name' => $entry->changedBy->name,
                'role' => $entry->changedBy->role,
            ] : null,
        ];
    }

    public static function notification(Notification $notification): array
    {
        return [
            'id' => (int) $notification->id,
            'userId' => (int) $notification->user_id,
            'title' => $notification->title,
            'message' => $notification->message,
            'type' => $notification->type,
            'complaintId' => $notification->complaint_id === null ? null : (int) $notification->complaint_id,
            'isRead' => (bool) $notification->is_read,
            'createdAt' => self::dt($notification->created_at),
        ];
    }

    public static function dt(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return (string) $value;
    }
}
