<?php

namespace App\Services;

use App\Models\JobHistory;

class HistoryService
{
    public function record(int $complaintId, ?string $oldStatus, string $newStatus, ?int $changedBy, ?string $note): void
    {
        JobHistory::query()->create([
            'complaint_id' => $complaintId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'changed_by' => $changedBy,
            'note' => $note,
        ]);
    }
}
