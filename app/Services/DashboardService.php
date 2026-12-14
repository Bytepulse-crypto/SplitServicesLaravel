<?php

namespace App\Services;

use App\Models\Complaint;
use App\Support\Presenters;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function show(): array
    {
        $counts = DB::table('complaints')->selectRaw("
            COALESCE(SUM(CASE WHEN status = 'NEW' THEN 1 ELSE 0 END), 0) as new_count,
            COALESCE(SUM(CASE WHEN status = 'ASSIGNED' THEN 1 ELSE 0 END), 0) as assigned_count,
            COALESCE(SUM(CASE WHEN status = 'IN_PROGRESS' THEN 1 ELSE 0 END), 0) as in_progress_count,
            COALESCE(SUM(CASE WHEN status = 'DONE' THEN 1 ELSE 0 END), 0) as done_count,
            COUNT(*) as total_count
        ")->first();

        $recent = Complaint::query()
            ->with(['technician', 'creator'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (Complaint $complaint) => Presenters::complaintList($complaint))
            ->values()
            ->all();

        $rows = DB::table('users')
            ->leftJoin('complaints', 'complaints.technician_id', '=', 'users.id')
            ->where('users.role', 'TECHNICIAN')
            ->where('users.is_active', true)
            ->groupBy('users.id', 'users.name', 'users.phone', 'users.email')
            ->orderBy('users.name')
            ->select([
                'users.id',
                'users.name',
                'users.phone',
                'users.email',
            ])
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'ASSIGNED' THEN 1 ELSE 0 END), 0) as assigned")
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'IN_PROGRESS' THEN 1 ELSE 0 END), 0) as in_progress")
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'DONE' THEN 1 ELSE 0 END), 0) as done")
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'DONE' THEN complaints.units ELSE 0 END), 0) as units_installed")
            ->selectRaw('COUNT(complaints.id) as total_assigned')
            ->get();

        $jobsByTechnician = $rows->map(function ($row) {
            return [
                'technician' => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'phone' => $row->phone,
                    'email' => $row->email,
                ],
                'assigned' => (int) $row->assigned,
                'inProgress' => (int) $row->in_progress,
                'done' => (int) $row->done,
                'unitsInstalled' => (int) $row->units_installed,
                'totalAssigned' => (int) $row->total_assigned,
            ];
        })->values()->all();

        return [
            'counts' => [
                'new' => (int) ($counts->new_count ?? 0),
                'assigned' => (int) ($counts->assigned_count ?? 0),
                'inProgress' => (int) ($counts->in_progress_count ?? 0),
                'done' => (int) ($counts->done_count ?? 0),
                'total' => (int) ($counts->total_count ?? 0),
            ],
            'recentComplaints' => $recent,
            'jobsByTechnician' => $jobsByTechnician,
        ];
    }
}
