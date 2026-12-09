<?php

namespace App\Http\Controllers;

use App\Services\TechnicianService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class TechnicianController extends Controller
{
    public function index(Request $request, TechnicianService $technicians)
    {
        return ApiResponse::success($technicians->list($request), 'Technicians fetched');
    }

    public function show(mixed $id, TechnicianService $technicians)
    {
        return ApiResponse::success($technicians->show($id), 'Technician fetched');
    }

    public function store(Request $request, TechnicianService $technicians)
    {
        return ApiResponse::success($technicians->create($request), 'Technician created', 201);
    }

    public function update(Request $request, mixed $id, TechnicianService $technicians)
    {
        return ApiResponse::success($technicians->update($request, $id), 'Technician updated');
    }

    public function setStatus(Request $request, mixed $id, TechnicianService $technicians)
    {
        $result = $technicians->setStatus($request, $id);

        return ApiResponse::success($result['data'], $result['message']);
    }
}
