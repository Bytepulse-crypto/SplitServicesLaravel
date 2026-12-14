<?php

namespace App\Http\Controllers;

use App\Services\ComplaintService;
use App\Services\PhotoService;
use App\Support\ApiResponse;
use App\Support\RequestUser;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{
    public function index(Request $request, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->list(RequestUser::get($request), $request),
            'Complaints fetched'
        );
    }

    public function lookup(Request $request, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->lookup(RequestUser::get($request), $request),
            'Complaint fetched'
        );
    }

    public function show(Request $request, mixed $id, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->show(RequestUser::get($request), $id),
            'Complaint fetched'
        );
    }

    public function store(Request $request, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->create(RequestUser::get($request), $request),
            'Complaint created',
            201
        );
    }

    public function update(Request $request, mixed $id, ComplaintService $complaints)
    {
        return ApiResponse::success($complaints->update($request, $id), 'Complaint updated');
    }

    public function assign(Request $request, mixed $id, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->assign(RequestUser::get($request), $request, $id),
            'Technician assigned'
        );
    }

    public function updateSummary(Request $request, mixed $id, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->updateSummary(RequestUser::get($request), $request, $id),
            'Summary updated'
        );
    }

    public function updateStatus(Request $request, mixed $id, ComplaintService $complaints)
    {
        return ApiResponse::success(
            $complaints->updateStatus(RequestUser::get($request), $request, $id),
            'Status updated'
        );
    }

    public function uploadPhotos(Request $request, mixed $id, PhotoService $photos)
    {
        return ApiResponse::success(
            $photos->upload(RequestUser::get($request), $request, $id),
            'Photos uploaded',
            201
        );
    }

    public function destroyPhoto(mixed $id, mixed $photoId, PhotoService $photos)
    {
        $photos->delete($id, $photoId);

        return ApiResponse::success(null, 'Photo deleted');
    }
}
