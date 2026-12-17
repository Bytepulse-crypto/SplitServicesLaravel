<?php

namespace App\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvProduct extends Model
{
    protected $table = 'inv_products';

    protected $fillable = [
        'title',
        'description',
        'sku',
        'retail_price',
        'wholesale_price',
        'currency',
        'quantity',
        'vendor',
        'product_type',
        'image_url',
        'faire_taxonomy_type_id',
    ];

    protected $casts = [
        'retail_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'quantity' => 'integer',
    ];

    public function syncs(): HasMany
    {
        return $this->hasMany(InvChannelSync::class, 'inv_product_id');
    }

    public function syncFor(string $channel): ?InvChannelSync
    {
        return $this->syncs->firstWhere('channel', $channel);
    }

    public function priceLabel(): string
    {
        return $this->currency.' '.number_format((float) $this->retail_price, 2);
    }
}
