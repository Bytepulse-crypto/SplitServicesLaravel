<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Complaint extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'job_number',
        'customer_name',
        'customer_phone',
        'customer_address',
        'description',
        'notes',
        'units',
        'status',
        'source',
        'technician_id',
        'created_by',
        'completion_note',
        'received_at',
        'assigned_at',
        'started_at',
        'completed_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'units' => 'integer',
        'assigned_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(JobPhoto::class)->orderBy('uploaded_at')->orderBy('id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(JobHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function serviceRequest(): HasOne
    {
        return $this->hasOne(ServiceRequest::class);
    }
}
