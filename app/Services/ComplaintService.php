<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Complaint;
use App\Models\User;
use App\Support\Ids;
use App\Support\Input;
use App\Support\JobStatus;
use App\Support\Pagination;
use App\Support\Presenters;
use App\Support\QueryParams;
use App\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ComplaintService
{
    public function __construct(
        private readonly JobNumberService $jobNumbers,
        private readonly HistoryService $history,
        private readonly NotificationService $notifications,
    ) {
    }

    public function list(User $actor, Request $request): array
    {
        [$page, $limit] = QueryParams::pageLimit($request, 20, 100);

        $query = Complaint::query();
        $this->scopeActor($query, $actor, $request);
        $this->applyFilters($query, $request);

        $sortable = [
            'created_at' => 'created_at',
            'received_at' => 'received_at',
            'status' => 'status',
            'job_number' => 'job_number',
            'updated_at' => 'updated_at',
        ];
        $sortKey = $request->query('sort', 'created_at');
        $column = is_string($sortKey) && isset($sortable[$sortKey]) ? $sortable[$sortKey] : 'created_at';
        $order = is_string($request->query('order')) && strtolower((string) $request->query('order')) === 'asc'
            ? 'asc'
            : 'desc';

        $total = (clone $query)->count();
        $items = $query
            ->with(['technician', 'creator'])
            ->orderBy($column, $order)
            ->orderBy('id', $order)
            ->forPage($page, $limit)
            ->get()
            ->map(fn (Complaint $complaint) => Presenters::complaintList($complaint))
            ->values()
            ->all();

        return [
            'items' => $items,
            'pagination' => Pagination::make($page, $limit, $total),
        ];
    }

    public function show(User $actor, mixed $id): array
    {
        $complaint = $this->find($id);
        $this->assertCanAccess($actor, $complaint);

        return Presenters::complaintDetail($this->loadDetail($complaint->id));
    }

    public function create(User $actor, Request $request): array
    {
        foreach (['customerName', 'customerPhone', 'customerAddress', 'description'] as $field) {
            $value = $request->input($field);
            if (! is_string($value) || trim($value) === '') {
                throw new ApiException('customerName, customerPhone, customerAddress, and description are required', 400);
            }
        }

        $technician = $this->optionalTechnician($request);
        $notes = $request->input('notes');
        $notes = is_string($notes) && $notes !== '' ? $notes : null;

        $receivedAt = $request->input('receivedAt');
        if (! Input::has($request, 'receivedAt') || $receivedAt === null) {
            $receivedAt = now()->utc()->format('Y-m-d H:i:s');
        } elseif (! is_string($receivedAt)) {
            $receivedAt = is_scalar($receivedAt) ? (string) $receivedAt : now()->utc()->format('Y-m-d H:i:s');
        }

        $complaint = DB::transaction(function () use ($actor, $request, $technician, $notes, $receivedAt) {
            $jobNumber = $this->jobNumbers->next();
            $assigned = $technician !== null;

            $complaint = Complaint::query()->create([
                'job_number' => $jobNumber,
                'customer_name' => trim($request->input('customerName')),
                'customer_phone' => trim($request->input('customerPhone')),
                'customer_address' => trim($request->input('customerAddress')),
                'description' => trim($request->input('description')),
                'notes' => $notes,
                'status' => $assigned ? JobStatus::ASSIGNED : JobStatus::NEW,
                'technician_id' => $assigned ? $technician->id : null,
                'created_by' => $actor->id,
                'completion_note' => null,
                'received_at' => $receivedAt,
                'assigned_at' => $assigned ? now() : null,
                'started_at' => null,
                'completed_at' => null,
            ]);

            $this->history->record(
                $complaint->id,
                null,
                $complaint->status,
                $actor->id,
                'Complaint created',
            );

            if ($assigned) {
                $this->notifications->notify(
                    $technician->id,
                    'New job assigned',
                    'Job '.$complaint->job_number.' has been assigned to you.',
                    'JOB_ASSIGNED',
                    $complaint->id,
                );
            }

            return $complaint;
        });

        return Presenters::complaintDetail($this->loadDetail($complaint->id));
    }

    public function update(Request $request, mixed $id): array
    {
        $complaint = $this->find($id);

        foreach ([
            'customerName' => 'customer_name',
            'customerPhone' => 'customer_phone',
            'customerAddress' => 'customer_address',
            'description' => 'description',
        ] as $json => $column) {
            if (! Input::has($request, $json)) {
                continue;
            }

            $value = $request->input($json);
            $complaint->{$column} = trim(is_string($value) ? $value : (string) ($value ?? ''));
        }

        if (Input::has($request, 'notes')) {
            $notes = $request->input('notes');
            if ($notes === null) {
                $complaint->notes = null;
            } elseif (is_string($notes)) {
                $complaint->notes = $notes;
            } else {
                $complaint->notes = is_scalar($notes) ? (string) $notes : null;
            }
        }

        $complaint->save();

        return Presenters::complaintDetail($this->loadDetail($complaint->id));
    }

    public function assign(User $actor, Request $request, mixed $id): array
    {
        $technicianId = $request->input('technicianId');
        if (! Input::has($request, 'technicianId') || $technicianId === null || $technicianId === '' || $technicianId === 0 || $technicianId === '0') {
            throw new ApiException('technicianId is required', 400);
        }

        $complaint = $this->find($id);

        if ($complaint->status === JobStatus::DONE) {
            throw new ApiException('Cannot reassign a completed job', 400);
        }

        $technician = $this->requireActiveTechnician($technicianId);
        $oldStatus = $complaint->status;

        DB::transaction(function () use ($actor, $complaint, $technician, $oldStatus) {
            $complaint->technician_id = $technician->id;
            if ($oldStatus === JobStatus::NEW) {
                $complaint->status = JobStatus::ASSIGNED;
            }
            if ($complaint->assigned_at === null) {
                $complaint->assigned_at = now();
            }
            $complaint->save();

            $this->history->record(
                $complaint->id,
                $oldStatus,
                $complaint->status,
                $actor->id,
                'Assigned to '.$technician->name,
            );

            $this->notifications->notify(
                $technician->id,
                'Job assigned',
                'Job '.$complaint->job_number.' has been assigned to you.',
                'JOB_ASSIGNED',
                $complaint->id,
            );
        });

        return Presenters::complaintDetail($this->loadDetail($complaint->id));
    }

    public function updateStatus(User $actor, Request $request, mixed $id): array
    {
        $complaint = $this->find($id);
        $newStatus = $this->normalizeStatus($request->input('status'));
        $oldStatus = $complaint->status;

        if ($actor->role === 'TECHNICIAN') {
            if ((int) $complaint->technician_id !== (int) $actor->id) {
                throw new ApiException('You can only update jobs assigned to you', 403);
            }

            $allowed = JobStatus::TECHNICIAN_TRANSITIONS[$oldStatus] ?? null;
            if ($allowed !== $newStatus) {
                throw new ApiException(
                    'Technician cannot change status from '.$oldStatus.' to '.$newStatus,
                    400
                );
            }

            if ($newStatus === JobStatus::DONE
                && Text::filled($request->input('completionNote')) === null
                && Text::filled($request->input('note')) === null) {
                throw new ApiException('completionNote is required when marking job as DONE', 400);
            }
        } elseif ($actor->role === 'ADMIN') {
            if ($oldStatus === $newStatus) {
                throw new ApiException('Status is already set to this value', 400);
            }
        } else {
            throw new ApiException('Insufficient permissions', 403);
        }

        $historyNote = Text::filled($request->input('note'))
            ?? Text::filled($request->input('completionNote'))
            ?? ('Status changed to '.$newStatus);

        DB::transaction(function () use ($actor, $request, $complaint, $oldStatus, $newStatus, $historyNote) {
            $complaint->status = $newStatus;

            if ($newStatus === JobStatus::ASSIGNED && $complaint->assigned_at === null) {
                $complaint->assigned_at = now();
            }

            if ($newStatus === JobStatus::IN_PROGRESS && $complaint->started_at === null) {
                $complaint->started_at = now();
            }

            if ($newStatus === JobStatus::DONE) {
                $complaint->completed_at = now();
                $completion = Text::filled($request->input('completionNote'))
                    ?? Text::filled($request->input('note'));
                if ($completion !== null) {
                    $complaint->completion_note = $completion;
                }
            }

            $complaint->save();

            $this->history->record(
                $complaint->id,
                $oldStatus,
                $newStatus,
                $actor->id,
                $historyNote,
            );

            if ($actor->role === 'TECHNICIAN' && in_array($newStatus, [JobStatus::IN_PROGRESS, JobStatus::DONE], true)) {
                if ($newStatus === JobStatus::IN_PROGRESS) {
                    $this->notifications->notifyActiveAdmins(
                        'Job in progress',
                        $actor->name.' marked job '.$complaint->job_number.' as IN_PROGRESS.',
                        'JOB_IN_PROGRESS',
                        $complaint->id,
                    );
                } else {
                    $this->notifications->notifyActiveAdmins(
                        'Job completed',
                        $actor->name.' marked job '.$complaint->job_number.' as DONE.',
                        'JOB_DONE',
                        $complaint->id,
                    );
                }
            }
        });

        return Presenters::complaintDetail($this->loadDetail($complaint->id));
    }

    public function find(mixed $id): Complaint
    {
        $complaintId = Ids::positive($id);
        $complaint = $complaintId === null ? null : Complaint::query()->find($complaintId);

        if (! $complaint) {
            throw new ApiException('Complaint not found', 404);
        }

        return $complaint;
    }

    public function loadDetail(int $id): Complaint
    {
        $complaint = Complaint::query()->with([
            'technician',
            'creator',
            'photos.technician',
            'history.changedBy',
        ])->find($id);

        if (! $complaint) {
            throw new ApiException('Complaint not found', 404);
        }

        return $complaint;
    }

    private function scopeActor($query, User $actor, Request $request): void
    {
        if ($actor->role === 'TECHNICIAN') {
            $query->where('technician_id', $actor->id);

            return;
        }

        if ($actor->role !== 'ADMIN') {
            throw new ApiException('Insufficient permissions', 403);
        }

        $technicianId = $request->query('technicianId');
        if ($technicianId !== null && $technicianId !== '') {
            $query->where('technician_id', $technicianId);
        }
    }

    private function applyFilters($query, Request $request): void
    {
        $jobNumber = $request->query('jobNumber');
        if (is_string($jobNumber) && $jobNumber !== '') {
            $query->where('job_number', 'like', '%'.$jobNumber.'%');
        }

        $customer = $request->query('customer');
        if (is_string($customer) && $customer !== '') {
            $like = '%'.$customer.'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('customer_name', 'like', $like)
                    ->orWhere('customer_phone', 'like', $like);
            });
        }

        $status = $request->query('status');
        if (is_string($status) && trim($status) !== '') {
            $tokens = array_map(
                fn (string $part) => strtoupper(trim($part)),
                explode(',', $status)
            );
            $allowed = array_values(array_filter($tokens, fn (string $token) => in_array($token, JobStatus::ALL, true)));
            if (count($allowed) === 1) {
                $query->where('status', $allowed[0]);
            } elseif (count($allowed) > 1) {
                $query->whereIn('status', $allowed);
            }
        }

        $dateFrom = $request->query('dateFrom');
        if (is_string($dateFrom) && $dateFrom !== '') {
            $query->whereDate('received_at', '>=', $dateFrom);
        }

        $dateTo = $request->query('dateTo');
        if (is_string($dateTo) && $dateTo !== '') {
            $query->whereDate('received_at', '<=', $dateTo);
        }
    }

    private function assertCanAccess(User $actor, Complaint $complaint): void
    {
        if ($actor->role === 'TECHNICIAN' && (int) $complaint->technician_id !== (int) $actor->id) {
            throw new ApiException('You can only access jobs assigned to you', 403);
        }

        if (! in_array($actor->role, ['ADMIN', 'TECHNICIAN'], true)) {
            throw new ApiException('Insufficient permissions', 403);
        }
    }

    private function optionalTechnician(Request $request): ?User
    {
        if (! Input::has($request, 'technicianId') || $request->input('technicianId') === null) {
            return null;
        }

        return $this->requireActiveTechnician($request->input('technicianId'));
    }

    private function requireActiveTechnician(mixed $technicianId): User
    {
        $id = Ids::positive($technicianId);
        $technician = $id === null
            ? null
            : User::query()->where('role', 'TECHNICIAN')->find($id);

        if (! $technician) {
            throw new ApiException('Technician not found', 404);
        }

        if (! $technician->is_active) {
            throw new ApiException('Cannot assign inactive technician', 400);
        }

        return $technician;
    }

    private function normalizeStatus(mixed $status): string
    {
        if (! is_string($status) || ! in_array(strtoupper(trim($status)), JobStatus::ALL, true)) {
            throw new ApiException('Invalid status. Allowed: NEW, ASSIGNED, IN_PROGRESS, DONE', 400);
        }

        return strtoupper(trim($status));
    }
}
