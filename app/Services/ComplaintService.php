<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Complaint;
use App\Models\ServiceRequest;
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
        $units = $this->units($request, 1);

        $receivedAt = $request->input('receivedAt');
        if (! Input::has($request, 'receivedAt') || $receivedAt === null) {
            $receivedAt = now()->utc()->format('Y-m-d H:i:s');
        } elseif (! is_string($receivedAt)) {
            $receivedAt = is_scalar($receivedAt) ? (string) $receivedAt : now()->utc()->format('Y-m-d H:i:s');
        }

        $complaint = DB::transaction(function () use ($actor, $request, $technician, $notes, $receivedAt, $units) {
            $jobNumber = $this->jobNumbers->next();
            $assigned = $technician !== null;

            $complaint = Complaint::query()->create([
                'job_number' => $jobNumber,
                'customer_name' => trim($request->input('customerName')),
                'customer_phone' => trim($request->input('customerPhone')),
                'customer_address' => trim($request->input('customerAddress')),
                'description' => trim($request->input('description')),
                'notes' => $notes,
                'units' => $units,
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

    /**
     * Website form submissions are real complaints and share the job number sequence.
     *
     * @param  array{name: string, phone: string, service: string, area: string, message?: string|null}  $data
     */
    public function createFromWebsite(array $data): ServiceRequest
    {
        return DB::transaction(function () use ($data) {
            $jobNumber = $this->jobNumbers->next();
            $message = isset($data['message']) && is_string($data['message']) && trim($data['message']) !== ''
                ? trim($data['message'])
                : null;
            $description = $message === null ? trim($data['service']) : trim($data['service'])."\n\n".$message;

            $complaint = Complaint::query()->create([
                'job_number' => $jobNumber,
                'customer_name' => trim($data['name']),
                'customer_phone' => trim($data['phone']),
                'customer_address' => trim($data['area']),
                'description' => $description,
                'notes' => null,
                'units' => 1,
                'status' => JobStatus::NEW,
                'source' => 'website',
                'technician_id' => null,
                'created_by' => null,
                'completion_note' => null,
                'received_at' => now()->utc()->format('Y-m-d H:i:s'),
                'assigned_at' => null,
                'started_at' => null,
                'completed_at' => null,
            ]);

            $this->history->record(
                $complaint->id,
                null,
                $complaint->status,
                null,
                'Complaint created from website',
            );

            $this->notifications->notifyActiveAdmins(
                'New website complaint',
                'Complaint '.$complaint->job_number.' was submitted on the website.',
                'COMPLAINT_CREATED',
                $complaint->id,
            );

            return ServiceRequest::query()->create([
                'request_number' => $jobNumber,
                'complaint_id' => $complaint->id,
                'name' => trim($data['name']),
                'phone' => trim($data['phone']),
                'service' => $data['service'],
                'area' => $data['area'],
                'message' => $message,
                'status' => 'new',
            ]);
        });
    }

    public function completeFromWebsite(ServiceRequest $request): void
    {
        if ($request->status !== 'completed' || $request->complaint_id === null) {
            return;
        }

        $complaint = Complaint::query()->find($request->complaint_id);
        if (! $complaint || $complaint->status === JobStatus::DONE) {
            return;
        }

        DB::transaction(function () use ($complaint) {
            $oldStatus = $complaint->status;
            $complaint->status = JobStatus::DONE;
            $complaint->completed_at = now();
            $complaint->save();

            $this->history->record(
                $complaint->id,
                $oldStatus,
                JobStatus::DONE,
                null,
                'Marked completed with website request',
            );
        });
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
            $complaint->notes = $this->nullableText($request->input('notes'));
        }

        if (Input::has($request, 'units')) {
            $complaint->units = $this->units($request, null);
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

            if ($newStatus === JobStatus::DONE) {
                ServiceRequest::query()
                    ->where('complaint_id', $complaint->id)
                    ->where('status', '!=', 'completed')
                    ->update([
                        'status' => 'completed',
                        'updated_at' => now(),
                    ]);
            }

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

    public function lookup(User $actor, Request $request): array
    {
        $number = $this->complaintNumber($request);
        if ($number === '') {
            throw new ApiException('complaintNo is required', 400);
        }

        $query = Complaint::query();
        $this->scopeActor($query, $actor, $request);

        $exact = (clone $query)
            ->whereRaw('LOWER(job_number) = ?', [strtolower($number)])
            ->first();

        if ($exact) {
            return Presenters::complaintDetail($this->loadDetail($exact->id));
        }

        $matches = (clone $query)
            ->where('job_number', 'like', $this->like($number))
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        if ($matches->count() === 1) {
            return Presenters::complaintDetail($this->loadDetail($matches[0]->id));
        }

        if ($matches->isEmpty()) {
            throw new ApiException('Complaint not found', 404);
        }

        throw new ApiException('More than one complaint matches that number', 409);
    }

    public function updateSummary(User $actor, Request $request, mixed $id): array
    {
        $complaint = $this->find($id);
        $this->assertCanAccess($actor, $complaint);

        $hasRemarks = Input::has($request, 'remarks') || Input::has($request, 'notes');
        $hasDescription = Input::has($request, 'description');

        if (! $hasRemarks && ! $hasDescription) {
            throw new ApiException('remarks or description is required', 400);
        }

        if ($hasDescription) {
            $description = trim((string) ($request->input('description') ?? ''));
            if ($description === '') {
                throw new ApiException('description cannot be empty', 400);
            }
            $complaint->description = $description;
        }

        if ($hasRemarks) {
            $raw = Input::has($request, 'remarks') ? $request->input('remarks') : $request->input('notes');
            $complaint->notes = $this->nullableText($raw);
        }

        DB::transaction(function () use ($actor, $complaint) {
            $complaint->save();
            $this->history->record(
                $complaint->id,
                $complaint->status,
                $complaint->status,
                $actor->id,
                'Summary updated',
            );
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
            'photos.uploader',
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
        $jobNumber = $this->complaintNumber($request);
        if ($jobNumber !== '') {
            $query->where('job_number', 'like', $this->like($jobNumber));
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

    private function complaintNumber(Request $request): string
    {
        foreach (['complaintNo', 'complaintNumber', 'jobNumber'] as $key) {
            $value = $request->query($key);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    private function like(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }

    private function units(Request $request, ?int $default): int
    {
        if (! Input::has($request, 'units') || $request->input('units') === null || $request->input('units') === '') {
            if ($default === null) {
                throw new ApiException('units must be a positive number', 400);
            }

            return $default;
        }

        $units = Ids::positive($request->input('units'));
        if ($units === null) {
            throw new ApiException('units must be a positive number', 400);
        }

        return $units;
    }

    private function nullableText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            return $value;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    private function normalizeStatus(mixed $status): string
    {
        if (! is_string($status) || ! in_array(strtoupper(trim($status)), JobStatus::ALL, true)) {
            throw new ApiException('Invalid status. Allowed: NEW, ASSIGNED, IN_PROGRESS, DONE', 400);
        }

        return strtoupper(trim($status));
    }
}
