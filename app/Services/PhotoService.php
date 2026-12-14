<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Complaint;
use App\Models\JobPhoto;
use App\Models\User;
use App\Support\Ids;
use App\Support\JobStatus;
use App\Support\Presenters;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;
use Throwable;

class PhotoService
{
    private const ALLOWED_MIME = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
    ];

    public function __construct(
        private readonly ComplaintService $complaints,
        private readonly HistoryService $history,
    ) {
    }

    public function upload(User $actor, Request $request, mixed $id): array
    {
        $complaint = $this->complaints->find($id);

        if ($actor->role === 'TECHNICIAN') {
            if ((int) $complaint->technician_id !== (int) $actor->id) {
                throw new ApiException('You can only upload photos for your assigned jobs', 403);
            }

            if (! in_array($complaint->status, [JobStatus::ASSIGNED, JobStatus::IN_PROGRESS, JobStatus::DONE], true)) {
                throw new ApiException('Photos can only be uploaded for active assigned jobs', 400);
            }
        } elseif ($actor->role !== 'ADMIN') {
            throw new ApiException('Insufficient permissions', 403);
        }

        $files = $this->files($request);
        if (count($files) === 0) {
            throw new ApiException('At least one photo is required', 400);
        }

        if (count($files) > 10) {
            throw new ApiException('Too many files', 400);
        }

        $maxMb = (int) config('ac.max_photo_size_mb', 5);
        $maxBytes = $maxMb * 1024 * 1024;

        foreach ($files as $file) {
            if (! $file->isValid()) {
                if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                    throw new ApiException('File too large. Max '.$maxMb.'MB per photo', 400);
                }

                throw new ApiException('At least one photo is required', 400);
            }

            if (! $this->allowedMime($file)) {
                throw new ApiException('Only JPEG, PNG, and WebP images are allowed', 400);
            }

            if ((int) $file->getSize() > $maxBytes) {
                throw new ApiException('File too large. Max '.$maxMb.'MB per photo', 400);
            }
        }

        foreach ($files as $file) {
            $this->storeOne($actor, $complaint, $file);
        }

        $this->history->record(
            $complaint->id,
            $complaint->status,
            $complaint->status,
            $actor->id,
            'Uploaded '.count($files).' photo(s)',
        );

        return [
            'photos' => $this->gallery($complaint->id),
        ];
    }

    public function delete(mixed $complaintId, mixed $photoId): void
    {
        $complaint = $this->complaints->find($complaintId);
        $id = Ids::positive($photoId);
        $photo = $id === null
            ? null
            : JobPhoto::query()
                ->where('complaint_id', $complaint->id)
                ->where('id', $id)
                ->first();

        if (! $photo) {
            throw new ApiException('Photo not found', 404);
        }

        $path = public_path($this->uploadDir().'/'.$complaint->id.'/'.$photo->file_name);
        if (is_file($path)) {
            unlink($path);
        }

        $photo->delete();
    }

    private function storeOne(User $actor, Complaint $complaint, UploadedFile $file): void
    {
        $dest = null;

        try {
            $image = Image::read($file->getPathname());
            $image->orient();
            $image->scaleDown(1600, 1600);

            $filename = Str::uuid()->toString().'.jpg';
            $directory = public_path($this->uploadDir().'/'.$complaint->id);
            File::ensureDirectoryExists($directory);
            $dest = $directory.DIRECTORY_SEPARATOR.$filename;
            $image->toJpeg(75)->save($dest);

            $technicianId = $actor->role === 'TECHNICIAN'
                ? $actor->id
                : ($complaint->technician_id ?: $actor->id);

            JobPhoto::query()->create([
                'complaint_id' => $complaint->id,
                'technician_id' => $technicianId,
                'uploaded_by' => $actor->id,
                'file_name' => $filename,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => 'image/jpeg',
                'file_size' => filesize($dest) ?: 0,
                'url_path' => '/'.$this->uploadDir().'/'.$complaint->id.'/'.$filename,
                'uploaded_at' => now(),
            ]);

            $this->deleteTemp($file);
        } catch (Throwable $e) {
            if (is_string($dest) && is_file($dest)) {
                @unlink($dest);
            }
            $this->deleteTemp($file);

            if ($e instanceof ApiException) {
                throw $e;
            }

            throw new ApiException('Failed to process photo: '.$e->getMessage(), 500);
        }
    }

    private function gallery(int $complaintId): array
    {
        return JobPhoto::query()
            ->with(['technician', 'uploader'])
            ->where('complaint_id', $complaintId)
            ->orderBy('uploaded_at')
            ->orderBy('id')
            ->get()
            ->map(fn (JobPhoto $photo) => Presenters::photo($photo))
            ->values()
            ->all();
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function files(Request $request): array
    {
        $files = $request->file('photos');

        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        return array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile));
    }

    private function allowedMime(UploadedFile $file): bool
    {
        $mime = strtolower((string) $file->getMimeType());
        if (in_array($mime, self::ALLOWED_MIME, true)) {
            return true;
        }

        if ($mime === '' || $mime === 'application/octet-stream') {
            $client = strtolower((string) $file->getClientMimeType());

            return in_array($client, self::ALLOWED_MIME, true);
        }

        return false;
    }

    private function deleteTemp(UploadedFile $file): void
    {
        $path = $file->getPathname();
        if (is_string($path) && is_file($path)) {
            @unlink($path);
        }
    }

    private function uploadDir(): string
    {
        return trim((string) config('ac.upload_dir', 'uploads'), '/');
    }
}
