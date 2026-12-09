<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequest extends Model
{
    public const STATUSES = ['new', 'contacted', 'completed'];

    protected $fillable = [
        'name',
        'phone',
        'service',
        'area',
        'message',
        'status',
    ];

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

        return $digits !== '' ? 'https://wa.me/'.$digits : 'https://wa.me/';
    }
}
