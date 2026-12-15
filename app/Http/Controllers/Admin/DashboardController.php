<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use App\Services\ComplaintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = trim($request->string('q')->toString());

        $requests = ServiceRequest::query()
            ->when(in_array($status, ServiceRequest::STATUSES, true), function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('request_number', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('service', 'like', "%{$search}%")
                        ->orWhere('area', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $counts = [
            'all' => ServiceRequest::count(),
            'new' => ServiceRequest::where('status', 'new')->count(),
            'contacted' => ServiceRequest::where('status', 'contacted')->count(),
            'completed' => ServiceRequest::where('status', 'completed')->count(),
        ];

        return view('admin.dashboard', [
            'requests' => $requests,
            'counts' => $counts,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function update(Request $request, ServiceRequest $serviceRequest, ComplaintService $complaints): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(ServiceRequest::STATUSES)],
        ]);

        $serviceRequest->update($validated);
        $complaints->completeFromWebsite($serviceRequest);

        return back()->with('status_updated', true);
    }

    public function destroy(ServiceRequest $serviceRequest): RedirectResponse
    {
        $serviceRequest->delete();

        return back()->with('request_deleted', true);
    }
}
