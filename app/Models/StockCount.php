<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCount extends TenantModel
{
    protected $table = 'stock_counts';

    protected $casts = ['day' => 'date:Y-m-d', 'since' => 'date:Y-m-d', 'sums' => 'array'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
