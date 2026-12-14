<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use App\Services\JobNumberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceRequestController extends Controller
{
    public function store(Request $request, JobNumberService $numbers): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{10,20}$/'],
            'service' => ['required', 'string', Rule::in([
                'AC Installation',
                'AC Repair',
                'AC Service',
                'AC Cleaning',
                'AC Maintenance',
                'Commercial AC',
            ])],
            'area' => ['required', 'string', Rule::in(['Islamabad', 'Rawalpindi'])],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $saved = DB::transaction(function () use ($validated, $numbers) {
            return ServiceRequest::query()->create([
                ...$validated,
                'request_number' => $numbers->nextRequest(),
                'status' => 'new',
            ]);
        });

        return redirect()
            ->to(route('home').'#contact')
            ->with('request_sent', true)
            ->with('request_number', $saved->request_number);
    }
}
