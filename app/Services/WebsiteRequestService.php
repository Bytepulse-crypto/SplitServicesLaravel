<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Ids;
use App\Support\Pagination;
use App\Support\Presenters;
use App\Support\QueryParams;
use Illuminate\Http\Request;

class WebsiteRequestService
{
    public function __construct(private readonly ComplaintService $complaints)
    {
    }

    public function list(User $actor, Request $request): array
    {
        $this->assertStaff($actor);
        [$page, $limit] = QueryParams::pageLimit($request, 20, 100);

        $query = ServiceRequest::query();
        $this->applyFilters($query, $request);

        $total = (clone $query)->count();
        $items = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $limit)
            ->get()
            ->map(fn (ServiceRequest $item) => Presenters::serviceRequest($item))
            ->values()
            ->all();

        return [
            'items' => $items,
            'pagination' => Pagination::make($page, $limit, $total),
        ];
    }

    public function show(User $actor, mixed $id): array
    {
        $this->assertStaff($actor);

        return Presenters::serviceRequest($this->find($id));
    }

    public function lookup(User $actor, Request $request): array
    {
        $this->assertStaff($actor);

        $number = $request->query('requestNumber', $request->query('requestNo'));
        $number = is_string($number) ? trim($number) : '';
        if ($number === '') {
            throw new ApiException('requestNumber is required', 400);
        }

        $exact = ServiceRequest::query()
            ->whereRaw('LOWER(request_number) = ?', [strtolower($number)])
            ->first();

        if ($exact) {
            return Presenters::serviceRequest($exact);
        }

        $like = '%'.addcslashes($number, '%_\\').'%';
        $matches = ServiceRequest::query()
            ->where('request_number', 'like', $like)
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        if ($matches->count() === 1) {
            return Presenters::serviceRequest($matches[0]);
        }

        if ($matches->isEmpty()) {
            throw new ApiException('Website request not found', 404);
        }

        throw new ApiException('More than one website request matches that number', 409);
    }

    public function updateStatus(Request $request, mixed $id): array
    {
        $item = $this->find($id);
        $status = $request->input('status');
        $status = is_string($status) ? strtolower(trim($status)) : '';

        if (! in_array($status, ServiceRequest::STATUSES, true)) {
            throw new ApiException('Invalid status. Allowed: new, contacted, completed', 400);
        }

        $item->status = $status;
        $item->save();
        $this->complaints->completeFromWebsite($item);

        return Presenters::serviceRequest($item);
    }

    private function find(mixed $id): ServiceRequest
    {
        $requestId = Ids::positive($id);
        $item = $requestId === null ? null : ServiceRequest::query()->find($requestId);

        if (! $item) {
            throw new ApiException('Website request not found', 404);
        }

        return $item;
    }

    private function applyFilters($query, Request $request): void
    {
        $number = $request->query('requestNumber', $request->query('requestNo'));
        if (is_string($number) && trim($number) !== '') {
            $like = '%'.addcslashes(trim($number), '%_\\').'%';
            $query->where('request_number', 'like', $like);
        }

        $status = $request->query('status');
        if (is_string($status) && in_array(strtolower(trim($status)), ServiceRequest::STATUSES, true)) {
            $query->where('status', strtolower(trim($status)));
        }

        $search = $request->query('q');
        if (is_string($search) && trim($search) !== '') {
            $like = '%'.addcslashes(trim($search), '%_\\').'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('request_number', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('service', 'like', $like)
                    ->orWhere('area', 'like', $like)
                    ->orWhere('message', 'like', $like);
            });
        }
    }

    private function assertStaff(User $actor): void
    {
        if (! in_array($actor->role, ['ADMIN', 'TECHNICIAN'], true)) {
            throw new ApiException('Insufficient permissions', 403);
        }
    }
}
