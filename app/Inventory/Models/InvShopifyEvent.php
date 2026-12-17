<?php

namespace App\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class InvShopifyEvent extends Model
{
    public $timestamps = false;

    protected $table = 'inv_shopify_events';

    protected $fillable = [
        'webhook_id',
        'topic',
    ];
}
