<?php

namespace App\Models;

use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceRequest extends Model
{
    public const STATUSES = ['new', 'contacted', 'completed'];

    protected $fillable = [
        'request_number',
        'complaint_id',
        'name',
        'phone',
        'service',
        'area',
        'message',
        'status',
    ];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function phoneDigits(): string
    {
        $digits = preg_replace('/\D+/', '', $this->phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '92'.substr($digits, 1);
        }

        return $digits;
    }

    public function telUrl(): string
    {
        $digits = $this->phoneDigits();

        return $digits !== '' ? 'tel:+'.$digits : 'tel:';
    }

    public function whatsappUrl(): string
    {
        $digits = $this->phoneDigits();

        return WhatsApp::url($digits);
    }
}
