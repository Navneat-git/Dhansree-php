<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceProductSync extends Model
{
    protected $table = 'marketplace_product_syncs';

    protected $guarded = [];

    protected $casts = [
        'matched_skus_count' => 'integer',
        'matched_skus_json' => 'array',
        'synced_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }
}
