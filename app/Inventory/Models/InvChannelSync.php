<?php

namespace App\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvChannelSync extends Model
{
    protected $table = 'inv_channel_syncs';

    protected $fillable = [
        'inv_product_id',
        'channel',
        'status',
        'external_id',
        'external_url',
        'message',
        'synced_at',
    ];

    protected $casts = [
        'synced_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(InvProduct::class, 'inv_product_id');
    }
}
