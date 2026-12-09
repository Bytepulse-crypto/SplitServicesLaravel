<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'job_history';

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'complaint_id',
        'old_status',
        'new_status',
        'changed_by',
        'note',
    ];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
