<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Complaint;
use App\Models\User;
use App\Support\Ids;
use App\Support\Pagination;
use App\Support\Presenters;
use App\Support\QueryParams;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeService
{
    public function home(User $actor): array
    {
        $this->assertStaff($actor);

        $query = Complaint::query();
        if ($actor->role === 'TECHNICIAN') {
            $query->where('technician_id', $actor->id);
        }

        $counts = $query->selectRaw("
            COALESCE(SUM(CASE WHEN status = 'ASSIGNED' THEN 1 ELSE 0 END), 0) as assigned,
            COALESCE(SUM(CASE WHEN status = 'IN_PROGRESS' THEN 1 ELSE 0 END), 0) as in_progress,
            COALESCE(SUM(CASE WHEN status = 'DONE' THEN 1 ELSE 0 END), 0) as completed,
            COALESCE(SUM(CASE WHEN status = 'DONE' THEN units ELSE 0 END), 0) as units_installed
        ")->first();

        return [
            'appName' => (string) config('ac.name', 'Split Services'),
            'counts' => [
                'assigned' => (int) ($counts->assigned ?? 0),
                'inProgress' => (int) ($counts->in_progress ?? 0),
                'completed' => (int) ($counts->completed ?? 0),
                'unitsInstalled' => (int) ($counts->units_installed ?? 0),
            ],
        ];
    }

    public function history(User $actor, Request $request): array
    {
        $this->assertStaff($actor);

        if ($actor->role === 'TECHNICIAN') {
            return $this->completedJobs($actor->id, $request);
        }

        $technicianId = $request->query('technicianId');
        if ($technicianId !== null && $technicianId !== '') {
            $technician = $this->technician($technicianId);

            return array_merge(
                ['technician' => $this->technicianSummary($technician)],
                $this->completedJobs($technician->id, $request)
            );
        }

        return [
            'appName' => (string) config('ac.name', 'Split Services'),
            'unitsInstalled' => $this->unitsInstalled(null),
            'technicians' => $this->technicians(),
        ];
    }

    private function completedJobs(int $technicianId, Request $request): array
    {
        [$page, $limit] = QueryParams::pageLimit($request, 20, 100);

        $query = Complaint::query()
            ->where('technician_id', $technicianId)
            ->where('status', 'DONE');

        $total = (clone $query)->count();
        $items = $query
            ->with(['technician', 'creator'])
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->forPage($page, $limit)
            ->get()
            ->map(fn (Complaint $complaint) => Presenters::complaintList($complaint))
            ->values()
            ->all();

        return [
            'appName' => (string) config('ac.name', 'Split Services'),
            'unitsInstalled' => $this->unitsInstalled($technicianId),
            'items' => $items,
            'pagination' => Pagination::make($page, $limit, $total),
        ];
    }

    private function technicians(): array
    {
        $rows = DB::table('users')
            ->leftJoin('complaints', 'complaints.technician_id', '=', 'users.id')
            ->where('users.role', 'TECHNICIAN')
            ->groupBy('users.id', 'users.name', 'users.phone', 'users.is_active')
            ->orderByDesc('units_installed')
            ->orderBy('users.name')
            ->select([
                'users.id',
                'users.name',
                'users.phone',
                'users.is_active',
            ])
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'ASSIGNED' THEN 1 ELSE 0 END), 0) as assigned")
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'IN_PROGRESS' THEN 1 ELSE 0 END), 0) as in_progress")
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'DONE' THEN 1 ELSE 0 END), 0) as completed")
            ->selectRaw("COALESCE(SUM(CASE WHEN complaints.status = 'DONE' THEN complaints.units ELSE 0 END), 0) as units_installed")
            ->get();

        return $rows->map(function ($row) {
            return [
                'id' => (int) $row->id,
                'name' => $row->name,
                'phone' => $row->phone,
                'isActive' => (int) $row->is_active === 1,
                'assigned' => (int) $row->assigned,
                'inProgress' => (int) $row->in_progress,
                'completed' => (int) $row->completed,
                'unitsInstalled' => (int) $row->units_installed,
            ];
        })->values()->all();
    }

    private function technicianSummary(User $technician): array
    {
        return [
            'id' => (int) $technician->id,
            'name' => $technician->name,
            'phone' => $technician->phone,
            'isActive' => (bool) $technician->is_active,
            'unitsInstalled' => $this->unitsInstalled($technician->id),
        ];
    }

    private function unitsInstalled(?int $technicianId): int
    {
        $query = Complaint::query()->where('status', 'DONE');
        if ($technicianId !== null) {
            $query->where('technician_id', $technicianId);
        }

        return (int) $query->sum('units');
    }

    private function technician(mixed $id): User
    {
        $technicianId = Ids::positive($id);
        $technician = $technicianId === null
            ? null
            : User::query()->where('role', 'TECHNICIAN')->find($technicianId);

        if (! $technician) {
            throw new ApiException('Technician not found', 404);
        }

        return $technician;
    }

    private function assertStaff(User $actor): void
    {
        if (! in_array($actor->role, ['ADMIN', 'TECHNICIAN'], true)) {
            throw new ApiException('Insufficient permissions', 403);
        }
    }
}
